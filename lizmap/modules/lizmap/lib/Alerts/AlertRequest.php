<?php

/**
 * The identifiers of the features of a layer, and the ones of an area, for the
 * alerts by email. The layer is read as an anonymous user reads it in WFS.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\Alerts;

use Lizmap\Request\OverlayRequest;

class AlertRequest extends OverlayRequest
{
    /** Maximum number of features of a layer watched */
    public const MAX_KEYS = 200000;

    /**
     * The identifiers of the features of the layer (TYPENAME parameter), as in FEATUREID.
     *
     * @return array{status: string, keys?: string[]} status: ok, forbidden, unsupported, toolarge or keys (identifiers not usable)
     */
    public function keys(): array
    {
        if ($this->checkingTypename() !== 200) {
            return array('status' => 'forbidden');
        }
        $lizmapLayer = $this->project->findLayerByTypeName($this->requestedTypename());
        $qgisLayer = $lizmapLayer ? $this->project->getLayer($lizmapLayer->id) : null;
        if (!$qgisLayer instanceof \qgisVectorLayer || $qgisLayer->getProvider() !== 'postgres') {
            return array('status' => 'unsupported');
        }
        $this->qgisLayer = $qgisLayer;
        $this->datasource = $qgisLayer->getDatasourceParameters();
        if (empty($this->datasource->geocol) || empty($this->datasource->key) || $this->datasource->table[0] === '(') {
            return array('status' => 'unsupported');
        }
        $cnx = $qgisLayer->getDatasourceConnection();
        $where = $this->getWhereClause($cnx, $this->parameters());
        if ($where === false) {
            return array('status' => 'unsupported');
        }
        $names = array_map('trim', explode(',', $this->datasource->key));
        $sql = 'SELECT '.implode(', ', array_map(array($cnx, 'encloseName'), $names))
            .' FROM '.$this->datasource->table.$where.' LIMIT '.(self::MAX_KEYS + 1);

        $keys = self::withTimeout($cnx, static function () use ($cnx, $sql, $names) {
            $keys = array();
            foreach ($cnx->query($sql) as $record) {
                $keys[] = implode('@@', array_map(static fn ($name) => (string) $record->{$name}, $names));
            }

            return $keys;
        });
        if (count($keys) > self::MAX_KEYS) {
            return array('status' => 'toolarge');
        }
        foreach ($keys as $key) {
            // FEATUREID splits the identifiers at these characters
            if ($key === '' || preg_match('/[.,]/', $key)) {
                return array('status' => 'keys');
            }
        }

        return array('status' => 'ok', 'keys' => $keys);
    }

    /**
     * The places near the features of the request: a fast first choice, a bit
     * larger than intersect(), with one query for many places.
     *
     * @param object[] $places id, lon, lat and radius (meters)
     *
     * @return int[] the identifiers of the places
     */
    public function near(array $places): array
    {
        if ($this->openLayer() !== 'ok') {
            throw new \RuntimeException('The layer cannot be read');
        }
        $cnx = $this->qgisLayer->getDatasourceConnection();
        $where = $this->getWhereClause($cnx, $this->parameters());
        if ($where === false) {
            throw new \RuntimeException('The filter of the layer cannot be read');
        }
        $near = array();
        foreach (array_chunk(array_values($places), 1000) as $chunk) {
            $values = implode(', ', array_map(static fn ($place) => sprintf(
                '(%d, %.7F, %.7F, %.2F)',
                $place->id,
                $place->lon,
                $place->lat,
                $place->radius * 1.01 + 1,
            ), $chunk));
            $sql = 'WITH lizmap_features AS MATERIALIZED (SELECT ST_Transform('.$cnx->encloseName($this->datasource->geocol).', 4326)::geography AS geog'
                .' FROM '.$this->datasource->table.$where.')'
                .' SELECT p.id FROM (VALUES '.$values.') AS p (id, lon, lat, radius) WHERE EXISTS (SELECT 1 FROM lizmap_features AS f'
                .' WHERE ST_DWithin(f.geog, ST_SetSRID(ST_MakePoint(p.lon, p.lat), 4326)::geography, p.radius))';
            $near = array_merge($near, self::withTimeout($cnx, static function () use ($cnx, $sql) {
                return array_map(static fn ($record) => (int) $record->id, $cnx->query($sql)->fetchAll());
            }));
        }

        return $near;
    }
}
