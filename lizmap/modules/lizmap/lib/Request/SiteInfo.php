<?php

/**
 * The layers of a project checked by the "What applies here?" page, and the
 * result of the check in the form given to the page.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\Request;

class SiteInfo
{
    /** The features found cover the place */
    public const APPLIES = 'applies';

    /** The layer was checked, none of its features covers the place */
    public const ABSENT = 'absent';

    /** The layer could not be checked: it must not be read as "does not apply" */
    public const UNCHECKED = 'unchecked';

    /**
     * The layers to check: the polygon layers with a popup, in the order of the project.
     *
     * @param object $layersConfig the layers of the project configuration, already filtered for the user
     *
     * @return list<array{name: string, title: string, typeName: string, abstract: string, link: string}>
     */
    public static function layers($layersConfig)
    {
        $layers = array();
        foreach ($layersConfig as $name => $layer) {
            if (($layer->type ?? '') !== 'layer' || ($layer->geometryType ?? '') !== 'polygon') {
                continue;
            }
            if (!filter_var($layer->popup ?? false, FILTER_VALIDATE_BOOLEAN)) {
                continue;
            }
            $layers[] = self::layer($name, $layer);
        }

        return $layers;
    }

    /**
     * What is needed of a layer to check it and to describe it.
     *
     * @param int|string $name   the name of the layer
     * @param object     $config its configuration
     *
     * @return array{name: string, title: string, typeName: string, abstract: string, link: string}
     */
    public static function layer($name, $config): array
    {
        return array(
            'name' => (string) $name,
            'title' => self::text($config->title ?? '') ?: (string) $name,
            'typeName' => str_replace(' ', '_', ($config->shortname ?? '') ?: (string) $name),
            'abstract' => self::text($config->abstract ?? ''),
            'link' => self::link($config->link ?? ''),
        );
    }

    /**
     * The searches of a map which can be used without it.
     *
     * @param object $options the options of the project configuration
     *
     * @return list<array{service: string, url: string}>
     */
    public static function searches($options): array
    {
        $searches = array();
        foreach ($options->searches ?? array() as $search) {
            $service = $search->service ?? '';
            if (!empty($search->url) && in_array($service, array('nominatim', 'lizmapFts', 'lizmapQuickFinder', 'lizmapPlaceSearch'), true)) {
                $searches[] = array('service' => $service, 'url' => $search->url);
            }
        }

        return $searches;
    }

    /**
     * @param mixed $longitude
     * @param mixed $latitude
     *
     * @return null|array{type: string, coordinates: list<float>} the place as a GeoJSON point, null when it is not valid
     */
    public static function point($longitude, $latitude)
    {
        if (!is_numeric($longitude) || !is_numeric($latitude)
            || abs((float) $longitude) > 180 || abs((float) $latitude) > 90) {
            return null;
        }

        return array('type' => 'Point', 'coordinates' => array((float) $longitude, (float) $latitude));
    }

    /**
     * The result of a layer, for the page: the attributes with a value only,
     * without the technical identifiers.
     *
     * @param array $layer  the layer, from layers()
     * @param array $result the result of OverlayRequest::intersect()
     * @param array $keys   the primary key fields: they are not shown, unless the project gives them an alias
     *
     * @return array{title: string, status: string, abstract: string, link: string, features: list<list<array{label: string, value: string}>>, truncated: bool}
     */
    public static function result(array $layer, array $result, array $keys = array())
    {
        $features = array();
        foreach ($result['features'] ?? array() as $feature) {
            $attributes = array();
            foreach ($result['fields'] ?? array() as $field) {
                if ($field['alias'] === $field['name'] && in_array($field['name'], $keys, true)) {
                    continue;
                }
                $value = $feature['properties'][$field['name']] ?? null;
                if ($value === null || !is_scalar($value) || trim((string) $value) === '') {
                    continue;
                }
                $attributes[] = array('label' => $field['alias'], 'value' => trim((string) $value));
            }
            $features[] = $attributes;
        }
        $status = self::UNCHECKED;
        if (($result['status'] ?? '') === 'ok') {
            $status = $features ? self::APPLIES : self::ABSENT;
        }

        return array(
            'title' => $layer['title'],
            'status' => $status,
            'abstract' => $layer['abstract'],
            'link' => $layer['link'],
            'features' => $features,
            'truncated' => (bool) ($result['truncated'] ?? false),
        );
    }

    /**
     * @param mixed $html
     *
     * @return string the text without its HTML tags
     */
    protected static function text($html)
    {
        return trim(html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * @param mixed $link
     *
     * @return string the link when it is a web address, else an empty string
     */
    protected static function link($link)
    {
        $link = trim((string) $link);

        return preg_match('#^https?://#i', $link) && filter_var($link, FILTER_VALIDATE_URL) ? $link : '';
    }
}
