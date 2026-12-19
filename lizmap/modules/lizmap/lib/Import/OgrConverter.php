<?php

/**
 * Convert vector files to GeoJSON with GDAL/OGR (ogr2ogr).
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\Import;

class OgrConverter
{
    /**
     * Extensions of the uploaded files that can be converted.
     */
    public const EXTENSIONS = array(
        'dxf', 'dwg', 'gpkg', 'gml', 'csv', 'kmz', 'sqlite', 'zip', 'geojsonl', 'geojsons', 'gpx', 'kml',
    );

    /**
     * Extensions of the main file to look for inside a zip archive.
     */
    public const ZIP_EXTENSIONS = array('shp', 'tab', 'mif', 'gpkg', 'dxf', 'gml', 'kml', 'csv', 'geojson', 'json', 'gdb');

    /** Maximum size of the files of a zip archive, in bytes */
    public const MAX_UNCOMPRESSED_SIZE = 200000000;

    /** Maximum memory of a command, in bytes */
    public const MAX_MEMORY = 2147483648;

    /**
     * GDAL settings of every command: the files are read from the users, so
     * GDAL never reads a remote resource (a GML schema, a KML network link, a
     * /vsicurl/ path) nor resolves the links of a GML file.
     */
    public const GDAL_CONFIG = array(
        'GDAL_HTTP_TIMEOUT' => '1',
        'GDAL_HTTP_CONNECTTIMEOUT' => '1',
        // Any HTTP request of GDAL goes to a closed port
        'GDAL_HTTP_PROXY' => '127.0.0.1:9',
        'CPL_VSIL_CURL_ALLOWED_EXTENSIONS' => '.lizmap-none',
        'GML_SKIP_RESOLVE_ELEMS' => 'ALL',
        'GML_DOWNLOAD_WFS_SCHEMA' => 'NO',
        'GDAL_DISABLE_READDIR_ON_OPEN' => 'EMPTY_DIR',
    );

    /** @var string */
    protected $ogr2ogr;

    /** @var string */
    protected $ogrinfo;

    /** @var string */
    protected $gdalsrsinfo;

    /** @var int Maximum size of the GeoJSON output, in bytes */
    protected $maxOutputSize;

    /** @var int Maximum duration of a command, in seconds */
    protected $timeout;

    /** @var string Path of ODAFileConverter or dwg2dxf, empty to look for them in the PATH */
    protected $dwgConverter = '';

    /**
     * @param string $binDir        Directory of the GDAL commands, empty to use the PATH
     * @param int    $maxOutputSize Maximum size of the GeoJSON output, in bytes
     * @param int    $timeout       Maximum duration of a command, in seconds
     */
    public function __construct($binDir = '', $maxOutputSize = 50000000, $timeout = 60)
    {
        $prefix = $binDir ? rtrim($binDir, '/').'/' : '';
        $this->ogr2ogr = $prefix.'ogr2ogr';
        $this->ogrinfo = $prefix.'ogrinfo';
        $this->gdalsrsinfo = $prefix.'gdalsrsinfo';
        $this->maxOutputSize = $maxOutputSize;
        $this->timeout = $timeout;
    }

    /**
     * Is ogr2ogr available.
     */
    public function isAvailable(): bool
    {
        $output = array();
        $code = 1;
        @exec(escapeshellarg($this->ogr2ogr).' --version 2>/dev/null', $output, $code);

        return $code === 0;
    }

    /**
     * The proj4 definition of a coordinate reference system, from the PROJ
     * database of the server: the browser does not ask a third party.
     *
     * @param string $code the code, like EPSG:3763
     *
     * @return null|string the definition, null if unknown
     */
    public function proj4($code)
    {
        if (!preg_match('/^EPSG:\d{4,6}$/', (string) $code)) {
            return null;
        }
        $output = array();
        $status = 1;
        @exec($this->command($this->gdalsrsinfo, array('-o', 'proj4', $code)).' 2>/dev/null', $output, $status);
        $definition = trim(implode(' ', $output));

        return $status === 0 && str_starts_with($definition, '+proj=') ? $definition : null;
    }

    /**
     * Is the file extension supported.
     *
     * @param string $extension
     */
    public static function isSupported($extension): bool
    {
        return in_array(strtolower($extension), self::EXTENSIONS, true);
    }

    /**
     * GDAL path of the dataset to read.
     *
     * Zip archives are read with /vsizip/, choosing the first file with a
     * known extension. Other files are read directly.
     *
     * @param string $path      the uploaded file path
     * @param string $extension the uploaded file extension
     *
     * @return null|string the GDAL dataset path or null if nothing can be read
     */
    public function datasetPath($path, $extension)
    {
        $extension = strtolower($extension);
        if ($extension != 'zip' && $extension != 'kmz') {
            return $path;
        }

        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return null;
        }
        // Refuse archives expanding to huge files (zip bombs)
        $uncompressed = 0;
        for ($i = 0; $i < $zip->numFiles; ++$i) {
            $stat = $zip->statIndex($i);
            $uncompressed += $stat ? $stat['size'] : 0;
        }
        if ($uncompressed > self::MAX_UNCOMPRESSED_SIZE) {
            $zip->close();

            return null;
        }
        if ($extension == 'kmz') {
            $zip->close();

            return '/vsizip/'.$path;
        }
        $found = null;
        foreach (self::ZIP_EXTENSIONS as $ext) {
            for ($i = 0; $i < $zip->numFiles; ++$i) {
                $name = $zip->getNameIndex($i);
                // A file geodatabase is a directory
                if ($ext == 'gdb' && preg_match('/^(.*\.gdb)\//i', $name, $m)) {
                    $found = $m[1];

                    break 2;
                }
                if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) == $ext
                    && strpos($name, '__MACOSX') !== 0) {
                    $found = $name;

                    break 2;
                }
            }
        }
        $zip->close();
        if ($found === null || strpos($found, '..') !== false) {
            return null;
        }

        return '/vsizip/'.$path.'/'.$found;
    }

    /**
     * Layers of a dataset.
     *
     * @param string $dataset the GDAL dataset path
     *
     * @return string[] the layer names
     */
    public function layers($dataset)
    {
        $output = array();
        $code = 1;
        exec($this->command($this->ogrinfo, array_merge(self::configArgs(), self::openOptions($dataset), array('-ro', '-q', $dataset))).' 2>/dev/null', $output, $code);
        if ($code !== 0) {
            return array();
        }
        $layers = array();
        foreach ($output as $line) {
            // "1: layer_name (Point)" or "1: layer_name"
            if (preg_match('/^\d+: (.+?)(?: \([^()]*\))?$/', trim($line), $m)) {
                // A name beginning with - would be read as an option of the commands
                if (str_starts_with($m[1], '-')) {
                    continue;
                }
                $layers[] = $m[1];
            }
        }

        return $layers;
    }

    /**
     * Set the command converting DWG files to DXF.
     *
     * @param string $path path of ODAFileConverter (ODA File Converter) or dwg2dxf (LibreDWG)
     */
    public function setDwgConverter($path)
    {
        $this->dwgConverter = (string) $path;
    }

    /**
     * The command converting DWG files to DXF: the configured one, else
     * ODAFileConverter or dwg2dxf found in the PATH.
     *
     * @return null|string the command path
     */
    public function dwgConverter()
    {
        if ($this->dwgConverter !== '') {
            return is_executable($this->dwgConverter) ? $this->dwgConverter : null;
        }
        foreach (array('ODAFileConverter', 'dwg2dxf') as $command) {
            $output = array();
            $code = 1;
            @exec('command -v '.escapeshellarg($command).' 2>/dev/null', $output, $code);
            if ($code === 0 && isset($output[0]) && is_executable($output[0])) {
                return $output[0];
            }
        }

        return null;
    }

    /**
     * Convert a DWG file to DXF with ODA File Converter or LibreDWG.
     *
     * @param string $path   the DWG file path
     * @param string $outDir an empty directory for the conversion
     *
     * @return null|string the DXF file path, or null without converter
     *
     * @throws \RuntimeException
     */
    public function dwgToDxf($path, $outDir)
    {
        $converter = $this->dwgConverter();
        if ($converter === null) {
            return null;
        }
        $outDir = rtrim($outDir, '/');
        if (stripos(basename($converter), 'oda') !== false) {
            // ODA File Converter converts the files of a directory
            $inDir = $outDir.'/in';
            $dxfDir = $outDir.'/out';
            if (!@mkdir($inDir) || !@mkdir($dxfDir) || !@copy($path, $inDir.'/drawing.dwg')) {
                throw new \RuntimeException('Unable to prepare the DWG conversion');
            }
            // A Qt application reserves much address space: a larger limit
            $cmd = $this->command($converter, array($inDir, $dxfDir, 'ACAD2018', 'DXF', '0', '1', '*.DWG'), 4 * self::MAX_MEMORY);
            // It is a Qt application: it needs a display
            if (is_executable('/usr/bin/xvfb-run')) {
                $cmd = '/usr/bin/xvfb-run -a '.$cmd;
            } else {
                $cmd = 'QT_QPA_PLATFORM=offscreen '.$cmd;
            }
            // It writes its settings in the home directory
            $cmd = 'HOME='.escapeshellarg($outDir).' '.$cmd;
            $this->run($cmd);
            $found = glob($dxfDir.'/*.[dD][xX][fF]');
            if (!$found) {
                throw new \RuntimeException('ODA File Converter did not convert the DWG file');
            }

            return $found[0];
        }
        $dxf = $outDir.'/drawing.dxf';
        $this->run($this->command($converter, array('-y', '-o', $dxf, $path)));
        if (!is_file($dxf)) {
            throw new \RuntimeException('dwg2dxf did not convert the DWG file');
        }

        return $dxf;
    }

    /**
     * Coordinate reference system and extent of a layer.
     *
     * @param string   $dataset     the GDAL dataset path
     * @param string   $layer       the layer name
     * @param string[] $openOptions the -oo arguments
     *
     * @return array{hasCrs: bool, extent: null|float[]} the extent is [minx, miny, maxx, maxy]
     */
    public function layerInfo($dataset, $layer, $openOptions = array())
    {
        $output = array();
        $code = 1;
        $args = array_merge(self::configArgs(), self::openOptions($dataset), array('-ro', '-so'), $openOptions, array($dataset, $layer));
        exec($this->command($this->ogrinfo, $args).' 2>/dev/null', $output, $code);
        $text = implode("\n", $output);
        $extent = null;
        if (preg_match('/^Extent: \(([-\d.eE+]+), ([-\d.eE+]+)\) - \(([-\d.eE+]+), ([-\d.eE+]+)\)/m', $text, $m)) {
            $extent = array((float) $m[1], (float) $m[2], (float) $m[3], (float) $m[4]);
        }

        return array(
            // ogrinfo prints "Layer SRS WKT:" followed by "(unknown)" for a layer without CRS
            'hasCrs' => $code === 0 && !preg_match('/Layer SRS WKT:\s*\(unknown\)/', $text),
            'extent' => $extent,
        );
    }

    /**
     * Can an extent be in longitudes and latitudes.
     *
     * @param null|float[] $extent [minx, miny, maxx, maxy]
     */
    public static function isGeographicExtent($extent): bool
    {
        return is_array($extent)
            && $extent[0] >= -180 && $extent[2] <= 180
            && $extent[1] >= -90 && $extent[3] <= 90;
    }

    /**
     * Convert a file to a GeoJSON FeatureCollection in EPSG:4326.
     *
     * Every layer of the dataset is converted, and the layer name is kept in
     * the `layer` property when there are several layers.
     *
     * Layers without CRS use the given CRS. Without it, a CrsRequiredException is
     * thrown for DXF files and for coordinates that can't be longitudes and latitudes,
     * else WGS 84 is used.
     *
     * @param string $path      the uploaded file path
     * @param string $extension the uploaded file extension
     * @param string $sourceCrs CRS of the layers without one, like EPSG:3763
     *
     * @return array the GeoJSON FeatureCollection, as an array
     *
     * @throws CrsRequiredException
     * @throws \RuntimeException
     */
    public function toGeoJson($path, $extension, $sourceCrs = '')
    {
        $extension = strtolower($extension);
        if ($extension == 'dwg') {
            // Converted to DXF, else read by the GDAL CAD driver (DWG R2000 only)
            $workDir = $path.'.dwg-convert';
            if (!@mkdir($workDir)) {
                throw new \RuntimeException('Unable to prepare the DWG conversion');
            }

            try {
                $dxf = $this->dwgToDxf($path, $workDir);
                if ($dxf !== null) {
                    return $this->toGeoJson($dxf, 'dxf', $sourceCrs);
                }
                if (count($this->layers($path)) == 0) {
                    throw new \RuntimeException('DWG files need ODA File Converter or LibreDWG on the server');
                }
            } finally {
                self::removeDir($workDir);
            }
        }
        $dataset = $this->datasetPath($path, $extension);
        if ($dataset === null) {
            throw new \RuntimeException('No vector file found in the archive');
        }
        $layers = $this->layers($dataset);
        if (count($layers) == 0) {
            throw new \RuntimeException('Unable to read the file');
        }
        if (!preg_match('/^EPSG:\d{4,6}$/', $sourceCrs)) {
            $sourceCrs = '';
        }
        $isCsv = ($extension == 'csv' || preg_match('/\.csv$/i', $dataset));
        $isDxf = in_array($extension, array('dxf', 'dwg')) || preg_match('/\.dxf$/i', $dataset);
        $openOptions = array();
        if ($isCsv) {
            // Read coordinates or WKT columns
            $openOptions = array(
                '-oo', 'X_POSSIBLE_NAMES=x,lon,lng,long,longitude,easting',
                '-oo', 'Y_POSSIBLE_NAMES=y,lat,latitude,northing',
                '-oo', 'GEOM_POSSIBLE_NAMES=wkt,geom,geometry,the_geom',
                '-oo', 'KEEP_GEOM_COLUMNS=NO',
            );
        }

        // Layers without CRS
        $sourceCrsOf = array();
        foreach ($layers as $layer) {
            $info = $this->layerInfo($dataset, $layer, $openOptions);
            if ($info['hasCrs']) {
                continue;
            }
            if ($sourceCrs) {
                $sourceCrsOf[$layer] = $sourceCrs;
            } elseif ($isDxf || ($info['extent'] !== null && !self::isGeographicExtent($info['extent']))) {
                throw new CrsRequiredException('The file has no coordinate reference system');
            } else {
                $sourceCrsOf[$layer] = 'EPSG:4326';
            }
        }

        $features = array();
        $size = 0;
        foreach ($layers as $layer) {
            $args = array_merge(self::configArgs(), self::openOptions($dataset), array(
                '-f', 'GeoJSON', '/vsistdout/', $dataset, $layer,
                '-t_srs', 'EPSG:4326',
                '-lco', 'RFC7946=YES',
            ), $openOptions);
            if (isset($sourceCrsOf[$layer])) {
                $args[] = '-s_srs';
                $args[] = $sourceCrsOf[$layer];
            }
            $output = $this->run($this->command($this->ogr2ogr, $args));
            $size += strlen($output);
            if ($size > $this->maxOutputSize) {
                throw new \RuntimeException('The file is too big');
            }
            $collection = json_decode($output, true);
            if (!is_array($collection) || !array_key_exists('features', $collection)) {
                continue;
            }
            foreach ($collection['features'] as $feature) {
                if (!isset($feature['geometry'])) {
                    continue;
                }
                if (count($layers) > 1) {
                    if (!isset($feature['properties']) || !is_array($feature['properties'])) {
                        $feature['properties'] = array();
                    }
                    $feature['properties']['layer'] = $layer;
                }
                $features[] = $feature;
            }
        }

        return array(
            'type' => 'FeatureCollection',
            'features' => $features,
        );
    }

    /** @var array<string, array{driver: string, extension: string, mime: string}> Formats of fromGeoJson() */
    public const EXPORT_FORMATS = array(
        'gpkg' => array('driver' => 'GPKG', 'extension' => 'gpkg', 'mime' => 'application/geopackage+sqlite3'),
        'shp' => array('driver' => 'ESRI Shapefile', 'extension' => 'zip', 'mime' => 'application/zip'),
        'kml' => array('driver' => 'KML', 'extension' => 'kml', 'mime' => 'application/vnd.google-earth.kml+xml'),
        'xlsx' => array('driver' => 'XLSX', 'extension' => 'xlsx', 'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
    );

    /**
     * Convert GeoJSON layers to a file: a GeoPackage, a zipped shapefile by
     * layer, a KML file or an Excel workbook with a sheet by layer.
     *
     * @param array<string, array> $layers    the layers, name => GeoJSON FeatureCollection in EPSG:4326;
     *                                        the names are made of letters, digits and _
     * @param string               $format    a key of EXPORT_FORMATS
     * @param string               $targetCrs the CRS of the file, like EPSG:3763 (KML: always EPSG:4326)
     * @param string               $workDir   a directory which does not exist, removed at the end
     *
     * @return string the content of the file
     *
     * @throws \RuntimeException
     */
    public function fromGeoJson(array $layers, $format, $targetCrs, $workDir)
    {
        if (!isset(self::EXPORT_FORMATS[$format])) {
            throw new \RuntimeException('Unsupported format');
        }
        if (count($layers) == 0) {
            throw new \RuntimeException('Nothing to export');
        }
        foreach (array_keys($layers) as $name) {
            if (!preg_match('/^[A-Za-z0-9_]{1,63}$/', (string) $name)) {
                throw new \RuntimeException('Invalid layer name');
            }
        }
        if ($format == 'kml' || !preg_match('/^EPSG:\d{4,6}$/', (string) $targetCrs)) {
            $targetCrs = 'EPSG:4326';
        }
        if ($format == 'kml') {
            // The KML driver cannot add layers to a file: one layer, with the layer name of each feature
            $features = array();
            foreach ($layers as $name => $collection) {
                foreach ($collection['features'] ?? array() as $feature) {
                    $feature['properties'] = array_merge(array('layer' => $name), (array) ($feature['properties'] ?? array()));
                    $features[] = $feature;
                }
            }
            $layers = array('overlay' => array('type' => 'FeatureCollection', 'features' => $features));
        }
        $spec = self::EXPORT_FORMATS[$format];
        if (!@mkdir($workDir, 0700, true)) {
            throw new \RuntimeException('Unable to prepare the export');
        }

        try {
            $output = $format == 'shp' ? $workDir.'/shp' : $workDir.'/export.'.$spec['extension'];
            if ($format == 'shp' && !@mkdir($output)) {
                throw new \RuntimeException('Unable to prepare the export');
            }
            $index = 0;
            foreach ($layers as $name => $collection) {
                $source = $workDir.'/layer'.$index.'.geojson';
                $features = array_values((array) ($collection['features'] ?? array()));
                $multiType = null;
                if (in_array($format, array('gpkg', 'shp'))) {
                    // One geometry type by layer: the parts of the main dimension, as a multi geometry
                    list($features, $multiType) = self::sameGeometryType($features);
                }
                file_put_contents($source, json_encode(array('type' => 'FeatureCollection', 'features' => $features)));
                $args = array_merge(self::configArgs(), array('-f', $spec['driver']));
                if ($index > 0 && in_array($format, array('gpkg', 'xlsx'))) {
                    $args[] = '-update';
                }
                array_push($args, $output, $source, '-nln', (string) $name, '-s_srs', 'EPSG:4326', '-t_srs', $targetCrs);
                if ($multiType !== null) {
                    array_push($args, '-nlt', strtoupper($multiType));
                }
                if ($format == 'shp') {
                    array_push($args, '-lco', 'ENCODING=UTF-8');
                }
                $this->run($this->command($this->ogr2ogr, $args));
                ++$index;
            }
            if ($format != 'shp') {
                $content = file_get_contents($output);
            } else {
                if (!class_exists('ZipArchive')) {
                    throw new \RuntimeException('The PHP zip extension is needed for the shapefiles');
                }
                $zipPath = $workDir.'/export.zip';
                $zip = new \ZipArchive();
                if ($zip->open($zipPath, \ZipArchive::CREATE) !== true) {
                    throw new \RuntimeException('Unable to create the archive');
                }
                foreach (array_diff(scandir($output), array('.', '..')) as $file) {
                    $zip->addFile($output.'/'.$file, $file);
                }
                $zip->close();
                $content = file_get_contents($zipPath);
            }
            if ($content === false || $content === '') {
                throw new \RuntimeException('The export failed');
            }

            return $content;
        } finally {
            self::removeDir($workDir);
        }
    }

    /**
     * Give the features of a layer the same geometry type: the multi geometry
     * of the biggest dimension found (an intersection of polygons can give
     * lines or a geometry collection); the other parts are left out.
     *
     * @param array $features GeoJSON features
     *
     * @return array{0: array, 1: null|string} the features, and their type, like MultiPolygon
     */
    public static function sameGeometryType(array $features)
    {
        $dimensions = array('Point' => 0, 'LineString' => 1, 'Polygon' => 2);
        // The single parts of a geometry, by type
        $parts = static function ($geometry) use (&$parts) {
            $type = $geometry['type'] ?? '';
            if ($type == 'GeometryCollection') {
                $all = array();
                foreach ((array) ($geometry['geometries'] ?? array()) as $member) {
                    $all = array_merge($all, $parts($member));
                }

                return $all;
            }
            if (str_starts_with($type, 'Multi')) {
                return array_map(static function ($coordinates) use ($type) {
                    return array(substr($type, 5), $coordinates);
                }, (array) ($geometry['coordinates'] ?? array()));
            }

            return isset($geometry['coordinates']) ? array(array($type, $geometry['coordinates'])) : array();
        };
        $max = -1;
        $byFeature = array();
        foreach ($features as $index => $feature) {
            $byFeature[$index] = is_array($feature['geometry'] ?? null) ? $parts($feature['geometry']) : array();
            foreach ($byFeature[$index] as $part) {
                $max = max($max, $dimensions[$part[0]] ?? -1);
            }
        }
        if ($max < 0) {
            return array($features, null);
        }
        $single = array_search($max, $dimensions, true);
        $result = array();
        foreach ($features as $index => $feature) {
            $coordinates = array();
            foreach ($byFeature[$index] as $part) {
                if ($part[0] === $single) {
                    $coordinates[] = $part[1];
                }
            }
            $feature['geometry'] = $coordinates ? array('type' => 'Multi'.$single, 'coordinates' => $coordinates) : null;
            $result[] = $feature;
        }

        return array($result, 'Multi'.$single);
    }

    /**
     * The --config arguments of GDAL_CONFIG.
     *
     * @return string[]
     */
    public static function configArgs()
    {
        $args = array();
        foreach (self::GDAL_CONFIG as $key => $value) {
            array_push($args, '--config', $key, $value);
        }

        return $args;
    }

    /**
     * Open options of a dataset: a GML file never downloads its schema.
     *
     * @param string $dataset the GDAL dataset path
     *
     * @return string[] the -oo arguments
     */
    public static function openOptions($dataset)
    {
        if (preg_match('/\.gml$/i', $dataset)) {
            return array('-oo', 'DOWNLOAD_SCHEMA=NO');
        }

        return array();
    }

    /**
     * Remove a directory and its content.
     *
     * @param string $dir
     */
    protected static function removeDir($dir)
    {
        if (!is_dir($dir) || is_link($dir)) {
            return;
        }
        foreach (array_diff(scandir($dir), array('.', '..')) as $item) {
            $itemPath = $dir.'/'.$item;
            if (is_dir($itemPath) && !is_link($itemPath)) {
                self::removeDir($itemPath);
            } else {
                @unlink($itemPath);
            }
        }
        @rmdir($dir);
    }

    /**
     * Build a shell command with escaped arguments.
     *
     * @param string   $bin
     * @param string[] $args
     * @param int      $memory maximum memory (address space), in bytes
     *
     * @return string
     */
    protected function command($bin, $args, $memory = self::MAX_MEMORY)
    {
        $cmd = escapeshellarg($bin);
        foreach ($args as $arg) {
            $cmd .= ' '.escapeshellarg($arg);
        }
        if ($this->timeout > 0 && is_executable('/usr/bin/timeout')) {
            $cmd = '/usr/bin/timeout '.intval($this->timeout).' '.$cmd;
        }
        // The files are read from the users: a bounded memory and CPU time
        $prlimit = self::prlimit();
        if ($prlimit !== null) {
            $cmd = escapeshellarg($prlimit).' --as='.intval($memory)
                .($this->timeout > 0 ? ' --cpu='.intval($this->timeout) : '').' '.$cmd;
        }

        return $cmd;
    }

    /**
     * @return null|string the path of prlimit (util-linux), null if not installed
     */
    protected static function prlimit()
    {
        foreach (array('/usr/bin/prlimit', '/bin/prlimit') as $path) {
            if (is_executable($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * Run a command and return its standard output.
     *
     * @param string $cmd
     *
     * @return string
     *
     * @throws \RuntimeException
     */
    protected function run($cmd)
    {
        $descriptors = array(1 => array('pipe', 'w'), 2 => array('pipe', 'w'));
        $process = proc_open($cmd, $descriptors, $pipes);
        if (!is_resource($process)) {
            throw new \RuntimeException('Unable to run ogr2ogr');
        }
        $output = '';
        while (!feof($pipes[1])) {
            $output .= fread($pipes[1], 65536);
            if (strlen($output) > $this->maxOutputSize) {
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_terminate($process);
                proc_close($process);

                throw new \RuntimeException('The file is too big');
            }
        }
        fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $code = proc_close($process);
        if ($code !== 0) {
            throw new \RuntimeException('Conversion failed: '.trim($errors));
        }

        return $output;
    }
}
