<?php

use Lizmap\Request\PlaceSearchRequest;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 *
 * @coversNothing
 */
class PlaceSearchRequestTest extends TestCase
{
    public static function parcels(): array
    {
        return array(
            array('Artigo 123', array(array('123'))),
            array('art. 123 secção B, Gaeiras', array(array('123'), array('b'), array('gaeiras'))),
            array('U-45', array(array('u'), array('45'))),
            array('B12', array(array('b'), array('12'))),
            array('prédio n.º 7 da freguesia de Óbidos', array(array('7'), array('obidos'))),
            // An address, or a word alone, is not a parcel
            array('Óbidos', array()),
            array('artigo', array()),
            array("'; DROP TABLE x; --", array()),
        );
    }

    /**
     * @dataProvider parcels
     */
    #[PHPUnit\Framework\Attributes\DataProvider('parcels')]
    public function testParcelWords(string $query, array $words): void
    {
        $this->assertSame($words, PlaceSearchRequest::words($query, PlaceSearchRequest::PARCELS));
    }

    public function testAddressWords(): void
    {
        $words = static function ($query) { return PlaceSearchRequest::words($query, PlaceSearchRequest::ADDRESSES); };
        $this->assertSame(array(array('rua', 'r'), array('direita'), array('12')), $words('R. Direita, nº 12'));
        $this->assertSame(array(array('praca', 'pc', 'pca'), array('santa', 'sta'), array('maria')), $words('Praça de Sta. Maria'));
        // A number alone is not an address
        $this->assertSame(array(), $words('123'));
        $this->assertSame(array(), $words('ab'));
        $this->assertCount(10, $words(str_repeat('palavra ', 50)));
    }

    public static function patternMatches(): array
    {
        return array(
            array(array('12'), '12', true),
            array(array('12'), '0012', true),
            array(array('12'), '123', false),
            array(array('12'), '312', false),
            array(array('0012'), '12', true),
            array(array('0'), '0', true),
            array(array('b'), '12 b gaeiras', true),
            array(array('b'), '12 bairro', false),
            array(array('u'), 'u45', true),
            array(array('dir'), 'rua direita', true),
            array(array('reita'), 'rua direita', false),
            array(array('rua', 'r'), 'r. direita', true),
            array(array('rua', 'r'), 'travessa direita', false),
        );
    }

    /**
     * @dataProvider patternMatches
     */
    #[PHPUnit\Framework\Attributes\DataProvider('patternMatches')]
    public function testPattern(array $forms, string $text, bool $found): void
    {
        $this->assertSame($found, (bool) preg_match('/'.PlaceSearchRequest::pattern($forms).'/', $text));
    }

    public function testLabel(): void
    {
        $fields = array(array('name' => 'artigo', 'alias' => 'Artigo'), array('name' => 'seccao', 'alias' => 'Secção'), array('name' => 'freg', 'alias' => 'Freguesia'));
        $record = (object) array('artigo' => 12, 'seccao' => null, 'freg' => 'Gaeiras');
        $this->assertSame('Artigo 12 · Freguesia Gaeiras', PlaceSearchRequest::label($fields, $record, PlaceSearchRequest::PARCELS));
        $this->assertSame('12, Gaeiras', PlaceSearchRequest::label($fields, $record, PlaceSearchRequest::ADDRESSES));
    }
}
