<?php

use Lizmap\LocationPlan\PlanDocument;
use PHPUnit\Framework\TestCase;
use setasign\Fpdi\Tfpdf\Fpdi;

/**
 * @internal
 *
 * @coversNothing
 */
class PlanDocumentTest extends TestCase
{
    protected function plan(array $layers): array
    {
        return array(
            'number' => '2026/00001', 'date' => '26/12/2026 09:00', 'organisation' => 'Município', 'map' => 'PDM',
            'applicant' => '', 'purpose' => 'Licenciamento', 'area' => 1250.4, 'crs' => 'EPSG:3763', 'center' => array(-88250.5, -33500.2),
            'sheets' => array(array('title' => 'Ordenamento', 'scale' => 5000, 'fixed' => true)),
            'layers' => $layers,
        );
    }

    protected function layer($status, $features): array
    {
        $attributes = array(array('label' => 'Class', 'value' => 'Solo rústico'));

        return array(
            'title' => 'Classificação', 'abstract' => 'Regras', 'link' => 'https://example.org', 'status' => $status, 'truncated' => false, 'percent' => 10,
            'features' => array_fill(0, $features, $attributes),
            'measures' => array_fill(0, $features, array('area' => 12.0, 'percent' => 1.0, 'parts' => 2)),
        );
    }

    public function testMake(): void
    {
        $sheet = (string) tempnam(sys_get_temp_dir(), 'sheet');
        $pdf = new Fpdi('L', 'mm', 'A3');
        $pdf->AddPage();
        $pdf->AddPage();
        $pdf->Output('F', $sheet);

        $keys = array();
        $translate = static function ($key, $values) use (&$keys) {
            $keys[$key] = $values;

            return $key === 'decimal.separator' ? ',' : $key;
        };

        try {
            // Enough features to need several pages
            $content = (new PlanDocument($this->plan(array(
                $this->layer('applies', 60), $this->layer('absent', 0), $this->layer('unchecked', 0),
            )), $translate))->make(array($sheet));
            file_put_contents($sheet, $content);
            $result = new Fpdi();
            $pages = $result->setSourceFile($sheet);
            $size = $result->getTemplateSize($result->importPage(1));
        } finally {
            unlink($sheet);
        }
        $this->assertGreaterThan(4, $pages);
        // The size of the sheets is kept
        $this->assertEqualsWithDelta(420, $size['width'], 0.1);
        $this->assertEquals(array($pages, '{nb}'), $keys['page']);
        $this->assertEquals(array("-88\u{a0}250,50", "-33\u{a0}500,20", 'EPSG:3763'), $keys['center']);
        foreach (array('applies', 'absent', 'unchecked', 'unchecked.help', 'warning') as $key) {
            $this->assertArrayHasKey($key, $keys);
        }
        // Nothing for an empty value
        $this->assertArrayNotHasKey('field.applicant', $keys);
        $this->assertArrayNotHasKey('nothing', $keys);
    }

    public function testNothingApplies(): void
    {
        $keys = array();
        (new PlanDocument($this->plan(array()), static function ($key) use (&$keys) {
            $keys[] = $key;

            return $key;
        }))->make(array());
        $this->assertContains('nothing', $keys);
    }

    public function testTestMark(): void
    {
        $keys = array();
        $translate = static function ($key) use (&$keys) {
            $keys[$key] = ($keys[$key] ?? 0) + 1;

            return $key;
        };
        (new PlanDocument(array('test' => true, 'notice' => 'Nota do município') + $this->plan(array()), $translate))->make(array());
        $this->assertSame(1, $keys['test']);
        $this->assertArrayNotHasKey('warning', $keys);
    }
}
