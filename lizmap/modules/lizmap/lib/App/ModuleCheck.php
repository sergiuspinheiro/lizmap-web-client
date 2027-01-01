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
use Lizmap\View3d\MapArea;

class ModuleCheck
{
    /** The modules whose result depends on the layers of the map */
    public const MODULES = array('overlay', 'neighbours', 'isochrones', 'siteInfo', 'placeSearch', 'locationPlan', 'alerts', 'chartFilter', 'view3d');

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
     * @return list<string> the missing settings: projects, overlay, catalog, assistant, collections, isochrones, view3d, sheets, ai, sender, sources, privacy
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
        if ($module === 'view3d' && !array_filter($config->view3dFolders(), static fn ($folder) => (new ElevationData($folder))->info() !== null)) {
            $missing[] = 'view3d';
        }
        if ($module === 'locationPlan' && $config->isEnabled('locationPlan') && !self::hasSheets($config)) {
            $missing[] = 'sheets';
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
     * The settings a module can work without, but which make it more useful.
     *
     * @param string $module one of ModulesConfig::MODULES
     *
     * @return list<string> the settings: searched, parcels
     */
    public static function optionalSettings($module, ModulesConfig $config): array
    {
        if (!in_array($module, array('placeSearch', 'locationPlan'), true)) {
            return array();
        }
        // Chosen for all the maps or for one of them
        foreach (array_merge(array(null), array_keys($config->maps())) as $map) {
            $settings = $module === 'locationPlan' ? $config->locationPlanConfig($map) : $config->placeSearchConfig($map);
            if ($settings['parcels'] !== '' || ($settings['addresses'] ?? '') !== '') {
                return array();
            }
        }

        return array($module === 'locationPlan' ? 'parcels' : 'searched');
    }

    /**
     * Has one of the maps of the location plans its sheets.
     */
    protected static function hasSheets(ModulesConfig $config): bool
    {
        foreach ($config->projects('locationPlan') ?? array_keys(ModuleProjects::titles()) as $map) {
            list($repository, $projectKey) = explode('/', $map, 2);

            try {
                $project = \lizmap::getProject($repository.'~'.$projectKey);
                if ($project && PlanSheet::fromTemplates($project->getUpdatedConfig()->printTemplates ?? array(), $config->locationPlanConfig($map)['sheets'])) {
                    return true;
                }
            } catch (\Exception $e) {
                // A map which cannot be read has no sheet
                continue;
            }
        }

        return false;
    }

    /**
     * The external search of a map that the single search box cannot use: with
     * it, the map keeps its own search box. The same rule is in UnifiedSearch.js.
     *
     * @param iterable $searches the searches of the configuration of the map
     *
     * @return string the name of its service, empty when there is none
     */
    public static function otherGeocoder($searches): string
    {
        foreach ($searches as $search) {
            $search = (object) $search;
            if (($search->type ?? '') === 'externalSearch' && ($search->service ?? '') !== 'nominatim') {
                return (string) ($search->service ?? '');
            }
        }

        return '';
    }

    /**
     * The result of a check in a line.
     *
     * @param array{notes: list<array{status: string, key: string, value: string}>, layers: list<array{title: string, name: string, status: string, reasons: list<string>}>} $check from project()
     *
     * @return array{status: string, note: null|array{status: string, key: string, value: string}, ready: int, layers: int}
     *                                                                                                                      OK, ADVICE or ERROR, the first note with this status, the number of layers used and of layers checked
     */
    public static function summary(array $check): array
    {
        $ready = count(array_filter($check['layers'], static fn ($layer) => in_array($layer['status'], array(self::OK, self::ADVICE), true)));
        $status = self::OK;
        foreach (array(self::ERROR, self::ADVICE) as $level) {
            foreach ($check['notes'] as $note) {
                if ($note['status'] === $level) {
                    return array('status' => $level, 'note' => $note, 'ready' => $ready, 'layers' => count($check['layers']));
                }
            }
        }
        // A layer not used does not stop the module
        if (array_diff(array_column($check['layers'], 'status'), array(self::OK, self::IGNORED))) {
            $status = self::ADVICE;
        }

        return array('status' => $status, 'note' => null, 'ready' => $ready, 'layers' => count($check['layers']));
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
        $map = $project->getRepositoryKey().'/'.$project->getKey();
        if (!$config->isInProject($module, $project->getRepositoryKey(), $project->getKey())) {
            $notes[] = self::note(self::ERROR, 'hidden');
        }

        if ($module === 'chartFilter') {
            $charts = count($project->getDatavizLayersConfig()['layers']);
            $notes[] = $charts ? self::note(self::OK, 'charts', $charts) : self::note(self::ERROR, 'nocharts');

            return array('notes' => $notes, 'layers' => $layers);
        }

        if ($module === 'view3d') {
            $info = MapArea::data($config->view3dFolders(), $project)?->info();
            $notes[] = $info ? self::note(self::OK, 'covered', $info['source']) : self::note(self::ERROR, 'notcovered');

            return array('notes' => $notes, 'layers' => $layers);
        }

        if ($module === 'placeSearch') {
            $geocoder = self::otherGeocoder($project->getUpdatedConfig()->options->searches ?? array());
            if ($geocoder !== '') {
                $notes[] = self::note(self::ERROR, 'geocoder', $geocoder);
            }
            $settings = $config->placeSearchConfig($map);
            foreach (array('parcels', 'addresses') as $kind) {
                $notes[] = self::searchedLayer($project, $kind, $settings[$kind], $settings[$kind.'Fields']);
            }

            return array('notes' => $notes, 'layers' => $layers);
        }

        $options = $project->getUpdatedConfig();
        $parcels = $module === 'locationPlan' ? $config->locationPlanConfig($map)['parcels'] : '';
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
            $sheets = array_map(static fn ($sheet) => $sheet->title(), PlanSheet::fromTemplates($options->printTemplates ?? array(), $config->locationPlanConfig($map)['sheets']));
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
    public static function facts(Project $project, $name, $config): array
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
