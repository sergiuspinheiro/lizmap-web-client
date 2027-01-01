<?php

/**
 * The document of a location plan: the sheets printed by QGIS Server, then the
 * report of what applies to the parcel, in one PDF with numbered pages.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\LocationPlan;

use Lizmap\Request\SiteInfo;
use setasign\Fpdi\Tfpdf\Fpdi;

class PlanDocument extends Fpdi
{
    /** Margin of the pages of the report, in millimeters */
    protected const MARGIN = 15;

    /** Maximum number of attributes of a feature in the report */
    protected const MAX_ATTRIBUTES = 12;

    /** @var array the data of the plan */
    protected $plan;

    /** @var callable gives a text from its key and its values */
    protected $translate;

    /**
     * @param array    $plan      the data of the plan: number, date, organisation, map, area, crs, center,
     *                            applicant, purpose, notice (empty for the usual one), test, verifyUrl (page to check the document), sheets (title, scale, fixed) and layers (from LayerReport::make())
     * @param callable $translate gives a text from its key and its values
     */
    public function __construct(array $plan, callable $translate)
    {
        parent::__construct('P', 'mm', 'A4');
        $this->plan = $plan;
        $this->translate = $translate;
        // Before the fonts: they then have all the digits of the number of pages
        $this->AliasNbPages();
        foreach (array('' => '', 'B' => '-Bold') as $style => $suffix) {
            $this->AddFont('DejaVu', $style, 'DejaVuSansCondensed'.$suffix.'.ttf', true);
        }
        $this->SetMargins(self::MARGIN, self::MARGIN);
        $this->cMargin = 0;
        $this->SetTitle($this->tr('title').' '.$plan['number'], true);
        $this->SetAuthor($plan['organisation'], true);
        $this->SetCreator('Lizmap', true);
    }

    /**
     * Make the document.
     *
     * @param list<string> $files the PDF files of the sheets
     *
     * @return string the content of the PDF
     */
    public function make(array $files): string
    {
        foreach ($files as $file) {
            $count = $this->setSourceFile($file);
            for ($page = 1; $page <= $count; ++$page) {
                $template = $this->importPage($page);
                $size = $this->getTemplateSize($template);
                $this->SetAutoPageBreak(false);
                $this->AddPage($size['orientation'], array($size['width'], $size['height']));
                $this->useTemplate($template);
            }
        }
        $this->SetAutoPageBreak(true, self::MARGIN + 5);
        $this->AddPage('P', 'A4');
        $this->report();

        return $this->Output('S');
    }

    /**
     * The number of the document and of the page, at the bottom of all the pages.
     */
    public function Footer(): void
    {
        $this->SetFont('DejaVu', '', 6.5);
        $this->SetTextColor(70);
        $this->SetXY(self::MARGIN, -7);
        $width = $this->GetPageWidth() - 2 * self::MARGIN;
        $this->Cell($width / 2, 4, $this->tr('title').' '.$this->tr('number', $this->plan['number']), 0, 0, 'L');
        $this->Cell($width / 2, 4, $this->tr('page', $this->PageNo(), '{nb}'), 0, 0, 'R');
        $this->SetTextColor(0);
        if (!empty($this->plan['test'])) {
            $this->testMark();
        }
    }

    /**
     * A large outlined text across the page: a test is not a document, but what is under stays readable.
     */
    protected function testMark(): void
    {
        $text = $this->tr('test');
        $this->SetFont('DejaVu', 'B', 110);
        $x = $this->GetPageWidth() / 2 * $this->k;
        $y = $this->GetPageHeight() / 2 * $this->k;
        $angle = atan2($this->GetPageHeight(), $this->GetPageWidth());
        $this->SetDrawColor(200, 30, 30);
        $this->_out(sprintf('q 1 Tr 1 w %.5F %.5F %.5F %.5F %.2F %.2F cm', cos($angle), sin($angle), -sin($angle), cos($angle), $x, $y));
        // Around the center: the origin of Text() is the top of the page
        $this->Text(-$this->GetStringWidth($text) / 2, $this->GetPageHeight() + 13, $text);
        $this->_out('Q');
        $this->SetDrawColor(0);
    }

    protected function report(): void
    {
        $plan = $this->plan;
        $this->SetFont('DejaVu', '', 9);
        $this->paragraph($plan['organisation'], 5);
        $this->SetFont('DejaVu', 'B', 15);
        $this->paragraph($this->tr('report'), 8);
        $this->Ln(2);

        $rows = array(
            'field.number' => $plan['number'],
            'field.date' => $plan['date'],
            'field.map' => $plan['map'],
            'field.applicant' => $plan['applicant'],
            'field.purpose' => $plan['purpose'],
            'field.area' => $plan['area'] > 0 ? $this->measure($plan['area']) : $this->tr('point'),
            'field.center' => $this->tr('center', $this->decimal($plan['center'][0]), $this->decimal($plan['center'][1]), $plan['crs']),
            'field.sheets' => implode("\n", array_map(function ($sheet) {
                return $sheet['title'].' · 1:'.$sheet['scale'].($sheet['fixed'] ? '' : ' ('.$this->tr('scale.changed').')');
            }, $plan['sheets'])),
        );
        foreach ($rows as $key => $value) {
            if ($value !== '') {
                $this->row($this->tr($key), $value);
            }
        }

        $groups = array(SiteInfo::APPLIES => array(), SiteInfo::ABSENT => array(), SiteInfo::UNCHECKED => array());
        foreach ($plan['layers'] as $layer) {
            $groups[$layer['status']][] = $layer;
        }

        $this->title($this->tr('applies'));
        if (!$groups[SiteInfo::APPLIES]) {
            $this->SetFont('DejaVu', '', 9);
            $this->paragraph($this->tr('nothing'), 5);
        }
        foreach ($groups[SiteInfo::APPLIES] as $layer) {
            $this->layer($layer);
        }
        // Before the layers without result: a layer in error is not a layer which does not apply
        foreach (array(SiteInfo::UNCHECKED => 'unchecked', SiteInfo::ABSENT => 'absent') as $status => $key) {
            if ($groups[$status]) {
                $this->title($this->tr($key));
                $this->SetFont('DejaVu', '', 9);
                if ($status === SiteInfo::UNCHECKED) {
                    $this->paragraph($this->tr('unchecked.help'), 4.5);
                }
                $this->paragraph(implode('; ', array_column($groups[$status], 'title')).'.', 4.5);
            }
        }

        $this->title($this->tr('notes'));
        $this->SetFont('DejaVu', '', 8);
        $this->paragraph(($this->plan['notice'] ?? '') ?: $this->tr('warning'), 4);
        if (!empty($this->plan['verifyUrl'])) {
            $this->Ln(1);
            $this->Write(4, $this->tr('verify').' ');
            $this->SetTextColor(20, 70, 160);
            $this->Write(4, $this->plan['verifyUrl'], $this->plan['verifyUrl'].'?'.http_build_query(array('number' => $this->plan['number'])));
            $this->SetTextColor(0);
            $this->Ln(4);
        }
    }

    /**
     * A layer which applies: its features, with the area and the share of the parcel.
     */
    protected function layer(array $layer): void
    {
        $this->keep(20);
        $this->Ln(1.5);
        $this->SetFont('DejaVu', 'B', 10);
        $this->SetFillColor(232);
        $this->cMargin = 1.5;
        $this->MultiCell(0, 6, $layer['title'], 0, 'L', true);
        $this->cMargin = 0;
        if ($layer['abstract'] !== '') {
            $this->SetFont('DejaVu', '', 8);
            $this->paragraph($layer['abstract'], 4);
        }
        foreach ($layer['features'] as $index => $attributes) {
            $this->keep(12);
            $this->Ln(1);
            $measure = $layer['measures'][$index] ?? array('area' => null, 'percent' => null, 'parts' => 1);
            if ($measure['area'] !== null) {
                $this->SetFont('DejaVu', 'B', 8.5);
                $this->paragraph($this->tr('covers', $this->measure($measure['area']), $this->decimal($measure['percent']))
                    .($measure['parts'] > 1 ? ' ('.$this->tr('parts', $measure['parts']).')' : ''), 4.5);
            }
            foreach (array_slice($attributes, 0, self::MAX_ATTRIBUTES) as $attribute) {
                $this->row($attribute['label'], $attribute['value'], 8, 4.2);
            }
            if ($index < count($layer['features']) - 1) {
                $this->SetDrawColor(200);
                $this->Line(self::MARGIN, $this->GetY() + 0.8, $this->GetPageWidth() - self::MARGIN, $this->GetY() + 0.8);
                $this->Ln(0.8);
            }
        }
        if ($layer['truncated']) {
            $this->SetFont('DejaVu', 'B', 8);
            $this->paragraph($this->tr('truncated', count($layer['features'])), 4.5);
        }
        if ($layer['link'] !== '') {
            $this->SetFont('DejaVu', '', 8);
            $this->SetTextColor(20, 70, 160);
            $this->Write(4.5, $this->tr('link').': '.$layer['link'], $layer['link']);
            $this->SetTextColor(0);
            $this->Ln(4.5);
        }
    }

    /**
     * @param string $text
     */
    protected function title($text): void
    {
        $this->keep(25);
        $this->Ln(4);
        $this->SetFont('DejaVu', 'B', 11.5);
        $this->paragraph($text, 6);
        $this->SetDrawColor(120);
        $this->Line(self::MARGIN, $this->GetY(), $this->GetPageWidth() - self::MARGIN, $this->GetY());
        $this->Ln(1.5);
    }

    /**
     * A label and its value, side by side.
     *
     * @param string $label
     * @param string $value
     * @param float  $size   size of the font
     * @param float  $height height of a line
     */
    protected function row($label, $value, $size = 9, $height = 5): void
    {
        $labelWidth = 45;
        $this->keep($height * 2);
        $page = $this->PageNo();
        $top = $this->GetY();
        $this->SetFont('DejaVu', 'B', $size);
        $this->MultiCell($labelWidth, $height, $label, 0, 'L');
        $labelBottom = $this->PageNo() === $page ? $this->GetY() : $top;
        $this->SetFont('DejaVu', '', $size);
        if ($this->PageNo() === $page) {
            $this->SetXY(self::MARGIN + $labelWidth, $top);
        } else {
            $this->SetX(self::MARGIN + $labelWidth);
        }
        $this->SetLeftMargin(self::MARGIN + $labelWidth);
        $this->MultiCell(0, $height, $value, 0, 'L');
        $this->SetLeftMargin(self::MARGIN);
        $this->SetXY(self::MARGIN, $this->PageNo() === $page ? max($labelBottom, $this->GetY()) : $this->GetY());
    }

    /**
     * Go to the next page when there is not enough room.
     *
     * @param float $height the height needed, in millimeters
     */
    protected function keep($height): void
    {
        if ($this->GetY() + $height > $this->PageBreakTrigger) {
            $this->AddPage('P', 'A4');
        }
    }

    /**
     * @param string $text
     * @param float  $height height of a line
     */
    protected function paragraph($text, $height): void
    {
        $this->MultiCell(0, $height, $text, 0, 'L');
    }

    /**
     * @param float $area an area, m²
     */
    protected function measure($area): string
    {
        return ($area < 10 ? $this->decimal($area) : $this->decimal($area, 0)).' m²';
    }

    /**
     * @param float $value
     * @param int   $decimals
     */
    protected function decimal($value, $decimals = 2): string
    {
        return number_format((float) $value, $decimals, $this->tr('decimal.separator'), "\u{a0}");
    }

    /**
     * @param string $key
     * @param mixed  ...$values
     */
    protected function tr($key, ...$values): string
    {
        return (string) ($this->translate)($key, $values);
    }
}
