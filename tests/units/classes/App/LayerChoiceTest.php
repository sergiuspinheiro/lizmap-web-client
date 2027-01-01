<?php

use Lizmap\App\LayerChoice;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 *
 * @coversNothing
 */
class LayerChoiceTest extends TestCase
{
    public function testSuggestedFields(): void
    {
        $fields = fn (array $names) => array_map(fn ($name) => array('name' => $name, 'alias' => $name), $names);
        $this->assertSame(
            array('artigo', 'seccao', 'freguesia'),
            LayerChoice::suggestedFields('parcels', $fields(array('gid', 'freguesia', 'proprietario', 'seccao', 'artigo', 'nif_artigo')))
        );
        $this->assertSame(
            array('nome_rua', 'n_policia', 'localidade'),
            LayerChoice::suggestedFields('addresses', $fields(array('gid', 'localidade', 'n_policia', 'nome_rua')))
        );
        // By the alias too
        $this->assertSame(array('c1'), LayerChoice::suggestedFields('parcels', array(array('name' => 'c1', 'alias' => 'Artigo matricial'))));
        $this->assertSame(array(), LayerChoice::suggestedFields('parcels', $fields(array('gid', 'area'))));
    }

    public function testPersonalData(): void
    {
        foreach (array('proprietario', 'PROPRIETÁRIO', 'nif', 'nif_titular', 'e-mail', 'telefone') as $name) {
            $this->assertTrue(LayerChoice::isPersonal($name), $name);
        }
        $this->assertTrue(LayerChoice::isPersonal('c2', 'Nome do proprietário'));
        foreach (array('artigo', 'nome_rua', 'freguesia', 'bairro', 'significado') as $name) {
            $this->assertFalse(LayerChoice::isPersonal($name), $name);
        }
    }

    public function testSuggestedLayer(): void
    {
        $this->assertTrue(LayerChoice::isSuggested('parcels', 'Cadastro predial'));
        $this->assertTrue(LayerChoice::isSuggested('planParcels', 'Prédios rústicos'));
        $this->assertTrue(LayerChoice::isSuggested('addresses', 'Números de polícia'));
        $this->assertFalse(LayerChoice::isSuggested('parcels', 'Moradas'));
    }
}
