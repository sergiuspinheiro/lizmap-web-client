<?php

/**
 * The folder of the elevation data of the 3D view: terrain and surface models,
 * buildings and point cloud, written by lizmap/scripts/view3d-prepare.py.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\View3d;

class ElevationData
{
    /** The files which can be asked for, by name */
    public const FILES = array(
        'terrain' => 'terrain.tif',
        'surface' => 'surface.tif',
        'points' => 'points.copc.laz',
    );

    /** @var string */
    protected $folder;

    /** @var null|array */
    protected $info;

    /**
     * @param string $folder the folder set in the administration
     */
    public function __construct($folder)
    {
        $this->folder = rtrim((string) $folder, '/');
    }

    /**
     * Description of the data, with the files which exist.
     *
     * @return null|array crs, proj4, extent, resolution, source, version and the booleans surface, buildings and points, null without valid data
     */
    public function info(): ?array
    {
        if ($this->folder === '') {
            return null;
        }
        if ($this->info === null) {
            $path = $this->folder.'/info.json';
            $info = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
            $this->info = is_array($info) ? $info : array();
        }
        $info = $this->info;
        $extent = $info['extent'] ?? null;
        if (!is_array($extent) || count(array_filter($extent, static function ($value) { return is_int($value) || is_float($value); })) !== 4
            || !is_string($info['proj4'] ?? null) || !preg_match('/^EPSG:\d+$/', (string) ($info['crs'] ?? ''))
            || $this->path('terrain') === null) {
            return null;
        }

        return array(
            'crs' => $info['crs'],
            'proj4' => $info['proj4'],
            'extent' => array_values($extent),
            'resolution' => (float) ($info['resolution'] ?? 0),
            'source' => (string) ($info['source'] ?? ''),
            'surface' => $this->path('surface') !== null,
            'points' => $this->path('points') !== null,
            'buildings' => is_dir($this->folder.'/buildings'),
            // Changes when the data are prepared again: old parts must not be read from the cache
            'version' => (int) filemtime($this->folder.'/info.json'),
        );
    }

    /**
     * The path of a file.
     *
     * @param string $name one of FILES
     *
     * @return null|string the path, null if the file does not exist
     */
    public function path($name): ?string
    {
        $path = $this->folder.'/'.(self::FILES[$name] ?? '');

        return $this->folder !== '' && isset(self::FILES[$name]) && is_file($path) ? $path : null;
    }

    /**
     * The path of the buildings of a square.
     *
     * @param mixed $x the column of the square
     * @param mixed $y the row of the square
     *
     * @return null|string the path, null if there is no building in the square
     */
    public function buildingsPath($x, $y): ?string
    {
        if (!preg_match('/^-?\d{1,6}$/D', (string) $x) || !preg_match('/^-?\d{1,6}$/D', (string) $y)) {
            return null;
        }
        $path = $this->folder.'/buildings/'.$x.'_'.$y.'.json';

        return $this->folder !== '' && is_file($path) ? $path : null;
    }

    /**
     * Read the Range header of a request: the files are read by small parts.
     *
     * @param string $header the value of the header
     * @param int    $size   the size of the file
     *
     * @return null|array{int, int} the first and the last bytes, null if they are not valid
     */
    public static function range($header, $size): ?array
    {
        if (!preg_match('/^bytes=(\d{0,15})-(\d{0,15})$/D', trim((string) $header), $matches) || $matches[1].$matches[2] === '') {
            return null;
        }
        $last = $size - 1;
        if ($matches[1] === '') {
            // The end of the file
            $first = max(0, $size - (int) $matches[2]);
        } else {
            $first = (int) $matches[1];
            $last = $matches[2] === '' ? $last : min($last, (int) $matches[2]);
        }

        return $first > $last ? null : array($first, $last);
    }
}
