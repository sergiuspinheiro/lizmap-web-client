<?php

use Lizmap\Import\CrsRequiredException;
use Lizmap\Import\OgrConverter;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversNothing]
class OgrConverterTest extends TestCase
{
    protected $tmpDir;

    protected function setUp(): void
    {
        $converter = new OgrConverter();
        if (!$converter->isAvailable()) {
            $this->markTestSkipped('GDAL/OGR is not installed');
        }
        $this->tmpDir = sys_get_temp_dir().'/'.uniqid('ogrtest_');
        mkdir($this->tmpDir);
        file_put_contents($this->tmpDir.'/points.csv', "name,lon,lat\nLisboa,-9.14,38.72\nPorto,-8.61,41.15\n");
    }

    protected function tearDown(): void
    {
        if ($this->tmpDir) {
            array_map('unlink', glob($this->tmpDir.'/*'));
            rmdir($this->tmpDir);
        }
    }

    public function testSupported(): void
    {
        $this->assertTrue(OgrConverter::isSupported('DXF'));
        $this->assertTrue(OgrConverter::isSupported('gpkg'));
        $this->assertFalse(OgrConverter::isSupported('php'));
        $this->assertFalse(OgrConverter::isSupported('vrt'));
    }

    public function testLayerNamesReadAsOptionsAreSkipped(): void
    {
        // The layer of a CSV file is named after the file: "-overwrite" would be an option
        $zip = new ZipArchive();
        $zip->open($this->tmpDir.'/options.zip', ZipArchive::CREATE);
        $zip->addFile($this->tmpDir.'/points.csv', '-overwrite.csv');
        $zip->close();

        $converter = new OgrConverter();
        $this->assertEquals(array(), $converter->layers($converter->datasetPath($this->tmpDir.'/options.zip', 'zip')));
    }

    public function testKmzBombRefused(): void
    {
        $zip = new ZipArchive();
        $zip->open($this->tmpDir.'/bomb.kmz', ZipArchive::CREATE);
        $zip->addFromString('doc.kml', str_repeat(' ', OgrConverter::MAX_UNCOMPRESSED_SIZE + 1));
        $zip->close();

        $converter = new OgrConverter();
        $this->assertNull($converter->datasetPath($this->tmpDir.'/bomb.kmz', 'kmz'));
        $this->expectException(RuntimeException::class);
        $converter->toGeoJson($this->tmpDir.'/bomb.kmz', 'kmz');
    }

    public function testNoRemoteResource(): void
    {
        $args = OgrConverter::configArgs();
        $this->assertContains('GDAL_HTTP_PROXY', $args);
        $this->assertContains('GML_SKIP_RESOLVE_ELEMS', $args);
        $this->assertEquals(array('-oo', 'DOWNLOAD_SCHEMA=NO'), OgrConverter::openOptions('/tmp/a.GML'));
        $this->assertEquals(array(), OgrConverter::openOptions('/tmp/a.kml'));

        // A GML file with a remote schema is read without it
        file_put_contents($this->tmpDir.'/schema.gml', '<?xml version="1.0" encoding="UTF-8"?>
<ogr:FeatureCollection xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
  xsi:schemaLocation="http://ogr.maptools.org/ http://127.0.0.1:9/remote.xsd"
  xmlns:ogr="http://ogr.maptools.org/" xmlns:gml="http://www.opengis.net/gml">
  <gml:featureMember><ogr:t fid="t.0"><ogr:geometryProperty><gml:Point srsName="EPSG:4326">
  <gml:coordinates>-9,39</gml:coordinates></gml:Point></ogr:geometryProperty><ogr:name>a</ogr:name></ogr:t></gml:featureMember>
</ogr:FeatureCollection>');
        $geojson = (new OgrConverter())->toGeoJson($this->tmpDir.'/schema.gml', 'gml');
        $this->assertCount(1, $geojson['features']);
    }

    public function testProj4(): void
    {
        $converter = new OgrConverter();
        $this->assertStringStartsWith('+proj=tmerc', $converter->proj4('EPSG:3763'));
        $this->assertNull($converter->proj4('EPSG:999999'));
        $this->assertNull($converter->proj4('EPSG:3763; id'));
    }

    public function testCsv(): void
    {
        $converter = new OgrConverter();
        $geojson = $converter->toGeoJson($this->tmpDir.'/points.csv', 'csv');
        $this->assertEquals('FeatureCollection', $geojson['type']);
        $this->assertCount(2, $geojson['features']);
        $this->assertEquals(array(-9.14, 38.72), $geojson['features'][0]['geometry']['coordinates']);
        $this->assertEquals(array('name' => 'Lisboa'), $geojson['features'][0]['properties']);
    }

    public function testZippedCsvAndGeoPackageLayers(): void
    {
        $zip = new ZipArchive();
        $zip->open($this->tmpDir.'/points.zip', ZipArchive::CREATE);
        $zip->addFile($this->tmpDir.'/points.csv', 'data/points.csv');
        $zip->close();

        $converter = new OgrConverter();
        $this->assertEquals(
            '/vsizip/'.$this->tmpDir.'/points.zip/data/points.csv',
            $converter->datasetPath($this->tmpDir.'/points.zip', 'zip')
        );
        $geojson = $converter->toGeoJson($this->tmpDir.'/points.zip', 'zip');
        $this->assertCount(2, $geojson['features']);

        // GeoPackage with two layers, one in PT-TM06
        $csv = escapeshellarg($this->tmpDir.'/points.csv');
        $gpkg = escapeshellarg($this->tmpDir.'/two.gpkg');
        $oo = '-oo X_POSSIBLE_NAMES=lon -oo Y_POSSIBLE_NAMES=lat -s_srs EPSG:4326';
        exec("ogr2ogr -f GPKG {$gpkg} {$csv} {$oo} -nln cities");
        exec("ogr2ogr -update -f GPKG {$gpkg} {$csv} {$oo} -t_srs EPSG:3763 -nln cities_tm");
        $this->assertEquals(array('cities', 'cities_tm'), $converter->layers($this->tmpDir.'/two.gpkg'));
        $geojson = $converter->toGeoJson($this->tmpDir.'/two.gpkg', 'gpkg');
        $this->assertCount(4, $geojson['features']);
        $this->assertEquals('cities_tm', $geojson['features'][3]['properties']['layer']);
        $coordinates = $geojson['features'][3]['geometry']['coordinates'];
        $this->assertEqualsWithDelta(-8.61, $coordinates[0], 0.0001);
        $this->assertEqualsWithDelta(41.15, $coordinates[1], 0.0001);
    }

    public function testFilesWithoutCrs(): void
    {
        $converter = new OgrConverter();
        // Coordinates in PT-TM06, which can't be longitudes and latitudes
        file_put_contents($this->tmpDir.'/tm06.csv', "name,x,y\nPorto,-41316.6,165270.4\n");
        try {
            $converter->toGeoJson($this->tmpDir.'/tm06.csv', 'csv');
            $this->fail('The CRS should be required');
        } catch (CrsRequiredException $e) {
            $this->assertStringContainsString('coordinate reference system', $e->getMessage());
        }
        $geojson = $converter->toGeoJson($this->tmpDir.'/tm06.csv', 'csv', 'EPSG:3763');
        $coordinates = $geojson['features'][0]['geometry']['coordinates'];
        $this->assertEqualsWithDelta(-8.6253, $coordinates[0], 0.0001);
        $this->assertEqualsWithDelta(41.1556, $coordinates[1], 0.0001);

        // An invalid CRS is ignored
        $this->expectException(CrsRequiredException::class);
        $converter->toGeoJson($this->tmpDir.'/tm06.csv', 'csv', 'EPSG:3763 -oo');
    }

    public function testDxfAlwaysNeedsCrs(): void
    {
        $converter = new OgrConverter();
        $csv = escapeshellarg($this->tmpDir.'/points.csv');
        $dxf = escapeshellarg($this->tmpDir.'/points.dxf');
        exec("ogr2ogr -f DXF {$dxf} {$csv} -oo X_POSSIBLE_NAMES=lon -oo Y_POSSIBLE_NAMES=lat 2>/dev/null");
        $this->assertFalse($converter->layerInfo($this->tmpDir.'/points.dxf', 'entities')['hasCrs']);
        $geojson = $converter->toGeoJson($this->tmpDir.'/points.dxf', 'dxf', 'EPSG:4326');
        $this->assertCount(2, $geojson['features']);
        $this->expectException(CrsRequiredException::class);
        $converter->toGeoJson($this->tmpDir.'/points.dxf', 'dxf');
    }

    public function testDwgConvertedToDxf(): void
    {
        $converter = new OgrConverter();
        $csv = escapeshellarg($this->tmpDir.'/points.csv');
        $dxf = $this->tmpDir.'/points.dxf';
        exec('ogr2ogr -f DXF '.escapeshellarg($dxf)." {$csv} -oo X_POSSIBLE_NAMES=lon -oo Y_POSSIBLE_NAMES=lat 2>/dev/null");
        file_put_contents($this->tmpDir.'/drawing.dwg', 'not a DWG file');
        // A fake dwg2dxf (LibreDWG): dwg2dxf -y -o output input
        $fake = $this->tmpDir.'/dwg2dxf';
        file_put_contents($fake, "#!/bin/sh\ncp ".escapeshellarg($dxf)." \"\$3\"\n");
        chmod($fake, 0755);
        $converter->setDwgConverter($fake);
        $geojson = $converter->toGeoJson($this->tmpDir.'/drawing.dwg', 'dwg', 'EPSG:4326');
        $this->assertCount(2, $geojson['features']);
        $this->assertFalse(is_dir($this->tmpDir.'/drawing.dwg.dwg-convert'));

        // A DWG file has no CRS
        $this->expectException(CrsRequiredException::class);
        $converter->toGeoJson($this->tmpDir.'/drawing.dwg', 'dwg');
    }

    public function testGeographicExtent(): void
    {
        $this->assertTrue(OgrConverter::isGeographicExtent(array(-9.5, 37.0, -6.2, 42.1)));
        $this->assertFalse(OgrConverter::isGeographicExtent(array(-41316.6, 165270.4, -41316.6, 165270.4)));
        $this->assertFalse(OgrConverter::isGeographicExtent(null));
    }

    public function testInvalidFile(): void
    {
        file_put_contents($this->tmpDir.'/empty.zip', 'not a zip');
        $converter = new OgrConverter();
        $this->expectException(RuntimeException::class);
        $converter->toGeoJson($this->tmpDir.'/empty.zip', 'zip');
    }

    public function testSameGeometryType(): void
    {
        $square = array(array(array(0, 0), array(1, 0), array(1, 1), array(0, 0)));
        list($features, $type) = OgrConverter::sameGeometryType(array(
            array('type' => 'Feature', 'properties' => array(), 'geometry' => array('type' => 'Polygon', 'coordinates' => $square)),
            array('type' => 'Feature', 'properties' => array(), 'geometry' => array('type' => 'GeometryCollection', 'geometries' => array(
                array('type' => 'LineString', 'coordinates' => array(array(0, 0), array(1, 1))),
                array('type' => 'Polygon', 'coordinates' => $square),
            ))),
            array('type' => 'Feature', 'properties' => array(), 'geometry' => array('type' => 'Point', 'coordinates' => array(0, 0))),
        ));
        $this->assertEquals('MultiPolygon', $type);
        $this->assertEquals(array('type' => 'MultiPolygon', 'coordinates' => array($square)), $features[0]['geometry']);
        $this->assertEquals(array('type' => 'MultiPolygon', 'coordinates' => array($square)), $features[1]['geometry']);
        $this->assertNull($features[2]['geometry']);
    }

    public function testFromGeoJson(): void
    {
        $converter = new OgrConverter();
        $polygon = array('type' => 'Polygon', 'coordinates' => array(array(
            array(-9.1, 39.3), array(-9.09, 39.3), array(-9.09, 39.31), array(-9.1, 39.3),
        )));
        $line = array('type' => 'LineString', 'coordinates' => array(array(-9.1, 39.3), array(-9.09, 39.31)));
        $layers = array(
            'area' => array('features' => array(
                array('type' => 'Feature', 'properties' => array('area_m2' => 12.5), 'geometry' => $polygon),
            )),
            'roads' => array('features' => array(
                array('type' => 'Feature', 'properties' => array('name' => 'Óbidos'), 'geometry' => $line),
            )),
        );
        foreach (array('gpkg', 'xlsx', 'kml', 'shp') as $format) {
            $content = $converter->fromGeoJson($layers, $format, 'EPSG:3763', $this->tmpDir.'/export-'.$format);
            $this->assertNotEmpty($content, $format);
            $this->assertDirectoryDoesNotExist($this->tmpDir.'/export-'.$format);
        }
        $file = $this->tmpDir.'/result.gpkg';
        file_put_contents($file, $converter->fromGeoJson($layers, 'gpkg', 'EPSG:3763', $this->tmpDir.'/export'));
        $this->assertEquals(array('area', 'roads'), $converter->layers($file));
    }

    public function testFromGeoJsonRefusesBadNames(): void
    {
        $this->expectException(\RuntimeException::class);
        (new OgrConverter())->fromGeoJson(array('../x' => array('features' => array())), 'gpkg', 'EPSG:3763', $this->tmpDir.'/export');
    }
}
