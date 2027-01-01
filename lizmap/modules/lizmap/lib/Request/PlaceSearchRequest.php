<?php

/**
 * Search the features of a PostgreSQL layer by some of their attributes: a
 * parcel by its fiscal article, an address by its street and number.
 *
 * As for the overlay analysis, the features come from the database, with the
 * access rights and the filters of the user.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\Request;

use Lizmap\Project\Project;

class PlaceSearchRequest extends OverlayRequest
{
    /** Search of parcels: only with a number */
    public const PARCELS = 'parcels';

    /** Search of addresses: only with a word */
    public const ADDRESSES = 'addresses';

    /** Maximum number of features given */
    public const MAX_RESULTS = 10;

    /** Maximum number of words of a search */
    protected const MAX_WORDS = 10;

    /** Accents removed from the text searched and from the attributes */
    protected const ACCENTED = 'áàâãäéèêëíìîïóòôõöúùûüçñÁÀÂÃÄÉÈÊËÍÌÎÏÓÒÔÕÖÚÙÛÜÇÑ';
    protected const UNACCENTED = 'aaaaaeeeeiiiiooooouuuucnaaaaaeeeeiiiiooooouuuucn';

    /** Words naming what is searched, which are not in the attributes */
    protected const IGNORED_WORDS = array(
        self::PARCELS => array('artigo', 'artigos', 'art', 'matricial', 'matriz', 'predio', 'predial', 'parcela', 'seccao', 'sec', 'freguesia', 'numero', 'nr', 'de', 'da', 'do', 'das', 'dos'),
        self::ADDRESSES => array('numero', 'nr', 'n', 'de', 'da', 'do', 'das', 'dos', 'e', 'a', 'o'),
    );

    /** The words of an address and their abbreviations */
    protected const ABBREVIATIONS = array(
        array('rua', 'r'),
        array('avenida', 'av'),
        array('travessa', 'tv', 'trav'),
        array('largo', 'lg'),
        array('praca', 'pc', 'pca'),
        array('estrada', 'estr'),
        array('urbanizacao', 'urb'),
        array('santo', 'sto'),
        array('santa', 'sta'),
        array('sao', 's'),
        array('doutor', 'dr'),
    );

    /**
     * The words of a search.
     *
     * @param string $query the text typed, e.g. "Artigo 123, secção B"
     * @param string $kind  PARCELS or ADDRESSES
     *
     * @return list<list<string>> for each word, the word and its other forms, with a-z and 0-9 only.
     *                            Empty when the text cannot be a search of this kind
     */
    public static function words($query, $kind): array
    {
        $text = strtr((string) $query, array_combine(mb_str_split(self::ACCENTED), str_split(self::UNACCENTED)));
        $text = strtolower($text);
        // "n.º 12" and "nº12"
        $text = (string) preg_replace('/\bn\s*\.?\s*[º°]\.?/u', ' ', $text);
        // The letters and the numbers are separate words: "B12" is the section B and the parcel 12
        preg_match_all('/[a-z]+|\d+/', $text, $matches);

        $words = array();
        foreach ($matches[0] as $word) {
            if (in_array($word, self::IGNORED_WORDS[$kind], true)) {
                continue;
            }
            $forms = array($word);
            if ($kind === self::ADDRESSES) {
                foreach (self::ABBREVIATIONS as $abbreviations) {
                    if (in_array($word, $abbreviations, true)) {
                        $forms = $abbreviations;
                    }
                }
            }
            $words[] = $forms;
        }
        $searched = array_filter($words, static function ($forms) use ($kind) {
            return $kind === self::PARCELS ? ctype_digit($forms[0]) : !ctype_digit($forms[0]) && strlen($forms[0]) >= 3;
        });

        return $searched ? array_slice($words, 0, self::MAX_WORDS) : array();
    }

    /**
     * The regular expression of a word for PostgreSQL.
     *
     * A number is searched whole, without its leading zeros: 12 is not 123. A
     * word is searched from its start, as it is being typed.
     *
     * @param list<string> $forms the forms of the word, from words()
     */
    public static function pattern(array $forms): string
    {
        if (ctype_digit($forms[0])) {
            return '(^|[^0-9])0*'.(ltrim($forms[0], '0') ?: '0').'([^0-9]|$)';
        }

        return '(^|[^a-z])('.implode('|', array_map(static function ($form) {
            return strlen($form) >= 3 ? $form : $form.'([^a-z]|$)';
        }, $forms)).')';
    }

    /**
     * The label of a feature.
     *
     * @param list<array{name: string, alias: string}> $fields the fields searched
     * @param object                                   $record the feature
     * @param string                                   $kind   PARCELS or ADDRESSES
     */
    public static function label(array $fields, $record, $kind): string
    {
        $values = array();
        foreach ($fields as $field) {
            $value = trim((string) ($record->{$field['name']} ?? ''));
            if ($value !== '') {
                // The numbers of a parcel mean nothing without the name of their field
                $values[] = $kind === self::PARCELS ? $field['alias'].' '.$value : $value;
            }
        }

        return implode($kind === self::PARCELS ? ' · ' : ', ', $values);
    }

    /**
     * The request of a layer.
     *
     * @param Project $project
     * @param string  $name    the name of the layer
     *
     * @return null|self null when the project has not this layer
     */
    public static function ofLayer($project, $name): ?self
    {
        $layer = $name !== '' ? $project->findLayerByName($name) : null;
        if (!$layer) {
            return null;
        }

        return new self($project, array(
            'SERVICE' => 'WFS',
            'VERSION' => '1.0.0',
            'REQUEST' => 'GetFeature',
            'TYPENAME' => str_replace(' ', '_', empty($layer->shortname) ? $layer->name : $layer->shortname),
            'OUTPUTFORMAT' => 'GeoJSON',
        ), \lizmap::getServices());
    }

    /**
     * The fields which can be searched, with an example of their values.
     *
     * @return null|list<array{name: string, alias: string, example: string}> null when the layer cannot be searched
     */
    public function examples(): ?array
    {
        if ($this->openLayer() !== 'ok') {
            return null;
        }
        $fields = $this->publishedFields();
        $cnx = $this->qgisLayer->getDatasourceConnection();
        $where = $fields ? $this->getWhereClause($cnx, $this->parameters()) : false;
        if ($where === false) {
            return null;
        }
        $columns = array_map(static fn ($field) => $cnx->encloseName($field['name']), $fields);
        // The first features: a field is often empty in some of them
        $sql = 'SELECT '.implode(', ', $columns).' FROM '.$this->datasource->table.$where.' LIMIT 20';
        $records = self::withTimeout($cnx, static fn () => $cnx->query($sql)->fetchAll());
        $examples = array();
        foreach ($fields as $field) {
            $example = '';
            foreach ($records as $record) {
                $value = trim((string) ($record->{$field['name']} ?? ''));
                if ($value !== '') {
                    $example = mb_strimwidth($value, 0, 40, '…');

                    break;
                }
            }
            $examples[] = array('name' => $field['name'], 'alias' => $field['alias'], 'example' => $example);
        }

        return $examples;
    }

    /**
     * A point in the first feature of the layer, to try what is done with a parcel.
     *
     * @return null|array GeoJSON in EPSG:4326, null when the layer has no feature or cannot be read
     */
    public function firstPoint(): ?array
    {
        if ($this->openLayer() !== 'ok') {
            return null;
        }
        $cnx = $this->qgisLayer->getDatasourceConnection();
        $where = $this->getWhereClause($cnx, $this->parameters());
        if ($where === false) {
            return null;
        }
        $geometry = $cnx->encloseName($this->datasource->geocol);
        $sql = 'SELECT ST_AsGeoJSON(ST_Transform(ST_PointOnSurface('.$geometry.'), 4326), 7) AS geojson FROM '.$this->datasource->table.$where
            .' AND '.$geometry.' IS NOT NULL AND NOT ST_IsEmpty('.$geometry.') LIMIT 1';
        $record = self::withTimeout($cnx, static fn () => $cnx->query($sql)->fetch());

        return $record && $record->geojson ? json_decode($record->geojson, true) : null;
    }

    /**
     * Search the features of the layer (TYPENAME parameter).
     *
     * @param list<string> $names the names of the fields searched
     * @param string       $query the text typed
     * @param string       $kind  PARCELS or ADDRESSES
     *
     * @return array{status: string, features?: list<array{label: string, geometry: string}>, more?: bool}
     *                                                                                                     status: ok, forbidden or unsupported.
     *                                                                                                     The geometries are in WKT, EPSG:4326
     */
    public function search(array $names, $query, $kind)
    {
        $words = self::words($query, $kind);
        if (!$words) {
            return array('status' => 'ok', 'features' => array(), 'more' => false);
        }
        $status = $this->openLayer();
        if ($status !== 'ok') {
            return array('status' => $status);
        }
        // Only the fields the user can read, in the order of the settings
        $published = array_column($this->publishedFields(), null, 'name');
        $fields = array();
        foreach ($names as $name) {
            if (isset($published[$name])) {
                $fields[] = $published[$name];
            }
        }
        $cnx = $this->qgisLayer->getDatasourceConnection();
        $where = $fields ? $this->getWhereClause($cnx, $this->parameters()) : false;
        if ($where === false) {
            return array('status' => 'unsupported');
        }

        $sql = self::searchSql($cnx, $this->datasource->table, $this->datasource->geocol, array_column($fields, 'name'), $where, $words);
        $records = self::withTimeout($cnx, static function () use ($cnx, $sql) {
            $records = array();
            foreach ($cnx->query($sql) as $record) {
                $records[] = $record;
            }

            return $records;
        });
        $features = array();
        foreach (array_slice($records, 0, self::MAX_RESULTS) as $record) {
            $features[] = array(
                'label' => self::label($fields, $record, $kind),
                'geometry' => $record->lizmap_wkt,
            );
        }

        return array('status' => 'ok', 'features' => $features, 'more' => count($records) > self::MAX_RESULTS);
    }

    /**
     * @param \jDbConnection     $cnx    the connection of the layer
     * @param string             $table  the table, already quoted
     * @param string             $geocol the name of the geometry column
     * @param list<string>       $names  the names of the fields
     * @param string             $where  the WHERE clause with the filters of the user
     * @param list<list<string>> $words  the words, from words()
     */
    protected static function searchSql($cnx, $table, $geocol, array $names, $where, array $words): string
    {
        $columns = array_map(static function ($name) use ($cnx) {
            return $cnx->encloseName($name);
        }, $names);
        $text = 'lower(translate(concat_ws(\' \', '.implode(', ', $columns).'), '
            .$cnx->quote(self::ACCENTED).', '.$cnx->quote(self::UNACCENTED).'))';
        $geometry = $cnx->encloseName($geocol);

        $conditions = '';
        foreach ($words as $forms) {
            $conditions .= ' AND '.$text.' ~ '.$cnx->quote(self::pattern($forms));
        }

        return 'SELECT '.implode(', ', $columns).', ST_AsText(ST_Force2D(ST_Transform('.$geometry.', 4326)), 7) AS lizmap_wkt'
            .' FROM '.$table.$where.$conditions
            .' AND '.$geometry.' IS NOT NULL AND NOT ST_IsEmpty('.$geometry.')'
            // The shortest first: "Rua Direita, 1" before the other streets having these words
            .' ORDER BY length('.$text.'), '.$text
            .' LIMIT '.(self::MAX_RESULTS + 1);
    }
}
