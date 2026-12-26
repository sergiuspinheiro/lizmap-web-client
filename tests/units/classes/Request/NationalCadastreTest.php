<?php

use Lizmap\Request\NationalCadastre;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 *
 * @coversNothing
 */
class NationalCadastreTest extends TestCase
{
    public function testIdentifier(): void
    {
        foreach (array('AAA001654171', 'aaa 001 654 171', 'NIC: AAA 001 654 171', ' nic AAA-001-654-171 ') as $query) {
            $this->assertSame('AAA001654171', NationalCadastre::identifier($query), $query);
        }
        foreach (array('AAA 001 654', 'artigo 123', 'AAA0016541711', 'AAA001654171&f=html', '') as $query) {
            $this->assertNull(NationalCadastre::identifier($query), $query);
        }
    }

    public function testRead(): void
    {
        $feature = array(
            'type' => 'Feature',
            'properties' => array('nationalcadastralreference' => 'AAA001654171'),
            'geometry' => array('type' => 'MultiPolygon', 'coordinates' => array(array(array(array(-9.1, 39.3), array(-9, 39.3), array(-9, 39.4), array(-9.1, 39.3))))),
        );
        $content = json_encode(array('type' => 'FeatureCollection', 'features' => array($feature)));
        $this->assertSame(array(array(
            'label' => 'NIC AAA 001 654 171',
            'geometry' => 'MULTIPOLYGON(((-9.1000000 39.3000000,-9.0000000 39.3000000,-9.0000000 39.4000000,-9.1000000 39.3000000)))',
        )), NationalCadastre::read($content, 'AAA001654171'));
        // Another parcel is never given for the one asked
        $this->assertSame(array(), NationalCadastre::read($content, 'AAA001654172'));
        $this->assertSame(array(), NationalCadastre::read('{"features":[]}', 'AAA001654171'));
        // An error of the service is not "nothing found"
        $this->assertNull(NationalCadastre::read('<html>', 'AAA001654171'));
    }
}
