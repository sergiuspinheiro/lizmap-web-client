<?php

/**
 * The elevation data of a map, among the folders set in the administration: the
 * ones covering the largest part of it.
 *
 * @author    3liz
 * @copyright 2027 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\View3d;

use Lizmap\Project\Project;
use proj4php\Point;
use proj4php\Proj;
use proj4php\Proj4php;

class MapArea
{
    /**
     * The elevation data of a map.
     *
     * @param string[] $folders the folders of the administration
     *
     * @return null|ElevationData null when the map is outside of all the data, or when they cannot be read
     */
    public static function data(array $folders, Project $project): ?ElevationData
    {
        $options = $project->getUpdatedConfig()->options ?? new \stdClass();
        $best = null;
        $largest = 0.0;
        foreach ($folders as $folder) {
            $data = new ElevationData($folder);
            $info = $data->info();
            $share = $info === null ? 0.0 : self::share($info, $options);
            if ($share > $largest) {
                $largest = $share;
                $best = $data;
            }
        }

        return $best;
    }

    /**
     * The share of a map covered by elevation data.
     *
     * @param array  $info    from ElevationData::info()
     * @param object $options the options of the configuration of the map
     *
     * @return float from 0 to 1. When the extent of the map cannot be read, a very small
     *               value: the 3D view is not hidden for that
     */
    public static function share(array $info, $options): float
    {
        $extent = array_map('floatval', array_values((array) ($options->bbox ?? array())));
        $proj4 = (string) ($options->projection->proj4 ?? '');
        if (count($extent) !== 4 || $extent[2] <= $extent[0] || $extent[3] <= $extent[1]) {
            return 1e-9;
        }
        if (($options->projection->ref ?? '') !== $info['crs']) {
            $extent = self::transform($extent, $proj4, $info['proj4']);
            if ($extent === null) {
                return 1e-9;
            }
        }
        list($xmin, $ymin, $xmax, $ymax) = $info['extent'];
        $width = min($xmax, $extent[2]) - max($xmin, $extent[0]);
        $height = min($ymax, $extent[3]) - max($ymin, $extent[1]);

        return $width > 0 && $height > 0 ? $width * $height / (($extent[2] - $extent[0]) * ($extent[3] - $extent[1])) : 0.0;
    }

    /**
     * @param list<float> $extent
     * @param string      $from   the coordinate system of the extent, as a proj4 text
     * @param string      $to     the one of the result
     *
     * @return null|list<float> null when it cannot be computed
     */
    protected static function transform(array $extent, $from, $to): ?array
    {
        if ($from === '') {
            return null;
        }
        $xs = array();
        $ys = array();

        try {
            $proj4php = new Proj4php();
            $source = new Proj($from, $proj4php);
            $target = new Proj($to, $proj4php);
            // The middle of the sides too: they are not straight in the other system
            foreach (array(0, 0.5, 1) as $i) {
                foreach (array(0, 0.5, 1) as $j) {
                    $point = $proj4php->transform($source, $target, new Point(
                        $extent[0] + $i * ($extent[2] - $extent[0]),
                        $extent[1] + $j * ($extent[3] - $extent[1]),
                    ));
                    $xs[] = (float) $point->x;
                    $ys[] = (float) $point->y;
                }
            }
        } catch (\Throwable $e) {
            return null;
        }
        $result = array(min($xs), min($ys), max($xs), max($ys));

        return array_product(array_map('is_finite', $result)) && $result[2] > $result[0] && $result[3] > $result[1] ? $result : null;
    }
}
