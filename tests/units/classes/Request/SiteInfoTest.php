<?php

use Lizmap\Request\SiteInfo;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 *
 * @coversNothing
 */
class SiteInfoTest extends TestCase
{
    protected const LAYER = array('name' => 'soil', 'title' => 'Soil', 'typeName' => 'soil', 'abstract' => '', 'link' => '');

    public function testLayers(): void
    {
        $polygon = array('type' => 'layer', 'geometryType' => 'polygon', 'popup' => 'True');
        $layers = SiteInfo::layers((object) array(
            'Land use' => (object) ($polygon + array(
                'title' => 'Land use plan',
                'shortname' => 'land',
                'abstract' => '<p>Rules &amp; uses</p>',
                'link' => 'https://example.org/plan',
            )),
            'My zones' => (object) ($polygon + array('link' => 'javascript:alert(1)')),
            'no popup' => (object) array('type' => 'layer', 'geometryType' => 'polygon', 'popup' => 'False'),
            'roads' => (object) array('type' => 'layer', 'geometryType' => 'line', 'popup' => 'True'),
            'group' => (object) array('type' => 'group', 'popup' => 'True'),
        ));
        $this->assertEquals(array(
            array('name' => 'Land use', 'title' => 'Land use plan', 'typeName' => 'land', 'abstract' => 'Rules & uses', 'link' => 'https://example.org/plan'),
            array('name' => 'My zones', 'title' => 'My zones', 'typeName' => 'My_zones', 'abstract' => '', 'link' => ''),
        ), $layers);
    }

    public static function points(): array
    {
        return array(
            'valid' => array('-9.15', '39.36', array('type' => 'Point', 'coordinates' => array(-9.15, 39.36))),
            'missing' => array(null, '39.36', null),
            'text' => array('1); DROP TABLE a', '39.36', null),
            'out of the world' => array('181', '0', null),
        );
    }

    #[DataProvider('points')]
    public function testPoint($longitude, $latitude, $expected): void
    {
        $this->assertEquals($expected, SiteInfo::point($longitude, $latitude));
    }

    public function testResult(): void
    {
        $result = array(
            'status' => 'ok',
            'fields' => array(
                array('name' => 'gid', 'alias' => 'gid'),
                array('name' => 'class', 'alias' => 'Class'),
                array('name' => 'note', 'alias' => 'note'),
                array('name' => 'level', 'alias' => 'level'),
            ),
            'features' => array(array('properties' => array('gid' => 3, 'class' => 'Urban', 'note' => ' ', 'level' => 0))),
            'truncated' => false,
        );
        $info = SiteInfo::result(self::LAYER, $result, array('gid'));
        $this->assertEquals(SiteInfo::APPLIES, $info['status']);
        // Neither the identifier nor the empty value, but the zero
        $this->assertEquals(array(array(
            array('label' => 'Class', 'value' => 'Urban'),
            array('label' => 'level', 'value' => '0'),
        )), $info['features']);
        // An identifier with an alias is shown
        $result['fields'][0]['alias'] = 'Process';
        $this->assertEquals('Process', SiteInfo::result(self::LAYER, $result, array('gid'))['features'][0][0]['label']);
    }

    public function testOnlyACheckedLayerIsAbsent(): void
    {
        $this->assertEquals(SiteInfo::ABSENT, SiteInfo::result(self::LAYER, array('status' => 'ok', 'features' => array()))['status']);
        foreach (array('forbidden', 'unsupported', 'error', 'skipped') as $status) {
            $this->assertEquals(SiteInfo::UNCHECKED, SiteInfo::result(self::LAYER, array('status' => $status))['status']);
        }
    }
}
