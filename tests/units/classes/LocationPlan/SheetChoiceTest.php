<?php

use Lizmap\LocationPlan\SheetChoice;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 *
 * @coversNothing
 */
class SheetChoiceTest extends TestCase
{
    public function testParse(): void
    {
        $this->assertSame(array(), SheetChoice::parse(''));
        $this->assertSame(array('planta_A' => 'A & B', 'c=d' => ''), SheetChoice::parse('planta_A=A%20%26+B&c%3Dd'));
        $this->assertNull(SheetChoice::parse('=title'));
        $this->assertNull(SheetChoice::parse('a%0A=b'));
        $this->assertNull(SheetChoice::parse('a=%FF'));
        $this->assertNull(SheetChoice::parse(implode('&', array_map(fn ($i) => $i.'x=', range(1, 11)))));
    }

    public function testThemes(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'qgs');
        file_put_contents($file, '<qgis><Layouts><Layout name="One"><LayoutItem type="65639" followPreset="true" followPresetName="Ordenamento"/>'
            .'<LayoutItem type="65641" id="nota"/><LayoutItem type="65639" followPreset="false" followPresetName="Old" keepLayerSet="true"/></Layout>'
            .'<Layout name="Two"><LayoutItem type="65639" followPreset="true" followPresetName=""/></Layout></Layouts></qgis>');

        try {
            $this->assertSame(array('One' => array('Ordenamento', ''), 'Two' => array(null)), SheetChoice::themes($file));
        } finally {
            unlink($file);
        }
        $this->assertSame(array(), SheetChoice::themes('/none.qgs'));
    }
}
