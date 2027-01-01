<?php

/**
 * What an optional module still needs to work: its settings, and the layers of a map.
 *
 * It explains to the administrator why a layer is used or not by a module. Nothing
 * is read in the database: only the configuration of the modules and of the project.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\App;

use Lizmap\Ai\Assistant;
use Lizmap\Alerts\AlertStore;
use Lizmap\Documents\DocumentStore;
use Lizmap\LocationPlan\PlanSheet;
use Lizmap\Project\Project;
use Lizmap\Request\SiteInfo;
use Lizmap\Routing\IsochroneService;
use Lizmap\View3d\ElevationData;

class ModuleCheck
{
    /** The modules whose result depends on the layers of the map */
    public const MODULES = array('overlay', 'neighbours', 'isochrones', 'siteInfo', 'placeSearch', 'locationPlan', 'alerts', 'chartFilter');

    /** The module works, or uses the layer */
    public const OK = 'ok';

    /** The module works, but the result can be better */
    public const ADVICE = 'advice';

    /** The module does not work, or cannot use the layer */
    public const ERROR = 'error';

    /** The layer is not for this module */
    public const IGNORED = 'ignored';

    /** The modules using the polygon layers with a popup */
    protected const POPUP_MODULES = array('siteInfo', 'locationPlan');

    /**
     * The settings of the administration a module needs and does not have.
     *
     * @param string $module one of ModulesConfig::MODULES
     *
     * @return list<string> the missing settings: projects, overlay, catalog, assistant, collections, isochrones, view3d, ai, sender, sources, privacy
     */
    public static function missingSettings($module, ModulesConfig $config): array
    {
        $missing = array();
        if ($config->isEnabled($module) && $config->projects($module) === array()) {
            $missing[] = 'projects';
        }
        if ($module === 'userFiles' && !$config->isEnabled('catalog')) {
            $missing[] = 'catalog';
        }
        if ($module === 'documents') {
            if (!$config->isEnabled('aiAssistant')) {
                $missing[] = 'assistant';
            }
            if (!(new DocumentStore(\jApp::varPath('documents/')))->collections()) {
                $missing[] = 'collections';
            }
        }
        if (in_array($module, array('neighbours', 'isochrones'), true) && !$config->isEnabled('overlay')) {
            $missing[] = 'overlay';
        }
        if ($module === 'isochrones' && !(new IsochroneService($config->isochronesConfig()))->isConfigured()) {
            $missing[] = 'isochrones';
        }
        if ($module === 'view3d' && (new ElevationData($config->view3dFolder()))->info() === null) {
            $missing[] = 'view3d';
        }
        if ($module === 'aiAssistant') {
            // Enabled or not, is the service set
            if (!(new Assistant(array('enabled' => 'on') + $config->aiConfig()))->isEnabled()) {
                $missing[] = 'ai';
            }
        }
        if ($module === 'alerts') {
            if (!AlertStore::hasSender()) {
                $missing[] = 'sender';
            }
            // The tables are created when the module is used
            if ($config->isEnabled('alerts')) {
                AlertStore::ensureInstalled();
                if (!AlertStore::sources()) {
                    $missing[] = 'sources';
                }
                if (AlertStore::setting('privacy') === '') {
                    $missing[] = 'privacy';
                }
            }
        }

        return $missing;
    }

    /**
     * Check a map for a module.
     *
     * @param string $module one of MODULES
     *
     * @return array{notes: list<array{status: string, key: string, value: string}>, layers: list<array{title: string, name: string, status: string, reasons: list<string>}>}
     *                                                                                                                                                                        the notes about the map, and its layers with the reasons why they are not used
     */
    public static function project($module, Project $project, ModulesConfig $config): array
    {
        $notes = array();
        $layers = array();
        if (!$config->isInProject($module, $project->getRepositoryKey(), $project->getKey())) {
            $notes[] = self::note(self::ERROR, 'hidden');
        }

        if ($module === 'chartFilter') {
            $charts = count($project->getDatavizLayersConfig()['layers']);
            $notes[] = $charts ? self::note(self::OK, 'charts', $charts) : self::note(self::ERROR, 'nocharts');

            return array('notes' => $notes, 'layers' => $layers);
        }

        if ($module === 'placeSearch') {
            $settings = $config->placeSearchConfig();
            foreach (array('parcels', 'addresses') as $kind) {
                $notes[] = self::searchedLayer($project, $kind, $settings[$kind], $settings[$kind.'Fields']);
            }

            return array('notes' => $notes, 'layers' => $layers);
        }

        $options = $project->getUpdatedConfig();
        $parcels = $module === 'locationPlan' ? $config->locationPlanConfig()['parcels'] : '';
        foreach ($options->layers as $name => $layer) {
            if (($layer->type ?? '') !== 'layer' || (string) $name === $parcels) {
                continue;
            }
            $geometry = $layer->geometryType ?? '';
            if (!in_array($geometry, in_array($module, self::POPUP_MODULES, true) ? array('polygon') : array('point', 'line', 'polygon'), true)) {
                continue;
            }
            $reasons = self::reasons($module, self::facts($project, $name, $layer));
            $layers[] = array(
                'title' => SiteInfo::layer($name, $layer)['title'],
                'name' => (string) $name,
                'status' => self::status($reasons),
                'reasons' => $reasons,
            );
        }
        if (!in_array(self::OK, array_column($layers, 'status'), true) && !in_array(self::ADVICE, array_column($layers, 'status'), true)) {
            $notes[] = self::note(self::ERROR, 'nolayer');
        }

        if ($module === 'siteInfo' && !SiteInfo::searches($options->options)) {
            $notes[] = self::note(self::ADVICE, 'nosearch');
        }
        if ($module === 'locationPlan') {
            $sheets = array_map(static fn ($sheet) => $sheet->title(), PlanSheet::fromTemplates($options->printTemplates ?? array()));
            $notes[] = $sheets ? self::note(self::OK, 'sheets', implode(', ', $sheets)) : self::note(self::ERROR, 'nosheets');
            if ($parcels === '') {
                $notes[] = self::note(self::ADVICE, 'noparcels');
            } elseif (!$project->findLayerByName($parcels)) {
                $notes[] = self::note(self::ERROR, 'unknownparcels', $parcels);
            }
        }

        return array('notes' => $notes, 'layers' => $layers);
    }

    /**
     * Why a layer is not used by a module, or what would give a better result.
     *
     * @param string                                                                                              $module one of MODULES
     * @param array{popup: bool, wfs: bool, postgres: bool, table: bool, key: bool, fields: bool, abstract: bool} $facts  what is known of the layer
     *
     * @return list<string> popup, wfs, postgres, table, key, fields or abstract
     */
    public static function reasons($module, array $facts): array
    {
        $isPopup = in_array($module, self::POPUP_MODULES, true);
        if ($isPopup && !$facts['popup']) {
            return array('popup');
        }
        $reasons = array();
        if (!$facts['postgres']) {
            $reasons[] = 'postgres';
        } elseif (!$facts['table']) {
            $reasons[] = 'table';
        } elseif ($module === 'alerts' && !$facts['key']) {
            $reasons[] = 'key';
        }
        if (!$facts['wfs']) {
            $reasons[] = 'wfs';
        }
        if ($reasons) {
            return $reasons;
        }
        if (!$facts['fields']) {
            $reasons[] = 'fields';
        }
        if ($isPopup && !$facts['abstract']) {
            $reasons[] = 'abstract';
        }

        return $reasons;
    }

    /**
     * @param list<string> $reasons from reasons()
     *
     * @return string OK, ADVICE, ERROR or IGNORED
     */
    public static function status(array $reasons): string
    {
        if (!$reasons) {
            return self::OK;
        }
        if ($reasons === array('popup')) {
            return self::IGNORED;
        }

        return array_diff($reasons, array('fields', 'abstract')) ? self::ERROR : self::ADVICE;
    }

    /**
     * What is needed of a layer to know which modules can use it.
     *
     * @param int|string $name   the name of the layer
     * @param object     $config its configuration
     *
     * @return array{popup: bool, wfs: bool, postgres: bool, table: bool, key: bool, fields: bool, abstract: bool}
     */
    protected static function facts(Project $project, $name, $config): array
    {
        $layer = $project->getLayer($config->id ?? '');
        $isPostgres = $layer instanceof \qgisVectorLayer && $layer->getProvider() === 'postgres';
        $datasource = array();
        if ($isPostgres) {
            try {
                $datasource = (array) $layer->getDatasourceParameters();
            } catch (\Exception $e) {
                // Its connection cannot be read: it is logged by the layer
                $datasource = array();
            }
        }

        return array(
            'popup' => filter_var($config->popup ?? false, FILTER_VALIDATE_BOOLEAN),
            'wfs' => in_array($config->id ?? '', $project->getWfsLayerIds(), true),
            'postgres' => $isPostgres,
            // Not a query written in QGIS
            'table' => !empty($datasource['geocol']) && !str_starts_with((string) $datasource['table'], '('),
            'key' => !empty($datasource['key']),
            'fields' => $layer instanceof \qgisVectorLayer && count($layer->getWfsFields()) > 0,
            'abstract' => SiteInfo::layer($name, $config)['abstract'] !== '',
        );
    }

    /**
     * Check a layer of the single search box.
     *
     * @param string   $kind   parcels or addresses
     * @param string   $name   the name of the layer, from the settings
     * @param string[] $fields the names of the fields, from the settings
     *
     * @return array{status: string, key: string, value: string}
     */
    protected static function searchedLayer(Project $project, $kind, $name, array $fields): array
    {
        if ($name === '') {
            return self::note(self::ADVICE, $kind.'.unset');
        }
        $config = $project->findLayerByName($name);
        if (!$config) {
            return self::note(self::ADVICE, $kind.'.absent', $name);
        }
        $facts = self::facts($project, $name, $config);
        if (!$facts['wfs'] || !$facts['postgres'] || !$facts['table']) {
            return self::note(self::ERROR, $kind.'.unsupported', $name);
        }
        $layer = $project->getLayer($config->id);
        $missing = array_diff($fields, $layer instanceof \qgisVectorLayer ? $layer->getWfsFields() : array());

        return $missing
            ? self::note(self::ERROR, $kind.'.fields', implode(', ', $missing))
            : self::note(self::OK, $kind.'.ok', $name);
    }

    /**
     * @param string     $status
     * @param string     $key
     * @param int|string $value  what the text of the note shows
     *
     * @return array{status: string, key: string, value: string}
     */
    protected static function note($status, $key, $value = ''): array
    {
        return array('status' => $status, 'key' => $key, 'value' => (string) $value);
    }
}
