<?php

/**
 * The layers and the fields of a map an administrator can choose for a module,
 * with what helps to choose them: why a layer cannot be used, the fields which
 * look like the ones searched, and the ones which look like personal data.
 *
 * @author    3liz
 * @copyright 2027 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\App;

use Lizmap\Project\Project;
use Lizmap\Request\PlaceSearchRequest;

class LayerChoice
{
    /** Parcels of the location plans: a polygon is needed, to take the whole parcel */
    public const PLAN_PARCELS = 'planParcels';

    /** The names of the layers searched, without accents */
    protected const LAYERS = array(
        PlaceSearchRequest::PARCELS => '/predi|cadastr|parcel|artigo|matri/',
        PlaceSearchRequest::ADDRESSES => '/morada|endere|porta|policia|arruament|eixo|address/',
    );

    /** The names of the fields searched, in the order of the results */
    protected const FIELDS = array(
        PlaceSearchRequest::PARCELS => array('/artigo|matri|(^|_)art(_|$)/', '/secc|(^|_)sec(_|$)/', '/freg/'),
        PlaceSearchRequest::ADDRESSES => array('/rua|arruam|toponim|morada|endere|(^|_)via(_|$)|street/', '/num|porta|polic|(^|_)nr?(_|$)/', '/local|lugar|freg/'),
    );

    /** The names of the fields which can hold personal data */
    protected const PERSONAL = '/propriet|titular|(^|_)nif|contribuinte|requerente|telef|telem|e_?mail|(^|_)bi(_|$)|cidadao|owner/';

    /**
     * @param string $text a name or an alias
     *
     * @return string in lower case, with a-z, 0-9 and _ only
     */
    protected static function plain($text): string
    {
        $text = (string) preg_replace('/\p{Mn}/u', '', (string) \Normalizer::normalize(mb_strtolower($text), \Normalizer::FORM_D));

        return trim((string) preg_replace('/[^a-z0-9]+/', '_', $text), '_');
    }

    /**
     * Does a field look like personal data.
     *
     * @param string $name
     * @param string $alias
     */
    public static function isPersonal($name, $alias = ''): bool
    {
        return preg_match(self::PERSONAL, self::plain($name)) === 1 || preg_match(self::PERSONAL, self::plain($alias)) === 1;
    }

    /**
     * Does a layer look like the one searched.
     *
     * @param string $kind PlaceSearchRequest::PARCELS, PlaceSearchRequest::ADDRESSES or PLAN_PARCELS
     * @param string $name
     */
    public static function isSuggested($kind, $name): bool
    {
        return preg_match(self::LAYERS[$kind === self::PLAN_PARCELS ? PlaceSearchRequest::PARCELS : $kind], self::plain($name)) === 1;
    }

    /**
     * The fields which look like the ones searched.
     *
     * @param string                                   $kind   PlaceSearchRequest::PARCELS or PlaceSearchRequest::ADDRESSES
     * @param list<array{name: string, alias: string}> $fields
     *
     * @return list<string> their names, in the order of the results, without personal data
     */
    public static function suggestedFields($kind, array $fields): array
    {
        $names = array();
        foreach (self::FIELDS[$kind] as $pattern) {
            foreach ($fields as $field) {
                if (!in_array($field['name'], $names, true) && !self::isPersonal($field['name'], $field['alias'])
                    && (preg_match($pattern, self::plain($field['name'])) || preg_match($pattern, self::plain($field['alias'])))) {
                    $names[] = $field['name'];
                }
            }
        }

        return $names;
    }

    /**
     * The layers of a map: the ones which can be used first.
     *
     * @param string $kind PlaceSearchRequest::PARCELS, PlaceSearchRequest::ADDRESSES or PLAN_PARCELS
     *
     * @return list<array{name: string, title: string, reason: string, suggested: bool}>
     *                                                                                   the reason why it cannot be used (postgres, table, wfs, fields or polygon), empty when it can
     */
    public static function layers(Project $project, $kind): array
    {
        $layers = array();
        foreach ($project->getUpdatedConfig()->layers as $name => $config) {
            $geometry = $config->geometryType ?? '';
            if (($config->type ?? '') !== 'layer' || !in_array($geometry, array('point', 'line', 'polygon'), true)) {
                continue;
            }
            $facts = ModuleCheck::facts($project, $name, $config);
            $reason = $kind === self::PLAN_PARCELS && $geometry !== 'polygon' ? 'polygon' : '';
            foreach ($kind === self::PLAN_PARCELS ? array('postgres', 'table', 'wfs') : array('postgres', 'table', 'wfs', 'fields') as $fact) {
                if ($reason === '' && !$facts[$fact]) {
                    $reason = $fact;
                }
            }
            $layers[] = array(
                'name' => (string) $name,
                'title' => strip_tags((string) ($config->title ?? '')) ?: (string) $name,
                'reason' => $reason,
                'suggested' => $reason === '' && self::isSuggested($kind, $name.' '.($config->title ?? '')),
            );
        }
        usort($layers, static fn ($a, $b) => array($a['reason'] !== '', !$a['suggested'], $a['title']) <=> array($b['reason'] !== '', !$b['suggested'], $b['title']));

        return $layers;
    }

    /**
     * The fields of a layer which can be searched, with an example of their values.
     *
     * @param string $kind PlaceSearchRequest::PARCELS or PlaceSearchRequest::ADDRESSES
     * @param string $name the name of the layer
     *
     * @return null|list<array{name: string, alias: string, example: string, suggested: bool, personal: bool}>
     *                                                                                                         the suggested ones first, null when the layer cannot be read
     */
    public static function fields(Project $project, $kind, $name): ?array
    {
        $request = PlaceSearchRequest::ofLayer($project, $name);
        $fields = $request ? $request->examples() : null;
        if ($fields === null) {
            return null;
        }
        $suggested = self::suggestedFields($kind, $fields);
        $result = array();
        foreach ($fields as $field) {
            $isPersonal = self::isPersonal($field['name'], $field['alias']);
            $result[] = array(
                'name' => $field['name'],
                'alias' => $field['alias'],
                // It is only a choice of field: nobody has to be shown
                'example' => $isPersonal ? '' : $field['example'],
                'suggested' => in_array($field['name'], $suggested, true),
                'personal' => $isPersonal,
            );
        }
        $order = array_flip($suggested);
        usort($result, static fn ($a, $b) => ($order[$a['name']] ?? PHP_INT_MAX) <=> ($order[$b['name']] ?? PHP_INT_MAX));

        return $result;
    }
}
