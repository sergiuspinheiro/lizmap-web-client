<?php

/**
 * What the administrator has to do for each optional module, where, and what is already done.
 *
 * @author    3liz
 * @copyright 2027 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\App;

class ModuleSteps
{
    /** The modules by use */
    public const GROUPS = array(
        'public' => array('siteInfo', 'locationPlan', 'alerts', 'participation', 'stories'),
        'map' => array('catalog', 'userFiles', 'placeSearch', 'layerCompare', 'chartFilter', 'view3d', 'viewSharing', 'guidedTour'),
        'analysis' => array('overlay', 'neighbours', 'isochrones', 'aiAssistant', 'documents'),
    );

    /** The module is enabled and has projects: the same step in every module, its text is not in the texts of the module */
    public const ENABLE = array('admin', 'access', 'enabled');

    /** It is done */
    public const DONE = 'done';

    /** The module does not work without it */
    public const TODO = 'todo';

    /** The module works without it */
    public const OPTIONAL = 'optional';

    /** It is needed, but it cannot be known here whether it is done */
    public const CONFIRM = 'confirm';

    /**
     * The steps of each module, in the order of their texts (steps of modules_guide.UTF-8.properties):
     * - where it is done: qgis, plugin, server or admin;
     * - what opens it: a page (see modulesCtrl::stepLink()), setting:<control> or module:<module>;
     * - its state: OPTIONAL, CONFIRM, missing:<setting> or optional:<setting>, from ModuleCheck.
     */
    public const STEPS = array(
        'catalog' => array(
            self::ENABLE,
            array('admin', 'services', self::OPTIONAL),
            array('admin', 'module:userFiles', self::OPTIONAL),
        ),
        'userFiles' => array(
            array('admin', 'module:catalog', 'missing:catalog'),
            array('admin', 'setting:quotaSize', self::OPTIONAL),
            self::ENABLE,
        ),
        'layerCompare' => array(
            array('qgis', '', self::CONFIRM),
            self::ENABLE,
        ),
        'overlay' => array(
            array('qgis', 'check', self::CONFIRM),
            array('qgis', '', self::OPTIONAL),
            self::ENABLE,
        ),
        'neighbours' => array(
            array('qgis', 'check', self::CONFIRM),
            array('admin', 'module:overlay', 'missing:overlay'),
            array('admin', 'access', self::CONFIRM),
            self::ENABLE,
        ),
        'isochrones' => array(
            array('admin', 'setting:isochronesProvider', 'missing:isochrones'),
            array('admin', 'module:overlay', 'missing:overlay'),
            array('qgis', 'check', self::OPTIONAL),
            self::ENABLE,
        ),
        'siteInfo' => array(
            array('qgis', 'check', self::CONFIRM),
            array('plugin', 'check', self::CONFIRM),
            array('plugin', 'check', self::OPTIONAL),
            array('plugin', 'check', self::OPTIONAL),
            self::ENABLE,
        ),
        'placeSearch' => array(
            array('qgis', '', self::OPTIONAL),
            array('admin', 'setting:placeSearchParcels', 'optional:searched'),
            array('plugin', '', self::OPTIONAL),
            self::ENABLE,
        ),
        'locationPlan' => array(
            array('qgis', 'check', 'missing:sheets'),
            array('qgis', 'check', self::CONFIRM),
            array('admin', 'setting:locationPlanParcels', 'optional:parcels'),
            self::ENABLE,
        ),
        'alerts' => array(
            self::ENABLE,
            array('admin', 'sender', 'missing:sender'),
            array('admin', 'rights', self::OPTIONAL),
            array('admin', 'alerts', 'missing:sources'),
            array('admin', 'alerts', 'missing:privacy'),
            array('server', 'alerts', self::CONFIRM),
        ),
        'participation' => array(
            self::ENABLE,
            array('admin', 'rights', self::OPTIONAL),
            array('admin', 'repositories', self::CONFIRM),
            array('admin', 'participation', self::CONFIRM),
            array('admin', 'participation', self::CONFIRM),
        ),
        'stories' => array(
            self::ENABLE,
            array('admin', 'rights', self::OPTIONAL),
            array('admin', 'stories', self::CONFIRM),
        ),
        'chartFilter' => array(
            array('plugin', 'check', self::CONFIRM),
            array('plugin', '', self::OPTIONAL),
            self::ENABLE,
        ),
        'view3d' => array(
            array('server', 'prepare', 'missing:view3d'),
            array('admin', 'setting:view3dFolder', 'missing:view3d'),
            array('admin', 'maps', self::CONFIRM),
            self::ENABLE,
        ),
        'viewSharing' => array(
            self::ENABLE,
            array('admin', 'rights', self::OPTIONAL),
        ),
        'guidedTour' => array(
            self::ENABLE,
            array('admin', 'access', self::OPTIONAL),
        ),
        'aiAssistant' => array(
            array('server', '', self::OPTIONAL),
            array('admin', 'setting:provider', 'missing:ai'),
            array('admin', 'setting:requestsPerHour', self::OPTIONAL),
            array('admin', 'module:documents', self::OPTIONAL),
            self::ENABLE,
        ),
        'documents' => array(
            array('admin', 'module:aiAssistant', 'missing:assistant'),
            array('admin', 'documents', 'missing:collections'),
            array('admin', 'documents', self::CONFIRM),
            self::ENABLE,
        ),
    );

    /** The settings which are only checked when the module is enabled */
    protected const CHECKED_WHEN_ENABLED = array('sheets', 'sources', 'privacy');

    /**
     * The state of a step.
     *
     * @param string       $rule     the third item of a step
     * @param bool         $enabled  is the module enabled
     * @param list<string> $missing  from ModuleCheck::missingSettings()
     * @param list<string> $optional from ModuleCheck::optionalSettings()
     *
     * @return string DONE, TODO, OPTIONAL or CONFIRM
     */
    public static function state($rule, $enabled, array $missing, array $optional): string
    {
        if ($rule === 'enabled') {
            return $enabled && !in_array('projects', $missing, true) ? self::DONE : self::TODO;
        }
        list($kind, $setting) = explode(':', $rule, 2) + array('', '');
        if ($setting === '') {
            return $rule;
        }
        if ($kind === 'optional') {
            return in_array($setting, $optional, true) ? self::OPTIONAL : self::DONE;
        }
        if (in_array($setting, $missing, true)) {
            return self::TODO;
        }

        return !$enabled && in_array($setting, self::CHECKED_WHEN_ENABLED, true) ? self::CONFIRM : self::DONE;
    }

    /**
     * Put the texts of a module on its steps.
     *
     * @param string $module one of ModulesConfig::MODULES
     * @param string $texts  a line by step but ENABLE: what to do and, after " | ", how
     * @param string $enable the text of ENABLE
     *
     * @return list<array{place: string, target: string, rule: string, text: string, how: string}>
     */
    public static function withTexts($module, $texts, $enable): array
    {
        $lines = explode("\n", $texts);
        $steps = array();
        foreach (self::STEPS[$module] as $step) {
            list($text, $how) = explode(' | ', $step === self::ENABLE ? $enable : (string) array_shift($lines), 2) + array('', '');
            $steps[] = array('place' => $step[0], 'target' => $step[1], 'rule' => $step[2], 'text' => $text, 'how' => $how);
        }

        return $steps;
    }
}
