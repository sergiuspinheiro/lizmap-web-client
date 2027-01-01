<?php

use Lizmap\LocationPlan\PlanSheet;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 *
 * @coversNothing
 */
class PlanSheetTest extends TestCase
{
    /** A map of 186 x 186 mm at 1:5000 */
    protected const MAP = array('id' => 'map0', 'width' => 186, 'height' => 186, 'extent' => array(-88765, -34100, -87835, -33170));

    protected function template($title, array $map = array()): array
    {
        return array('title' => $title, 'maps' => array(
            array('id' => 'map1', 'overviewMap' => 'map0') + self::MAP,
            $map + self::MAP,
        ));
    }

    public function testFromTemplates(): void
    {
        $sheets = PlanSheet::fromTemplates(array(
            (object) $this->template('planta_ordenamento_do_solo'),
            $this->template('A4 landscape'),
            $this->template('Planta_Condicionantes'),
            array('title' => 'planta_sem mapa', 'maps' => array()),
            array('title' => 'planta_sem lista'),
        ));
        $this->assertEquals(array('planta_ordenamento_do_solo', 'Planta_Condicionantes'), array_map(static function ($sheet) {
            return $sheet->layout();
        }, $sheets));
        $this->assertEquals('Ordenamento do solo', $sheets[0]->title());
        $this->assertEquals('Condicionantes', $sheets[1]->title());

        $many = array_map(function ($i) {
            return $this->template('planta_'.$i);
        }, range(1, 15));
        $this->assertCount(PlanSheet::MAX_SHEETS, PlanSheet::fromTemplates($many));
    }

    public function testChosenSheets(): void
    {
        $templates = array($this->template('planta_ordenamento'), $this->template('A4 landscape'), $this->template('REN & RAN'), array('title' => 'sem mapa', 'maps' => array()));
        $sheets = PlanSheet::fromTemplates($templates, 'REN%20%26%20RAN=Condicionantes&A4%20landscape=&deleted=Old&sem%20mapa=x');
        $this->assertSame(array('REN & RAN', 'A4 landscape'), array_map(fn ($sheet) => $sheet->layout(), $sheets));
        $this->assertSame(array('Condicionantes', 'A4 landscape'), array_map(fn ($sheet) => $sheet->title(), $sheets));
        $this->assertSame(5000, $sheets[0]->layoutScale());
        $this->assertSame(0, $sheets[0]->mapIndex());
    }

    public function testNoMap(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new PlanSheet(array('title' => 'planta_x', 'maps' => array()));
    }

    public static function scales(): array
    {
        return array(
            // The size of the map is rounded in the project
            'rounded' => array(array('width' => 186.01), array(0, 0, 100, 100), 5000, true),
            'another scale' => array(array('extent' => array(1000, 0, 1232.5, 232.5)), array(0, 0, 100, 100), 1250, true),
            'fits exactly' => array(array(), array(0, 0, 837, 10), 5000, true),
            'too wide' => array(array(), array(0, 0, 838, 10), 10000, false),
            'too high' => array(array(), array(0, 0, 10, 2000), 15000, false),
            'too large' => array(array(), array(0, 0, 100000, 10), null, false),
            // 0.0108° at the latitude 39.35 are 930 m
            'degrees' => array(array('extent' => array(-9.16, 39.345, -9.149197, 39.355)), array(0, 0, 10, 10), 5000, true),
            'no extent' => array(array('extent' => array()), array(0, 0, 10, 10), 5000, true),
        );
    }

    #[DataProvider('scales')]
    public function testScale($map, $extent, $scale, $isLayoutScale): void
    {
        $sheet = new PlanSheet($this->template('planta_x', $map));
        $this->assertSame($scale, $sheet->scale($extent));
        $this->assertSame($isLayoutScale, $sheet->isLayoutScale($scale));
    }

    public function testPrintParameters(): void
    {
        $wkt = 'POLYGON((0 0,100 0,100 50,0 0))';
        $sheet = new PlanSheet($this->template('planta_x', array('grid' => true)));
        $parameters = $sheet->printParameters(array(0, 0, 100, 50), $wkt, 5000, 'EPSG:3763', array('numero' => 'N.º 1', 'TEMPLATE' => 'other'));
        $this->assertEquals('-415.000,-440.000,515.000,490.000', $parameters['map0:EXTENT']);
        $this->assertEquals($wkt, $parameters['map0:HIGHLIGHT_GEOM']);
        $this->assertNotFalse(simplexml_load_string($parameters['map0:HIGHLIGHT_SYMBOL']));
        $this->assertEquals('EPSG:3763', $parameters['CRS']);
        $this->assertEquals('N.º 1', $parameters['numero']);
        // A label does not replace a parameter of the request
        $this->assertEquals('planta_x', $parameters['TEMPLATE']);
        // The grid is asked, else QGIS Server hides it
        $this->assertEquals('250', $parameters['map0:GRID_INTERVAL_X']);
        $this->assertEquals('250', $parameters['map0:GRID_INTERVAL_Y']);
    }

    public function testPrintParametersOfPoint(): void
    {
        $sheet = new PlanSheet($this->template('planta_x'));
        $parameters = $sheet->printParameters(array(10, 20, 10, 20), '', 1000, 'EPSG:3763', array());
        // A circle of 3 mm at 1:1000
        $this->assertStringStartsWith('POLYGON((13.000 20.000,', $parameters['map0:HIGHLIGHT_GEOM']);
        $this->assertStringEndsWith(',13.000 20.000))', $parameters['map0:HIGHLIGHT_GEOM']);
        $this->assertArrayNotHasKey('map0:GRID_INTERVAL_X', $parameters);
    }
}
