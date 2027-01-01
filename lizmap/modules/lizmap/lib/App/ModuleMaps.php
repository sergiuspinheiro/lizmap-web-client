<?php

/**
 * The settings of the optional modules which are not the same in every map: the
 * layers and the fields chosen in a map, over the ones common to all the maps.
 *
 * @author    3liz
 * @copyright 2027 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\App;

use Lizmap\LocationPlan\SheetChoice;

class ModuleMaps
{
    /** Prefix of the sections of lizmapModules.ini.php, followed by repository/project */
    public const SECTION = 'map:';

    /** The settings by module: a name, a list of fields separated by commas, or sheets, see SheetChoice */
    public const KEYS = array(
        'placeSearch' => array('parcels' => 'name', 'parcelsFields' => 'list', 'addresses' => 'name', 'addressesFields' => 'list'),
        'locationPlan' => array('planParcels' => 'name', 'planSheets' => 'sheets'),
    );

    /** The characters of a project which cannot be in the name of a section */
    protected const ESCAPED = array('%' => '%25', '[' => '%5B', ']' => '%5D');

    /**
     * @param string $map repository/project
     */
    public static function section($map): string
    {
        return self::SECTION.strtr($map, self::ESCAPED);
    }

    /**
     * The settings of every map.
     *
     * @param array<string, mixed> $sections the sections of the configuration file
     *
     * @return array<string, array<string, string>> the settings by repository/project
     */
    public static function read(array $sections): array
    {
        $maps = array();
        foreach ($sections as $section => $values) {
            if (is_array($values) && strncmp((string) $section, self::SECTION, strlen(self::SECTION)) === 0) {
                $maps[strtr(substr($section, strlen(self::SECTION)), array_flip(self::ESCAPED))] = $values;
            }
        }

        return $maps;
    }

    /**
     * The settings of a module in every map, for the form of the administration.
     *
     * @param string                               $module a module of KEYS
     * @param array<string, array<string, string>> $maps   from read()
     *
     * @return string JSON, by repository/project
     */
    public static function toJson($module, array $maps): string
    {
        $values = array_filter(array_map(static fn ($settings) => array_intersect_key($settings, self::KEYS[$module]), $maps));

        return (string) json_encode((object) $values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Read and check what the form of the administration sends.
     *
     * @param string $module a module of KEYS
     * @param string $json   from toJson(), changed in the form
     *
     * @return null|array<string, array<string, string>> the settings by repository/project, null when they are not valid
     */
    public static function parse($module, $json): ?array
    {
        if (trim((string) $json) === '') {
            return array();
        }
        $maps = json_decode($json, true);
        if (!is_array($maps)) {
            return null;
        }
        $result = array();
        foreach ($maps as $map => $settings) {
            if (!ModulesConfig::isProject((string) $map) || !is_array($settings)) {
                return null;
            }
            $values = array();
            foreach (self::KEYS[$module] as $key => $type) {
                if (!array_key_exists($key, $settings)) {
                    continue;
                }
                $value = $settings[$key];
                if (!is_string($value) || mb_strlen($value) > 5000 || preg_match('/["\x00-\x1f]/', $value)
                    || ($type === 'sheets' && SheetChoice::parse($value) === null)) {
                    return null;
                }
                $values[$key] = $type === 'list' ? implode(',', ModulesConfig::splitList($value)) : trim($value);
            }
            foreach ($values as $key => $value) {
                // A layer without its fields would never give a result
                if (isset(self::KEYS[$module][$key.'Fields']) && ($value !== '') !== (($values[$key.'Fields'] ?? '') !== '')) {
                    return null;
                }
            }
            if ($values) {
                $result[$map] = $values;
            }
        }

        return $result;
    }
}
