<?php

/**
 * A sheet of a location plan: a print layout of the QGIS project, printed by
 * QGIS Server at a fixed scale, centered on the parcel.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\LocationPlan;

class PlanSheet
{
    /** The print layouts used have a name starting with it */
    public const PREFIX = 'planta_';

    /** Maximum number of sheets of a document */
    public const MAX_SHEETS = 10;

    /** The scales used when the parcel is larger than the map at the scale of the layout */
    public const SCALES = array(500, 1000, 2000, 2500, 5000, 10000, 15000, 20000, 25000, 50000, 100000, 200000);

    /** Share of the map that the parcel can fill */
    protected const FILL = 0.9;

    /** Interval of the grid, in millimeters on the sheet */
    protected const GRID_INTERVAL = 50;

    /** Radius of the circle around a place without parcel, in millimeters on the sheet */
    protected const MARK_RADIUS = 3;

    /** @var string */
    protected $layout;

    /** @var string */
    protected $mapId;

    /** @var float width of the map, in millimeters */
    protected $width;

    /** @var float height of the map, in millimeters */
    protected $height;

    /** @var int scale of the map in the layout */
    protected $layoutScale;

    /** @var bool the map has a grid in the layout */
    protected $hasGrid;

    /**
     * @param array $template a print template of the configuration of the project
     *
     * @throws \InvalidArgumentException when the layout has no map
     */
    public function __construct(array $template)
    {
        $map = self::mainMap($template);
        if ($map === null) {
            throw new \InvalidArgumentException('The layout '.$template['title'].' has no map');
        }
        $this->layout = $template['title'];
        $this->mapId = $map['id'];
        $this->width = (float) $map['width'];
        $this->height = (float) $map['height'];
        $this->layoutScale = self::scaleOf($map);
        $this->hasGrid = filter_var($map['grid'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * The sheets of a project, in the order of its layouts.
     *
     * @param iterable $templates the print templates of the configuration of the project, already filtered for the user
     *
     * @return list<PlanSheet>
     */
    public static function fromTemplates($templates): array
    {
        $sheets = array();
        foreach ($templates as $template) {
            $template = json_decode((string) json_encode($template), true);
            if (stripos($template['title'] ?? '', self::PREFIX) !== 0 || self::mainMap($template) === null) {
                continue;
            }
            $sheets[] = new self($template);
        }

        return array_slice($sheets, 0, self::MAX_SHEETS);
    }

    /**
     * The map of a layout, not its overview.
     *
     * @return null|array
     */
    protected static function mainMap(array $template)
    {
        foreach ($template['maps'] ?? array() as $map) {
            if (empty($map['overviewMap']) && ($map['width'] ?? 0) > 0 && ($map['height'] ?? 0) > 0) {
                return $map;
            }
        }

        return null;
    }

    /**
     * The scale of a map in its layout, as shown by QGIS.
     *
     * @param array $map a map of a print template
     */
    protected static function scaleOf(array $map): int
    {
        $extent = array_map('floatval', array_values($map['extent'] ?? array()));
        if (count($extent) !== 4) {
            return 5000;
        }
        list($xmin, $ymin, $xmax, $ymax) = $extent;
        $width = abs($xmax - $xmin);
        if (max(array_map('abs', $extent)) <= 360) {
            // A project in degrees
            $width *= 111319.49 * cos(deg2rad(($ymin + $ymax) / 2));
        }
        $scale = $width / ((float) $map['width'] / 1000);
        if ($scale < 1) {
            return 5000;
        }
        // 4999.7 is 5000: the size of a map is rounded in the project
        $step = 10 ** max(0, floor(log10($scale)) - 1) * 5;
        $rounded = round($scale / $step) * $step;

        return (int) ($rounded > 0 && abs($rounded - $scale) / $scale < 0.005 ? $rounded : round($scale));
    }

    public function layout(): string
    {
        return $this->layout;
    }

    /**
     * The title of the sheet: the name of the layout without the prefix.
     */
    public function title(): string
    {
        $title = trim(str_replace('_', ' ', substr($this->layout, strlen(self::PREFIX))));

        return $title === '' ? $this->layout : mb_strtoupper(mb_substr($title, 0, 1)).mb_substr($title, 1);
    }

    /**
     * The scale of the sheet for a parcel: the one of the layout, or the next
     * one of SCALES where the whole parcel is on the map.
     *
     * @param list<float> $extent the extent of the parcel, in meters
     *
     * @return null|int null when the parcel is too large
     */
    public function scale(array $extent)
    {
        foreach (array_merge(array($this->layoutScale), self::SCALES) as $scale) {
            if ($scale >= $this->layoutScale
                && $extent[2] - $extent[0] <= $this->width / 1000 * $scale * self::FILL
                && $extent[3] - $extent[1] <= $this->height / 1000 * $scale * self::FILL) {
                return $scale;
            }
        }

        return null;
    }

    /**
     * Is the scale the one of the layout.
     *
     * @param int $scale a scale, from scale()
     */
    public function isLayoutScale($scale): bool
    {
        return $scale === $this->layoutScale;
    }

    /**
     * The parameters of the GetPrint request of the sheet.
     *
     * The layers are the ones of the map in the layout: a theme or locked layers.
     *
     * @param list<float> $extent the extent of the parcel, in meters
     * @param string      $wkt    the parcel, or an empty text for a place without parcel, marked by a circle
     * @param int         $scale  the scale, from scale()
     * @param string      $crs    the CRS of the plan, in meters
     * @param array       $labels the texts of the labels of the layout, by id
     *
     * @return array<string, string>
     */
    public function printParameters(array $extent, $wkt, $scale, $crs, array $labels): array
    {
        $x = ($extent[0] + $extent[2]) / 2;
        $y = ($extent[1] + $extent[3]) / 2;
        $halfWidth = $this->width / 2000 * $scale;
        $halfHeight = $this->height / 2000 * $scale;
        $parameters = array(
            'SERVICE' => 'WMS',
            'REQUEST' => 'GetPrint',
            // 1.1.1: the coordinates are always x, y
            'VERSION' => '1.1.1',
            'FORMAT' => 'pdf',
            'FORMAT_OPTIONS' => 'TEXT_RENDER_FORMAT:AlwaysText',
            'TRANSPARENT' => 'true',
            'EXCEPTIONS' => 'application/vnd.ogc.se_xml',
            'DPI' => '200',
            'SRS' => $crs,
            'CRS' => $crs,
            'TEMPLATE' => $this->layout,
            $this->mapId.':EXTENT' => implode(',', array_map(static function ($value) {
                return number_format($value, 3, '.', '');
            }, array($x - $halfWidth, $y - $halfHeight, $x + $halfWidth, $y + $halfHeight))),
            $this->mapId.':HIGHLIGHT_GEOM' => $wkt !== '' ? $wkt : self::circle($x, $y, self::MARK_RADIUS / 1000 * $scale),
            $this->mapId.':HIGHLIGHT_SYMBOL' => self::symbol(),
        );
        if ($this->hasGrid) {
            // QGIS Server does not draw the grid of the layout without its interval
            $parameters[$this->mapId.':GRID_INTERVAL_X'] = $parameters[$this->mapId.':GRID_INTERVAL_Y']
                = (string) ($scale * self::GRID_INTERVAL / 1000);
        }
        // A label never replaces a parameter of the request
        foreach ($labels as $id => $text) {
            $parameters += array($id => $text);
        }

        return $parameters;
    }

    /**
     * @param float $x
     * @param float $y
     * @param float $radius
     *
     * @return string a circle, in WKT
     */
    protected static function circle($x, $y, $radius): string
    {
        $points = array();
        for ($i = 0; $i <= 36; ++$i) {
            $angle = deg2rad(($i % 36) * 10);
            $points[] = sprintf('%.3F %.3F', $x + $radius * cos($angle), $y + $radius * sin($angle));
        }

        return 'POLYGON(('.implode(',', $points).'))';
    }

    /**
     * The outline of the parcel, without fill: the map stays readable under it.
     */
    protected static function symbol(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><StyledLayerDescriptor xmlns="http://www.opengis.net/sld"'
            .' xmlns:ogc="http://www.opengis.net/ogc" xmlns:se="http://www.opengis.net/se" version="1.1.0">'
            .'<UserStyle><FeatureTypeStyle><Rule><PolygonSymbolizer>'
            .'<Stroke><SvgParameter name="stroke">#e3001b</SvgParameter><SvgParameter name="stroke-width">4</SvgParameter></Stroke>'
            .'<Fill><SvgParameter name="fill">#e3001b</SvgParameter><SvgParameter name="fill-opacity">0</SvgParameter></Fill>'
            .'</PolygonSymbolizer></Rule></FeatureTypeStyle></UserStyle></StyledLayerDescriptor>';
    }
}
