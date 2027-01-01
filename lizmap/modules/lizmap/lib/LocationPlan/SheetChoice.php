<?php

/**
 * The print layouts of a map and the ones chosen as sheets of its location
 * plans, with what the administrator needs to know of each one.
 *
 * @author    3liz
 * @copyright 2027 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\LocationPlan;

use Lizmap\Project\Project;

class SheetChoice
{
    /** The ids of the labels filled in the sheets */
    public const LABELS = array('titulo', 'numero', 'data', 'mapa', 'entidade', 'escala', 'area', 'requerente', 'finalidade', 'nota');

    /** The types of the items of the layouts of QGIS */
    protected const MAP_ITEM = '65639';

    /**
     * Read the sheets chosen for a map.
     *
     * @param string $value the layouts and their titles, as in a query string: layout=title&layout=title
     *
     * @return null|array<string, string> the title by layout, in the order of the sheets, null when it is not valid
     */
    public static function parse($value): ?array
    {
        $sheets = array();
        foreach (array_filter(explode('&', (string) $value), 'strlen') as $item) {
            $parts = array_map('urldecode', explode('=', $item, 2));
            if (trim($parts[0]) === '' || !mb_check_encoding($item.implode('', $parts), 'UTF-8') || preg_match('/[\x00-\x1f]/', implode('', $parts))) {
                return null;
            }
            $sheets[$parts[0]] = mb_substr(trim($parts[1] ?? ''), 0, 100);
        }

        return count($sheets) > PlanSheet::MAX_SHEETS ? null : $sheets;
    }

    /**
     * The layouts of a map, in the order of the sheets and then of the project.
     *
     * @param string $choice the sheets chosen, see parse()
     *
     * @return list<array{layout: string, title: string, used: bool, automatic: bool, reason: string, scale: int, theme: null|string, labels: list<string>}>
     *                                                                                                                                                       automatic: is it a sheet without choice;
     *                                                                                                                                                       reason why it cannot be used: map or plugin, empty when it can;
     *                                                                                                                                                       theme: null when the map follows none, empty when its layers are locked;
     *                                                                                                                                                       labels: the ones of LABELS it has
     */
    public static function layouts(Project $project, $choice): array
    {
        $templates = array_map(static fn ($template) => json_decode((string) json_encode($template), true), (array) ($project->getUpdatedConfig()->printTemplates ?? array()));
        $themes = self::themes((string) $project->getQgisPath());
        $used = array_map(static fn ($sheet) => $sheet->layout(), PlanSheet::fromTemplates($templates, $choice));
        $automatic = array_map(static fn ($sheet) => $sheet->layout(), PlanSheet::fromTemplates($templates));
        $titles = self::parse($choice) ?? array();

        $layouts = array();
        foreach ($templates as $template) {
            $name = (string) $template['title'];
            $sheet = PlanSheet::fromTemplate($template, $titles[$name] ?? '');
            $layouts[$name] = array(
                'layout' => $name,
                'title' => $sheet ? $sheet->title() : $name,
                'used' => in_array($name, $used, true),
                'automatic' => in_array($name, $automatic, true),
                'reason' => $sheet ? '' : 'map',
                'scale' => $sheet ? $sheet->layoutScale() : 0,
                'theme' => $sheet ? ($themes[$name][$sheet->mapIndex()] ?? null) : null,
                'labels' => array_values(array_intersect(self::LABELS, array_column($template['labels'] ?? array(), 'id'))),
            );
        }
        // The layouts of the project not given to the user by the Lizmap plugin
        foreach (array_keys(array_diff_key($themes, $layouts)) as $name) {
            $layouts[$name] = array('layout' => (string) $name, 'title' => (string) $name, 'used' => false, 'automatic' => false, 'reason' => 'plugin', 'scale' => 0, 'theme' => null, 'labels' => array());
        }
        $order = array_flip($used);
        usort($layouts, static fn ($a, $b) => array($order[$a['layout']] ?? PHP_INT_MAX, $a['reason'] !== '') <=> array($order[$b['layout']] ?? PHP_INT_MAX, $b['reason'] !== ''));

        return $layouts;
    }

    /**
     * The theme followed by each map of the layouts of a QGIS project.
     *
     * @param string $path the .qgs file
     *
     * @return array<string, list<null|string>> by layout, then in the order of its maps: the theme, empty when the layers are locked, null when there is neither
     */
    public static function themes($path): array
    {
        $themes = array();
        $xml = new \XMLReader();
        if (!is_file($path) || !$xml->open($path)) {
            return $themes;
        }
        $layout = null;
        while (@$xml->read()) {
            if ($xml->nodeType === \XMLReader::END_ELEMENT && $xml->localName === 'Layout') {
                $layout = null;
            }
            if ($xml->nodeType !== \XMLReader::ELEMENT) {
                continue;
            }
            if ($xml->localName === 'Layout') {
                $layout = (string) $xml->getAttribute('name');
                $themes[$layout] = array();
            } elseif ($layout !== null && $xml->localName === 'LayoutItem' && $xml->getAttribute('type') === self::MAP_ITEM) {
                $theme = (string) $xml->getAttribute('followPresetName');
                $themes[$layout][] = $xml->getAttribute('followPreset') === 'true' && $theme !== '' ? $theme
                    : ($xml->getAttribute('keepLayerSet') === 'true' ? '' : null);
            }
        }
        $xml->close();

        return $themes;
    }
}
