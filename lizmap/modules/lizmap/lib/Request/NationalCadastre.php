<?php

/**
 * A parcel of the Portuguese land cadastre by its identifier (NIC), from the
 * open OGC API of the Direção-Geral do Território.
 *
 * The open data have no fiscal article: they only give the identifier, the
 * area and the limits of the parcels.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\Request;

class NationalCadastre
{
    protected const URL = 'https://ogcapi.dgterritorio.gov.pt/collections/cadastro/items';

    /**
     * The identifier typed: three letters and nine digits.
     *
     * @param string $query the text typed, e.g. "AAA 001 654 171"
     *
     * @return null|string the identifier, null when the text is not one
     */
    public static function identifier($query): ?string
    {
        if (!preg_match('/^\s*(?:NIC\b[\s:.]*)?([A-Z]{3})[\s.-]*(\d{3})[\s.-]*(\d{3})[\s.-]*(\d{3})\s*$/i', (string) $query, $matches)) {
            return null;
        }

        return strtoupper($matches[1]).$matches[2].$matches[3].$matches[4];
    }

    /**
     * @param string $identifier from identifier()
     *
     * @return string the address of the parcel
     */
    public static function url($identifier): string
    {
        return self::URL.'?'.http_build_query(array('f' => 'json', 'limit' => 1, 'nationalcadastralreference' => $identifier));
    }

    /**
     * Read the answer of the service.
     *
     * @param string $content    the GeoJSON received
     * @param string $identifier the identifier asked
     *
     * @return null|list<array{label: string, geometry: string}> the parcel, none when it is unknown,
     *                                                           null when the answer is not valid
     */
    public static function read($content, $identifier): ?array
    {
        $data = json_decode((string) $content, true);
        if (!is_array($data) || !is_array($data['features'] ?? null)) {
            return null;
        }
        $features = array();
        foreach ($data['features'] as $feature) {
            $wkt = self::wkt($feature['geometry'] ?? null);
            // A parameter ignored by the service would give another parcel
            if ($wkt === null || ($feature['properties']['nationalcadastralreference'] ?? '') !== $identifier) {
                continue;
            }
            $features[] = array(
                'label' => 'NIC '.implode(' ', str_split($identifier, 3)),
                'geometry' => $wkt,
            );
        }

        return $features;
    }

    /**
     * @param mixed $geometry a GeoJSON geometry
     *
     * @return null|string the WKT of a polygon, null for another geometry
     */
    protected static function wkt($geometry): ?string
    {
        $type = $geometry['type'] ?? '';
        if (!in_array($type, array('Polygon', 'MultiPolygon'), true) || empty($geometry['coordinates'])) {
            return null;
        }
        $polygons = $type === 'Polygon' ? array($geometry['coordinates']) : $geometry['coordinates'];

        return 'MULTIPOLYGON('.implode(',', array_map(static function ($rings) {
            return '('.implode(',', array_map(static function ($ring) {
                return '('.implode(',', array_map(static function ($position) {
                    return sprintf('%.7F %.7F', $position[0], $position[1]);
                }, $ring)).')';
            }, $rings)).')';
        }, $polygons)).')';
    }
}
