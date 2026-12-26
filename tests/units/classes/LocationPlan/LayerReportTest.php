<?php

use Lizmap\LocationPlan\LayerReport;
use Lizmap\Request\SiteInfo;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 *
 * @coversNothing
 */
class LayerReportTest extends TestCase
{
    protected const LAYER = array('name' => 'soil', 'title' => 'Soil', 'typeName' => 'soil', 'abstract' => '', 'link' => '');

    protected function layerResult(array $features, $status = 'ok'): array
    {
        return array(
            'status' => $status,
            'fields' => array(array('name' => 'id', 'alias' => 'id'), array('name' => 'class', 'alias' => 'Class')),
            'features' => array_map(static function ($feature) {
                return array('properties' => array('id' => $feature[0], 'class' => $feature[1]), 'area' => $feature[2], 'percent' => null);
            }, $features),
            'truncated' => false,
        );
    }

    public function testZones(): void
    {
        $report = LayerReport::make(self::LAYER, $this->layerResult(array(
            array(1, 'Urban', 100.0),
            array(2, 'Farm', 150.0),
            array(3, 'Urban', 200.0),
            // Only touches the limit of the parcel
            array(4, 'Forest', null),
        )), array('id'), 1000);
        $this->assertEquals(SiteInfo::APPLIES, $report['status']);
        $this->assertEquals(array('Urban', 'Farm'), array_map(static function ($attributes) {
            return $attributes[0]['value'];
        }, $report['features']));
        $this->assertEquals(array(
            array('area' => 300.0, 'percent' => 30.0, 'parts' => 2),
            array('area' => 150.0, 'percent' => 15.0, 'parts' => 1),
        ), $report['measures']);
        $this->assertEquals(45.0, $report['percent']);
    }

    public function testOnlyTouches(): void
    {
        $report = LayerReport::make(self::LAYER, $this->layerResult(array(array(1, 'Forest', null))), array('id'), 1000);
        $this->assertEquals(SiteInfo::ABSENT, $report['status']);
        $this->assertNull($report['percent']);
    }

    public function testPoint(): void
    {
        $report = LayerReport::make(self::LAYER, $this->layerResult(array(array(1, 'Forest', null))), array('id'), 0);
        $this->assertEquals(SiteInfo::APPLIES, $report['status']);
        $this->assertNull($report['percent']);
        $this->assertEquals(array(array('area' => null, 'percent' => null, 'parts' => 1)), $report['measures']);
    }

    public function testUnchecked(): void
    {
        // Never given as a layer which does not apply
        foreach (array('error', 'skipped') as $status) {
            $this->assertEquals(SiteInfo::UNCHECKED, LayerReport::make(self::LAYER, array('status' => $status), array(), 1000)['status']);
        }
    }
}
