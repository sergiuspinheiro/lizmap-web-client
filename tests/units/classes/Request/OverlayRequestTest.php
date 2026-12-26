<?php

use Lizmap\Request\OverlayRequest;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 *
 * @coversNothing
 */
class OverlayRequestTest extends TestCase
{
    public function testMeasures()
    {
        // A polygon: area and share of the area analysed
        $feature = OverlayRequest::measures(array('classe' => 'Espaços agrícolas'), 2416.1349, 0, 2954.68, array(1, 2, 3, 4));
        $this->assertEquals(2416.13, $feature['area']);
        $this->assertEquals(81.77, $feature['percent']);
        $this->assertNull($feature['length']);
        $this->assertEquals(array(1, 2, 3, 4), $feature['extent']);
        // A line: its length
        $feature = OverlayRequest::measures(array(), 0, 12.345, 2954.68, null);
        $this->assertNull($feature['area']);
        $this->assertNull($feature['percent']);
        $this->assertEquals(12.35, $feature['length']);
        // The area analysed is a point: no share
        $feature = OverlayRequest::measures(array(), 10, 0, 0, null);
        $this->assertNull($feature['percent']);
        // Rounding errors: never more than 100 %
        $this->assertEquals(100, OverlayRequest::measures(array(), 100.001, 0, 100, null)['percent']);
    }

    public function testSearchExtent()
    {
        // The extent of a point must have an area, else PostGIS finds nothing
        list($xmin, $ymin, $xmax, $ymax) = OverlayRequest::searchExtent(array(-9.157, 39.36, -9.157, 39.36));
        $this->assertLessThan(-9.157, $xmin);
        $this->assertGreaterThan(-9.157, $xmax);
        $this->assertLessThan(39.36, $ymin);
        $this->assertGreaterThan(39.36, $ymax);
        // A margin in proportion of the size
        $this->assertEqualsWithDelta(array(-0.1, -0.1, 10.1, 5.1), OverlayRequest::searchExtent(array(0, 0, 10, 5)), 0.000001);
    }

    public function testAreaSql()
    {
        $cnx = new class {
            public $sql = '';

            public function quote($text)
            {
                return "'".str_replace("'", "''", $text)."'";
            }

            public function query($sql)
            {
                $this->sql = $sql;

                return new class {
                    public function fetch()
                    {
                        return (object) array('geojson' => '{"type":"Polygon"}', 'area' => '12.5', 'xmin' => 1, 'ymin' => 2, 'xmax' => 3, 'ymax' => 4);
                    }
                };
            }
        };
        $area = OverlayRequest::area($cnx, array(array('type' => 'Point', 'coordinates' => array(-9.2, 39.3)), array('type' => 'Point', 'coordinates' => array(0, "1'"))), 10);
        $this->assertEquals(12.5, $area['area']);
        $this->assertEquals(array(1.0, 2.0, 3.0, 4.0), $area['extent']);
        $this->assertStringContainsString('ST_Buffer(g::geography, 10)', $cnx->sql);
        // The geometries are quoted
        $this->assertStringContainsString("\"1''\"", $cnx->sql);
    }

    public function testAreaInCrs()
    {
        $connection = static function ($empty) {
            return new class($empty) {
                public $sql = '';

                public function __construct(protected $empty) {}

                public function quote($text)
                {
                    return "'".str_replace("'", "''", $text)."'";
                }

                public function query($sql)
                {
                    $this->sql = $sql;

                    return new class($this->empty) {
                        public function __construct(protected $empty) {}

                        public function fetch()
                        {
                            return (object) array('wkt' => 'WKT', 'lizmap_empty' => $this->empty, 'xmin' => '1', 'ymin' => '2', 'xmax' => '3', 'ymax' => '4.5');
                        }
                    };
                }
            };
        };
        $cnx = $connection('f');
        $this->assertEquals(array('wkt' => 'WKT', 'extent' => array(1.0, 2.0, 3.0, 4.5)), OverlayRequest::areaInCrs($cnx, "{'}", 3763));
        $this->assertStringContainsString("ST_GeomFromGeoJSON('{''}')", $cnx->sql);
        $this->assertStringContainsString(', 3763)', $cnx->sql);
        // A point has no polygon
        $this->assertEquals('', OverlayRequest::areaInCrs($connection('t'), '{}', 3763)['wkt']);
    }

    public function testCountPositions()
    {
        $this->assertEquals(1, OverlayRequest::countPositions(array(array('type' => 'Point', 'coordinates' => array(-9.2, 39.3)))));
        $this->assertEquals(5, OverlayRequest::countPositions(array(
            array('type' => 'Polygon', 'coordinates' => array(array(array(0, 0), array(1, 0), array(1, 1), array(0, 0)))),
            array('type' => 'Point', 'coordinates' => array(2, 2)),
        )));
    }

    public function testNeighbours()
    {
        $cnx = new class {
            public $queries = array();

            public function quote($text)
            {
                return "'".str_replace("'", "''", $text)."'";
            }

            public function encloseName($name)
            {
                return '"'.$name.'"';
            }

            public function query($sql)
            {
                $this->queries[] = $sql;
                $extent = array('xmin' => 1, 'ymin' => 2, 'xmax' => 3, 'ymax' => 4);
                if (count($this->queries) === 1) {
                    $records = array((object) ($extent + array('geojson' => '{"type":"Point"}', 'area' => '0')));
                } elseif (count($this->queries) === 2) {
                    $records = array((object) ($extent + array('origin' => '0101', 'geojson' => '{"type":"Polygon"}')));
                } else {
                    $records = array(
                        (object) array('name' => 'start', 'lizmap_distance' => '0', 'lizmap_own' => 't', 'lizmap_geojson' => null),
                        (object) array('name' => 'near', 'lizmap_distance' => '3.14', 'lizmap_own' => 'f', 'lizmap_geojson' => '{"type":"Polygon"}'),
                        (object) array('name' => 'far', 'lizmap_distance' => '9', 'lizmap_own' => 'f', 'lizmap_geojson' => null),
                    );
                }

                return new class($records) extends ArrayIterator {
                    public function fetch()
                    {
                        return $this->current();
                    }
                };
            }
        };
        $request = new class($cnx) extends OverlayRequest {
            public function __construct($cnx)
            {
                $this->qgisLayer = new class($cnx) {
                    protected $cnx;

                    public function __construct($cnx)
                    {
                        $this->cnx = $cnx;
                    }

                    public function getDatasourceConnection()
                    {
                        return $this->cnx;
                    }

                    public function getSrid()
                    {
                        return 3763;
                    }
                };
                $this->datasource = (object) array('table' => '"parcels"', 'geocol' => 'geom');
            }

            protected function openLayer()
            {
                return 'ok';
            }

            protected function publishedFields()
            {
                return array(array('name' => 'name', 'alias' => 'Name'));
            }

            protected function extentWhere($cnx, array $extent)
            {
                return ' WHERE "login" = \'me\'';
            }
        };

        $result = $request->neighbours(array(array('type' => 'Point', 'coordinates' => array(-9.2, 39.3))), 10, true, 2);
        $this->assertEquals('ok', $result['status']);
        $this->assertTrue($result['truncated']);
        $this->assertCount(2, $result['features']);
        $this->assertTrue($result['features'][0]['own']);
        $this->assertFalse($result['features'][1]['own']);
        $this->assertEquals(3.1, $result['features'][1]['distance']);
        $this->assertEquals(array('name' => 'near'), $result['features'][1]['properties']);
        // The filters of the user apply to the starting parcels and to the neighbours
        $this->assertStringContainsString('FROM "parcels" WHERE "login" = \'me\'', $cnx->queries[1]);
        $this->assertStringContainsString('FROM "parcels" WHERE "login" = \'me\'', $cnx->queries[2]);
        $this->assertStringContainsString('UNION ALL', $cnx->queries[1]);

        // Only from the geometries drawn
        $cnx->queries = array();
        $request->neighbours(array(array('type' => 'Point', 'coordinates' => array(-9.2, 39.3))), 10, false);
        $this->assertStringNotContainsString('UNION ALL', $cnx->queries[1]);
    }
}
