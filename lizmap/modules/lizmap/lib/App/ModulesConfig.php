<?php

/**
 * Activation of the optional modules of the map (data catalog, layer
 * comparison, AI assistant) and settings of the AI assistant, edited in the
 * administration and saved in var/config/lizmapModules.ini.php.
 *
 * The settings of the [lizmapAi] and [catalogImport] sections of
 * localconfig.ini.php are the defaults: the administration overrides them.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\App;

use Jelix\IniFile\IniModifier;
use Lizmap\Ai\Assistant;
use Lizmap\Import\UserImports;
use Lizmap\Routing\IsochroneService;
use Lizmap\View3d\ElevationData;

class ModulesConfig
{
    /** Name of the configuration file, in var/config */
    public const FILE = 'lizmapModules.ini.php';

    /** The optional modules */
    public const MODULES = array('catalog', 'userFiles', 'layerCompare', 'overlay', 'neighbours', 'isochrones', 'siteInfo', 'placeSearch', 'locationPlan', 'alerts', 'participation', 'stories', 'chartFilter', 'view3d', 'viewSharing', 'guidedTour', 'aiAssistant', 'documents');

    /** The modules disabled until the administrator enables them */
    public const DISABLED_BY_DEFAULT = array('userFiles', 'neighbours', 'isochrones', 'siteInfo', 'placeSearch', 'locationPlan', 'alerts', 'participation', 'stories', 'chartFilter', 'view3d', 'viewSharing', 'guidedTour');

    /** The modules which only exist for the connected users: what they keep belongs to a user. The other ones have a setting. */
    public const ALWAYS_CONNECTED_MODULES = array('userFiles', 'viewSharing');

    /** The modules kept for the connected users until the administrator opens them: they list personal data */
    public const CONNECTED_ONLY_BY_DEFAULT = array('neighbours');

    /** CRS of the location plans: PT-TM06/ETRS89, the one of the official maps of mainland Portugal */
    public const DEFAULT_LOCATION_PLAN_CRS = 'EPSG:3763';

    /** The settings of the modules, apart from who can use them: the controls of the form of the administration */
    public const SETTINGS = array(
        'userFiles' => array('quotaSize', 'quotaLayers'),
        'isochrones' => array('isochronesProvider', 'isochronesUrl', 'isochronesApiKey', 'isochronesRemoveApiKey'),
        'placeSearch' => array('placeSearchParcels', 'placeSearchParcelsFields', 'placeSearchAddresses', 'placeSearchAddressesFields', 'placeSearchMaps', 'placeSearchCadastre'),
        'locationPlan' => array('locationPlanParcels', 'locationPlanMaps', 'locationPlanOrganisation', 'locationPlanNotice', 'locationPlanCrs'),
        'view3d' => array('view3dFolder', 'view3dOtherFolders'),
        'aiAssistant' => array('provider', 'model', 'searchModel', 'url', 'apiKey', 'removeApiKey', 'sendStatistics', 'maxFeatures', 'sendFeatures', 'maxRows', 'contextLength', 'requestsPerHour', 'simultaneousRequests', 'requestsPerDay'),
    );

    /** Settings of the AI assistant editable in the administration */
    public const AI_SETTINGS = array('provider', 'model', 'searchModel', 'url', 'allowAnonymous', 'sendStatistics', 'sendFeatures', 'maxFeatures', 'maxRows', 'contextLength', 'requestsPerHour', 'simultaneousRequests', 'requestsPerDay');

    /** Default number of requests to the AI assistant by user and hour */
    public const DEFAULT_REQUESTS_PER_HOUR = 60;

    /** Default number of answers of the AI assistant computed at the same time on the server */
    public const DEFAULT_SIMULTANEOUS_REQUESTS = 2;

    /** Default number of requests to the AI assistant by day, all the users together */
    public const DEFAULT_REQUESTS_PER_DAY = 1000;

    /** @var array<string, array> cache of the files read, by path */
    protected static $cache = array();

    /** @var string */
    protected $path;

    /** @var array the [lizmapAi] section of localconfig.ini.php */
    protected $localAi;

    /** @var array the [catalogImport] section of localconfig.ini.php */
    protected $localImport;

    /** @var null|array<string, array{groups: string[], users: string[]}> */
    protected $importRights;

    /**
     * @param null|string $path      the configuration file, by default var/config/lizmapModules.ini.php
     * @param null|object $appConfig the application configuration, by default jApp::config()
     */
    public function __construct($path = null, $appConfig = null)
    {
        $this->path = $path ?? \jApp::varConfigPath(self::FILE);
        $appConfig = $appConfig ?? \jApp::config();
        $this->localAi = isset($appConfig->lizmapAi) ? (array) $appConfig->lizmapAi : array();
        $this->localImport = isset($appConfig->catalogImport) ? (array) $appConfig->catalogImport : array();
    }

    /**
     * @return array the sections of the file
     */
    protected function read()
    {
        if (!array_key_exists($this->path, self::$cache)) {
            $data = is_file($this->path) ? parse_ini_file($this->path, true, INI_SCANNER_RAW) : array();
            self::$cache[$this->path] = is_array($data) ? $data : array();
        }

        return self::$cache[$this->path];
    }

    /**
     * @param mixed $value
     * @param bool  $default
     */
    protected static function bool($value, $default): bool
    {
        if ($value === null || $value === '') {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Is a module enabled. The data catalog and the layer comparison are
     * enabled by default, the AI assistant when [lizmapAi] enabled=on.
     *
     * @param string $module one of MODULES
     */
    public function isEnabled($module): bool
    {
        $modules = $this->read()['modules'] ?? array();
        if ($module === 'userFiles' && !$this->isSaved($module)) {
            return $this->cachedImportRights() !== array();
        }
        if ($module === 'aiAssistant') {
            return self::bool($modules['aiAssistant'] ?? null, self::bool($this->localAi['enabled'] ?? null, false));
        }

        return self::bool($modules[$module] ?? null, !in_array($module, self::DISABLED_BY_DEFAULT, true));
    }

    /**
     * Is the setting of a module saved in the administration.
     *
     * @param string $module one of MODULES
     */
    public function isSaved($module): bool
    {
        return isset($this->read()['modules'][$module]);
    }

    /**
     * Is a module enabled and given to a project, whoever the user is.
     *
     * @param string      $module     one of MODULES
     * @param null|string $repository the repository key, null to skip the check of the project
     * @param null|string $project    the project key
     */
    public function isEnabledIn($module, $repository, $project): bool
    {
        return $this->isEnabled($module)
            && ($repository === null || $this->isInProject($module, $repository, $project));
    }

    /**
     * Is a module, enabled or not, given to a project.
     *
     * Until the projects are saved in the administration, a module is in every
     * project but the ones where the previous versions hid it.
     *
     * @param string $module     one of MODULES
     * @param string $repository the repository key
     * @param string $project    the project key
     */
    public function isInProject($module, $repository, $project): bool
    {
        $projects = $this->projects($module);
        if ($projects !== null) {
            return in_array($repository.'/'.$project, $projects, true);
        }
        if ($module === 'userFiles') {
            $rights = $this->cachedImportRights();

            return isset($rights[$repository]) || isset($rights['-']);
        }

        return !in_array($repository.'/'.$project, $this->hiddenIn($module), true);
    }

    /**
     * Is a module shown in a map to the current user: enabled, given to
     * this project, and the user is connected when the module is kept for the
     * connected users, and one of the users allowed when they are chosen.
     *
     * @param string      $module     one of MODULES
     * @param null|string $repository the repository key, null to skip the check of the project
     * @param null|string $project    the project key
     * @param bool        $connected  is the user connected
     */
    public function isEnabledFor($module, $repository, $project, $connected): bool
    {
        if ($module === 'userFiles' && !$this->isSaved($module)) {
            return $connected && $this->hasImportRight($repository);
        }
        if (!$this->isEnabledIn($module, $repository, $project)) {
            return false;
        }
        if (!$connected && $this->isConnectedOnly($module)) {
            return false;
        }

        return $this->isCurrentUserAllowed($module);
    }

    /**
     * The groups and the users who can use a module: everybody when both are empty.
     *
     * @param string $module one of MODULES
     *
     * @return array{groups: string[], users: string[]} the ids of the groups and the logins
     */
    public function allowed($module): array
    {
        if ($module === 'userFiles' && !$this->isSaved($module)) {
            $rights = array_values($this->cachedImportRights());

            return array(
                'groups' => array_values(array_unique(array_merge(array(), ...array_column($rights, 'groups')))),
                'users' => array_values(array_unique(array_merge(array(), ...array_column($rights, 'users')))),
            );
        }

        return array(
            'groups' => self::splitList($this->read()['modulesGroups'][$module] ?? ''),
            'users' => self::splitList($this->read()['modulesUsers'][$module] ?? ''),
        );
    }

    /**
     * Is the current user one of the users allowed to use a module. A group
     * which does not exist any more gives access to nobody.
     *
     * @param string $module one of MODULES
     */
    protected function isCurrentUserAllowed($module): bool
    {
        $allowed = $this->allowed($module);
        if (!$allowed['groups'] && !$allowed['users']) {
            return true;
        }
        $user = $this->currentUser();

        return $user !== null
            && (in_array($user['login'], $allowed['users'], true) || array_intersect($user['groups'], $allowed['groups']) !== array());
    }

    /**
     * @return null|array{login: string, groups: string[]} the current user, null when they are not connected
     */
    protected function currentUser(): ?array
    {
        if (!\jAuth::isConnected()) {
            return null;
        }

        return array('login' => (string) \jAuth::getUserSession()->login, 'groups' => \jAcl2DbUserGroup::getGroups());
    }

    /**
     * @param mixed $value values separated by commas, semicolons or new lines
     *
     * @return string[] the values, without the empty ones and the duplicates
     */
    public static function splitList($value): array
    {
        $items = array_map('trim', preg_split('/[,;\r\n]+/', (string) $value) ?: array());

        return array_values(array_unique(array_filter($items, static function ($item) { return $item !== ''; })));
    }

    /**
     * Is a module kept for the connected users.
     *
     * @param string $module one of MODULES
     */
    public function isConnectedOnly($module): bool
    {
        if (in_array($module, self::ALWAYS_CONNECTED_MODULES, true)) {
            return true;
        }
        if ($module === 'aiAssistant') {
            return !self::bool($this->aiConfig()['allowAnonymous'] ?? null, false);
        }

        return self::bool($this->read()['modulesConnectedOnly'][$module] ?? null, in_array($module, self::CONNECTED_ONLY_BY_DEFAULT, true));
    }

    /**
     * The right, by repository, to save the imported files in the user profile:
     * the setting of the previous versions, used until the module userFiles is saved.
     *
     * @return array<string, array{groups: string[], users: string[]}> the groups and the logins by repository key
     */
    protected function importRights(): array
    {
        $db = \jDb::getConnection('jacl2_profile');
        $rights = array();
        $rows = $db->query('SELECT r.id_aclres, g.id_aclgrp, g.grouptype, g.ownerlogin'
            .' FROM '.$db->prefixTable('jacl2_rights').' r'
            .' INNER JOIN '.$db->prefixTable('jacl2_group').' g ON g.id_aclgrp = r.id_aclgrp'
            .' WHERE r.canceled = 0 AND r.id_aclsbj = '.$db->quote(UserImports::RIGHT)
            .' ORDER BY g.id_aclgrp');
        foreach ($rows as $row) {
            // The anonymous users have no profile
            if ($row->id_aclgrp === '__anonymous') {
                continue;
            }
            $rights += array($row->id_aclres => array('groups' => array(), 'users' => array()));
            if ((int) $row->grouptype === \jAcl2DbUserGroup::GROUPTYPE_PRIVATE) {
                $rights[$row->id_aclres]['users'][] = $row->ownerlogin;
            } else {
                $rights[$row->id_aclres]['groups'][] = $row->id_aclgrp;
            }
        }

        return $rights;
    }

    /**
     * @return array<string, array{groups: string[], users: string[]}> the result of importRights(), read once
     */
    protected function cachedImportRights(): array
    {
        return $this->importRights ??= $this->importRights();
    }

    /**
     * Has the current user the right of the previous versions to save the imported files.
     *
     * @param null|string $repository the repository key
     */
    protected function hasImportRight($repository): bool
    {
        return \jAcl2::check(UserImports::RIGHT, $repository);
    }

    /**
     * Would saving the module userFiles give it to more users: the groups with
     * the right of the previous versions are not the same in every repository.
     */
    public function importRightsDiffer(): bool
    {
        return !$this->isSaved('userFiles')
            && count(array_unique(array_map('serialize', $this->cachedImportRights()))) > 1;
    }

    /**
     * The projects where a module can be used.
     *
     * @param string $module one of MODULES
     *
     * @return null|string[] the projects, as repository/project, null until they are saved in the administration
     */
    public function projects($module): ?array
    {
        $saved = $this->read()['modulesProjects'][$module] ?? null;

        return $saved === null ? null : self::projectList((string) $saved);
    }

    /**
     * The projects selected in the form of the administration: until they are
     * saved, the ones where the module is now, so that saving changes nothing.
     *
     * @param string   $module      one of MODULES
     * @param string[] $allProjects the projects of the server, as repository/project
     *
     * @return string[]
     */
    public function selectedProjects($module, array $allProjects): array
    {
        $projects = $this->projects($module);
        if ($projects !== null) {
            return $projects;
        }
        // Never used: its projects have to be chosen
        if (!$this->isEnabled($module) && !$this->hiddenIn($module)) {
            return array();
        }

        return array_values(array_filter($allProjects, function ($project) use ($module) {
            return $this->isInProject($module, ...explode('/', $project, 2));
        }));
    }

    /**
     * The projects where the previous versions hid a module, used until its
     * projects are saved.
     *
     * @param string $module one of MODULES
     *
     * @return string[] the projects, as repository/project
     */
    public function hiddenIn($module): array
    {
        return self::projectList((string) ($this->read()['modulesHiddenIn'][$module] ?? ''));
    }

    /**
     * Read a list of projects of the administration: repository/project,
     * separated by commas, semicolons or new lines.
     *
     * @param string $value the list
     *
     * @return null|string[] the projects, null if one of them is not valid
     */
    public static function parseProjectList($value): ?array
    {
        $projects = array();
        foreach (self::splitList($value) as $item) {
            if (!self::isProject($item)) {
                return null;
            }
            $projects[] = $item;
        }

        return $projects;
    }

    /**
     * Can a project be saved in a list: its name is the one of its file.
     *
     * @param string $project repository/project
     */
    public static function isProject($project): bool
    {
        return preg_match('#^[\w.-]+/[^/,;"\x00-\x1f]+$#u', $project) === 1;
    }

    /**
     * @param string $value the list saved
     *
     * @return string[] the valid projects
     */
    protected static function projectList($value): array
    {
        return self::parseProjectList($value) ?? array();
    }

    /**
     * Configuration of the AI assistant, for Lizmap\Ai\Assistant.
     *
     * @return array the [lizmapAi] settings, with the ones of the administration
     */
    public function aiConfig(): array
    {
        $config = $this->localAi;
        $saved = $this->read()['lizmapAi'] ?? array();
        // The key of localconfig.ini.php goes only to its own provider and URL:
        // another provider or URL set in the administration needs its own key
        if (self::endpoint($saved + $config) !== self::endpoint($config)) {
            unset($config['apiKey']);
        }
        foreach (array_merge(self::AI_SETTINGS, array('apiKey')) as $key) {
            if (isset($saved[$key]) && $saved[$key] !== '') {
                $config[$key] = $saved[$key];
            }
        }
        $config['enabled'] = $this->isEnabled('aiAssistant') ? 'on' : 'off';

        return $config;
    }

    /**
     * The provider and the URL receiving the API key.
     *
     * @param array $config AI settings
     */
    protected static function endpoint(array $config): string
    {
        $provider = strtolower(trim((string) ($config['provider'] ?? '')));
        if (!array_key_exists($provider, Assistant::PROVIDERS)) {
            $provider = Assistant::DEFAULT_PROVIDER;
        }
        $url = rtrim(trim((string) ($config['url'] ?? ($config['ollamaUrl'] ?? ''))), '/');

        return $provider.' '.($url ?: Assistant::PROVIDERS[$provider]['url']);
    }

    /**
     * Maximum number of requests to the AI assistant by day, all the users together.
     */
    public function requestsPerDay(): int
    {
        $value = (int) ($this->aiConfig()['requestsPerDay'] ?? 0);

        return $value > 0 ? $value : self::DEFAULT_REQUESTS_PER_DAY;
    }

    /**
     * Maximum number of requests to the AI assistant by user and hour.
     */
    public function requestsPerHour(): int
    {
        $value = (int) ($this->aiConfig()['requestsPerHour'] ?? 0);

        return $value > 0 ? $value : self::DEFAULT_REQUESTS_PER_HOUR;
    }

    /**
     * Maximum number of answers of the AI assistant computed at the same time
     * on the server: a local model answers one request after the other.
     */
    public function simultaneousRequests(): int
    {
        $value = (int) ($this->aiConfig()['simultaneousRequests'] ?? 0);

        return $value > 0 ? $value : self::DEFAULT_SIMULTANEOUS_REQUESTS;
    }

    /**
     * Does the AI assistant have an API key, saved in the administration or
     * in localconfig.ini.php. The key itself is never displayed.
     */
    public function hasApiKey(): bool
    {
        return trim((string) ($this->aiConfig()['apiKey'] ?? '')) !== '';
    }

    /**
     * Quota of the imported files saved in the user profile.
     *
     * @return array{quotaSize: mixed, quotaLayers: mixed} the [catalogImport] settings
     */
    public function importConfig(): array
    {
        $config = $this->localImport;
        $saved = $this->read()['catalogImport'] ?? array();
        foreach (array('quotaSize', 'quotaLayers') as $key) {
            if (isset($saved[$key]) && $saved[$key] !== '') {
                $config[$key] = $saved[$key];
            }
        }

        return $config;
    }

    /**
     * Configuration of the isochrones, for Lizmap\Routing\IsochroneService.
     *
     * @return array{provider: string, url: string, apiKey: string}
     */
    public function isochronesConfig(): array
    {
        $saved = $this->read()['isochrones'] ?? array();

        return array(
            'provider' => IsochroneService::providerOf($saved),
            'url' => (string) ($saved['url'] ?? ''),
            'apiKey' => (string) ($saved['apiKey'] ?? ''),
        );
    }

    /**
     * The folder of the elevation data of the 3D view.
     */
    public function view3dFolder(): string
    {
        return (string) ($this->read()['view3d']['folder'] ?? '');
    }

    /**
     * The folders of the elevation data of the other areas.
     *
     * @return string[]
     */
    public function view3dOtherFolders(): array
    {
        return array_values(array_filter(explode('|', (string) ($this->read()['view3d']['otherFolders'] ?? '')), 'strlen'));
    }

    /**
     * All the folders of elevation data: each map uses the one covering it, see MapArea.
     *
     * @return string[]
     */
    public function view3dFolders(): array
    {
        return array_values(array_unique(array_filter(array_merge(array($this->view3dFolder()), $this->view3dOtherFolders()), 'strlen')));
    }

    /**
     * The settings chosen for a single map.
     *
     * @return array<string, array<string, string>> by repository/project, the keys are the ones of ModuleMaps::KEYS
     */
    public function maps(): array
    {
        return ModuleMaps::read($this->read());
    }

    /**
     * Settings of the location plans.
     *
     * @param null|string $map the map, as repository/project, or null for the settings common to all the maps
     *
     * @return array{parcels: string, sheets: string, organisation: string, notice: string, crs: string}
     *                                                                                                   the name of the layer of the parcels, by default the one of the search box,
     *                                                                                                   the sheets chosen in this map (see SheetChoice), the name of the entity and the legal
     *                                                                                                   notice, empty for the usual ones, and the CRS of the plans, in meters
     */
    public function locationPlanConfig($map = null): array
    {
        $saved = $this->read()['locationPlan'] ?? array();
        $ofMap = $map === null ? array() : ($this->maps()[$map] ?? array());

        return array(
            'parcels' => (string) (($ofMap['planParcels'] ?? '') ?: ($saved['parcels'] ?? '') ?: $this->placeSearchConfig($map)['parcels']),
            'sheets' => (string) ($ofMap['planSheets'] ?? ''),
            'organisation' => (string) ($saved['organisation'] ?? ''),
            'notice' => (string) ($saved['notice'] ?? ''),
            'crs' => (string) (($saved['crs'] ?? '') ?: self::DEFAULT_LOCATION_PLAN_CRS),
        );
    }

    /**
     * Settings of the search box of the map.
     *
     * @param null|string $map the map, as repository/project, or null for the settings common to all the maps
     *
     * @return array{parcels: string, parcelsFields: string[], addresses: string, addressesFields: string[], cadastre: bool}
     *                                                                                                                       the names of the layers and of the fields searched, and the use of the national cadastre
     */
    public function placeSearchConfig($map = null): array
    {
        $saved = ($map === null ? array() : ($this->maps()[$map] ?? array())) + ($this->read()['placeSearch'] ?? array());

        return array(
            'parcels' => (string) ($saved['parcels'] ?? ''),
            'parcelsFields' => self::splitList($saved['parcelsFields'] ?? ''),
            'addresses' => (string) ($saved['addresses'] ?? ''),
            'addressesFields' => self::splitList($saved['addressesFields'] ?? ''),
            'cadastre' => self::bool($saved['cadastre'] ?? null, true),
        );
    }

    /**
     * Current values, for the form of the administration. The API key is not given.
     *
     * @param string[] $allProjects the projects of the server, as repository/project
     *
     * @return array the values
     */
    public function formValues(array $allProjects = array()): array
    {
        $ai = $this->aiConfig();
        $import = $this->importConfig();
        $isochrones = $this->isochronesConfig();
        $locationPlan = $this->locationPlanConfig();
        $placeSearch = $this->placeSearchConfig();
        $bool = static function ($value, $default) {
            return self::bool($value, $default) ? 'on' : 'off';
        };

        $modules = array();
        foreach (self::MODULES as $module) {
            $modules[$module] = $this->isEnabled($module) ? 'on' : 'off';
            $modules[$module.'Projects'] = implode(', ', $this->selectedProjects($module, $allProjects));
            $allowed = $this->allowed($module);
            $modules[$module.'Groups'] = $allowed['groups'];
            $modules[$module.'Users'] = implode(', ', $allowed['users']);
            if (!in_array($module, self::ALWAYS_CONNECTED_MODULES, true)) {
                $modules[$module.'Connected'] = $this->isConnectedOnly($module) ? 'on' : 'off';
            }
        }

        return $modules + array(
            'provider' => array_key_exists((string) ($ai['provider'] ?? ''), Assistant::PROVIDERS)
                ? $ai['provider'] : Assistant::DEFAULT_PROVIDER,
            'model' => (string) ($ai['model'] ?? ''),
            'searchModel' => (string) ($ai['searchModel'] ?? ''),
            'url' => (string) ($ai['url'] ?? ($ai['ollamaUrl'] ?? '')),
            // By default, the most frequent values of the attributes are sent to a local model only
            'sendStatistics' => $bool($ai['sendStatistics'] ?? null, Assistant::isLocal(
                (string) ($ai['provider'] ?? Assistant::DEFAULT_PROVIDER),
                (string) ($ai['url'] ?? '') ?: (Assistant::PROVIDERS[$ai['provider'] ?? ''] ?? Assistant::PROVIDERS[Assistant::DEFAULT_PROVIDER])['url'],
            )),
            'maxFeatures' => (string) ($ai['maxFeatures'] ?? '1000'),
            // By default, the features are sent to a local model only
            'sendFeatures' => $bool($ai['sendFeatures'] ?? null, ($ai['provider'] ?? Assistant::DEFAULT_PROVIDER) === 'ollama'),
            'maxRows' => (string) ($ai['maxRows'] ?? '100'),
            'contextLength' => (string) ($ai['contextLength'] ?? '8192'),
            'requestsPerHour' => (string) $this->requestsPerHour(),
            'simultaneousRequests' => (string) $this->simultaneousRequests(),
            'requestsPerDay' => (string) $this->requestsPerDay(),
            'view3dFolder' => $this->view3dFolder(),
            'view3dOtherFolders' => implode("\n", $this->view3dOtherFolders()),
            'locationPlanParcels' => (string) ($this->read()['locationPlan']['parcels'] ?? ''),
            'locationPlanMaps' => ModuleMaps::toJson('locationPlan', $this->maps()),
            'locationPlanOrganisation' => $locationPlan['organisation'],
            'locationPlanNotice' => $locationPlan['notice'],
            'locationPlanCrs' => $locationPlan['crs'],
            'placeSearchParcels' => $placeSearch['parcels'],
            'placeSearchParcelsFields' => implode(', ', $placeSearch['parcelsFields']),
            'placeSearchAddresses' => $placeSearch['addresses'],
            'placeSearchAddressesFields' => implode(', ', $placeSearch['addressesFields']),
            'placeSearchMaps' => ModuleMaps::toJson('placeSearch', $this->maps()),
            'placeSearchCadastre' => $placeSearch['cadastre'] ? 'on' : 'off',
            'isochronesProvider' => $isochrones['provider'],
            'isochronesUrl' => $isochrones['url'],
            'quotaSize' => (string) ($import['quotaSize'] ?? '20'),
            'quotaLayers' => (string) ($import['quotaLayers'] ?? '20'),
        );
    }

    /**
     * The controls of the form of the administration saved together.
     *
     * @param null|string $module one of MODULES, or null for who can use each module and where
     *
     * @return string[]
     */
    public static function controls($module): array
    {
        $controls = self::SETTINGS[$module] ?? array();
        foreach ($module === null ? self::MODULES : array($module) as $name) {
            array_push($controls, $name, $name.'Projects', $name.'Groups', $name.'Users');
            if (!in_array($name, self::ALWAYS_CONNECTED_MODULES, true)) {
                $controls[] = $name.'Connected';
            }
        }

        return $controls;
    }

    /**
     * Check and save the settings of the administration.
     *
     * @param array         $data     the form data: modules (bool by module), connectedOnly,
     *                                projects, groups and users by module, ai settings,
     *                                apiKey (empty to keep the current one), removeApiKey,
     *                                isochrones (provider, url, apiKey and removeApiKey),
     *                                view3dFolder, view3dOtherFolders (one by line), locationPlanParcels, locationPlanCrs,
     *                                locationPlanOrganisation, locationPlanNotice,
     *                                maps (by module, JSON of ModuleMaps),
     *                                placeSearch (parcels, parcelsFields, addresses,
     *                                addressesFields and cadastre),
     *                                quotaSize and quotaLayers
     * @param null|string[] $controls what is checked and saved, from controls(), by default everything:
     *                                the rest of the data is ignored and stays as it is in the file
     *
     * @return string[] the errors, the settings are saved when there is none
     */
    public function save(array $data, ?array $controls = null): array
    {
        $isSaved = static fn ($control) => $controls === null || in_array($control, $controls, true);
        $errors = array();
        $modules = array();
        $connectedOnly = array();
        $projects = array();
        $groups = array();
        $users = array();
        foreach (self::MODULES as $module) {
            $modules[$module] = !empty($data['modules'][$module]) ? 'on' : 'off';
            // The setting of the AI assistant is allowAnonymous
            if ($module !== 'aiAssistant' && !in_array($module, self::ALWAYS_CONNECTED_MODULES, true)) {
                $connectedOnly[$module] = !empty($data['connectedOnly'][$module]) ? 'on' : 'off';
            }
            $list = self::parseProjectList($data['projects'][$module] ?? '');
            if ($list === null) {
                $errors[] = $module.'Projects';
            } else {
                $projects[$module] = implode(',', $list);
            }
            $groups[$module] = implode(',', (array) ($data['groups'][$module] ?? array()));
            if (!preg_match('/^[\w.,-]*$/u', $groups[$module])) {
                $errors[] = $module.'Groups';
            }
            $users[$module] = implode(',', self::splitList($data['users'][$module] ?? ''));
            if (preg_match('/["\x00-\x1f]/', $users[$module])) {
                $errors[] = $module.'Users';
            }
        }

        $provider = (string) ($data['provider'] ?? '');
        if (!array_key_exists($provider, Assistant::PROVIDERS)) {
            $errors[] = 'provider';
        }
        $url = trim((string) ($data['url'] ?? ''));
        if ($url !== '' && (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $url))) {
            $errors[] = 'url';
        }
        $model = trim((string) ($data['model'] ?? ''));
        if (mb_strlen($model) > 100 || preg_match('/[\r\n"]/', $model)) {
            $errors[] = 'model';
        }
        $searchModel = trim((string) ($data['searchModel'] ?? ''));
        if (mb_strlen($searchModel) > 100 || preg_match('/[\r\n"]/', $searchModel)) {
            $errors[] = 'searchModel';
        }
        $apiKey = trim((string) ($data['apiKey'] ?? ''));
        if (preg_match('/[\s"]/', $apiKey) || strlen($apiKey) > 500) {
            $errors[] = 'apiKey';
        }
        $isochrones = array(
            'provider' => (string) ($data['isochrones']['provider'] ?? IsochroneService::DEFAULT_PROVIDER),
            'url' => trim((string) ($data['isochrones']['url'] ?? '')),
            'apiKey' => trim((string) ($data['isochrones']['apiKey'] ?? '')),
        );
        if (!array_key_exists($isochrones['provider'], IsochroneService::PROVIDERS)) {
            $errors[] = 'isochronesProvider';
        }
        if ($isochrones['url'] !== '' && (!filter_var($isochrones['url'], FILTER_VALIDATE_URL) || !preg_match('#^https?://[^"]+$#i', $isochrones['url']))) {
            $errors[] = 'isochronesUrl';
        }
        if (preg_match('/[\s"]/', $isochrones['apiKey']) || strlen($isochrones['apiKey']) > 500) {
            $errors[] = 'isochronesApiKey';
        }
        $folder = trim((string) ($data['view3dFolder'] ?? ''));
        // The folder already saved is kept when its data cannot be read any more, e.g. a
        // disk not mounted: it must not prevent from saving the other modules
        if ($folder !== '' && (preg_match('/["\x00-\x1f]/', $folder)
            || ($folder !== $this->view3dFolder() && (new ElevationData($folder))->info() === null))) {
            $errors[] = 'view3dFolder';
        }
        $otherFolders = array_values(array_filter(array_map('trim', explode("\n", (string) ($data['view3dOtherFolders'] ?? ''))), 'strlen'));
        foreach ($otherFolders as $other) {
            if (preg_match('/["|\x00-\x1f]/', $other)
                || (!in_array($other, $this->view3dOtherFolders(), true) && (new ElevationData($other))->info() === null)) {
                $errors[] = 'view3dOtherFolders';

                break;
            }
        }
        $locationPlan = array(
            'parcels' => trim((string) ($data['locationPlanParcels'] ?? '')),
            'crs' => strtoupper(trim((string) ($data['locationPlanCrs'] ?? ''))),
        );
        foreach (array('organisation' => 200, 'notice' => 1500) as $key => $length) {
            // On one line, without the quotes which cannot be in the configuration file
            $text = trim((string) preg_replace('/[\s\p{C}]+/u', ' ', (string) ($data['locationPlan'.ucfirst($key)] ?? '')));
            $locationPlan[$key] = str_replace('"', '”', (string) preg_replace('/"([^"]*)"/', '“$1”', $text));
            if (mb_strlen($text) > $length) {
                $errors[] = 'locationPlan'.ucfirst($key);
            }
        }
        if (mb_strlen($locationPlan['parcels']) > 200 || preg_match('/["\x00-\x1f]/', $locationPlan['parcels'])) {
            $errors[] = 'locationPlanParcels';
        }
        // Not in degrees nor in the projection of the web maps, where a scale is not the one on the ground
        if ($locationPlan['crs'] !== '' && (!preg_match('/^EPSG:\d{4,6}$/', $locationPlan['crs']) || in_array($locationPlan['crs'], array('EPSG:4326', 'EPSG:4258', 'EPSG:3857'), true))) {
            $errors[] = 'locationPlanCrs';
        }
        $placeSearch = array('cadastre' => !empty($data['placeSearch']['cadastre']) ? 'on' : 'off');
        foreach (array('parcels', 'addresses') as $kind) {
            $placeSearch[$kind] = trim((string) ($data['placeSearch'][$kind] ?? ''));
            if (mb_strlen($placeSearch[$kind]) > 200 || preg_match('/["\x00-\x1f]/', $placeSearch[$kind])) {
                $errors[] = 'placeSearch'.ucfirst($kind);
            }
            $fields = self::splitList($data['placeSearch'][$kind.'Fields'] ?? '');
            $placeSearch[$kind.'Fields'] = implode(',', $fields);
            // A layer without its fields would never give a result
            if (preg_match('/["\x00-\x1f]/', $placeSearch[$kind.'Fields']) || ($placeSearch[$kind] !== '') !== ($fields !== array())) {
                $errors[] = 'placeSearch'.ucfirst($kind).'Fields';
            }
        }
        $maps = array();
        foreach (array_keys(ModuleMaps::KEYS) as $module) {
            $maps[$module] = ModuleMaps::parse($module, $data['maps'][$module] ?? '');
            if ($maps[$module] === null) {
                $errors[] = $module.'Maps';
            }
        }
        $numbers = array(
            'maxFeatures' => array(1, 100000),
            'maxRows' => array(1, 2000),
            'contextLength' => array(2048, 131072),
            'requestsPerHour' => array(1, 10000),
            'simultaneousRequests' => array(1, 50),
            'requestsPerDay' => array(1, 1000000),
            'quotaSize' => array(1, 10000),
            'quotaLayers' => array(1, 10000),
        );
        $values = array();
        foreach ($numbers as $key => list($min, $max)) {
            $value = trim((string) ($data[$key] ?? ''));
            if ($value !== '' && (!ctype_digit($value) || (int) $value < $min || (int) $value > $max)) {
                $errors[] = $key;
            }
            $values[$key] = $value;
        }
        $errors = array_values(array_filter($errors, $isSaved));
        if ($errors) {
            return $errors;
        }

        $quotas = array('quotaSize' => $values['quotaSize'], 'quotaLayers' => $values['quotaLayers']);
        $current = $this->read()['lizmapAi'] ?? array();
        // A new provider or URL would receive the saved key: it must be given again
        $sameEndpoint = self::endpoint(array('provider' => $provider, 'url' => $url))
            === self::endpoint($this->aiConfig());
        $keptKey = $sameEndpoint ? ($current['apiKey'] ?? '') : '';
        $ai = array(
            'provider' => $provider,
            'model' => $model,
            'searchModel' => $searchModel,
            'url' => $url,
            'allowAnonymous' => empty($data['connectedOnly']['aiAssistant']) ? 'on' : 'off',
            'sendStatistics' => !empty($data['sendStatistics']) ? 'on' : 'off',
            'maxFeatures' => $values['maxFeatures'],
            'sendFeatures' => !empty($data['sendFeatures']) ? 'on' : 'off',
            'maxRows' => $values['maxRows'],
            'contextLength' => $values['contextLength'],
            'requestsPerHour' => $values['requestsPerHour'],
            'simultaneousRequests' => $values['simultaneousRequests'],
            'requestsPerDay' => $values['requestsPerDay'],
            // The key is not displayed: an empty field keeps the saved one
            'apiKey' => !empty($data['removeApiKey']) ? '' : ($apiKey !== '' ? $apiKey : $keptKey),
        );

        // The same for the key of the isochrones
        $savedIsochrones = $this->isochronesConfig();
        if (!empty($data['isochrones']['removeApiKey'])) {
            $isochrones['apiKey'] = '';
        } elseif ($isochrones['apiKey'] === ''
            && $isochrones['provider'] === $savedIsochrones['provider']
            && IsochroneService::urlOf($isochrones) === IsochroneService::urlOf($savedIsochrones)) {
            $isochrones['apiKey'] = $savedIsochrones['apiKey'];
        }

        if (!is_file($this->path)) {
            file_put_contents($this->path, ";<?php die(''); ?>\n;for security reasons, don't remove or modify the first line\n");
            @chmod($this->path, 0640);
        }
        $ini = new IniModifier($this->path);
        foreach (array('modules' => $modules, 'modulesConnectedOnly' => $connectedOnly, 'modulesProjects' => $projects, 'modulesGroups' => $groups, 'modulesUsers' => $users) as $section => $values) {
            $ini->setValues(array_filter($values, $isSaved, ARRAY_FILTER_USE_KEY), $section);
        }
        if ($isSaved('provider')) {
            $ini->setValues($ai, 'lizmapAi');
        } elseif ($isSaved('aiAssistant')) {
            $ini->setValue('allowAnonymous', $ai['allowAnonymous'], 'lizmapAi');
        }
        if ($isSaved('isochronesProvider')) {
            $ini->setValues($isochrones, 'isochrones');
        }
        if ($isSaved('view3dFolder')) {
            $ini->setValues(array('folder' => $folder, 'otherFolders' => implode('|', $otherFolders)), 'view3d');
        }
        if ($isSaved('locationPlanParcels')) {
            $ini->setValues($locationPlan, 'locationPlan');
        }
        if ($isSaved('placeSearchParcels')) {
            $ini->setValues($placeSearch, 'placeSearch');
        }
        foreach ($maps as $module => $settings) {
            if ($isSaved($module.'Maps')) {
                self::setMaps($ini, $module, $settings, array_keys($this->maps()));
            }
        }
        if ($isSaved('quotaSize')) {
            $ini->setValues($quotas, 'catalogImport');
        }
        $ini->save();
        unset(self::$cache[$this->path]);

        return array();
    }

    /**
     * Remove a deleted account from the users of the modules. The only user of
     * a module stays: without anybody chosen, everybody could use it.
     *
     * @param string $login
     */
    public function removeUser($login): void
    {
        $saved = $this->read()['modulesUsers'] ?? array();
        $changes = array();
        foreach (array_keys($saved) as $module) {
            $allowed = $this->allowed($module);
            $users = array_values(array_diff($allowed['users'], array($login)));
            if (count($users) < count($allowed['users']) && ($users || $allowed['groups'])) {
                $changes[$module] = implode(',', $users);
            }
        }
        if (!$changes) {
            return;
        }
        $ini = new IniModifier($this->path);
        $ini->setValues($changes, 'modulesUsers');
        $ini->save();
        unset(self::$cache[$this->path]);
    }

    /**
     * Write the settings of a module in each map.
     *
     * @param IniModifier                          $ini
     * @param string                               $module   a module of ModuleMaps::KEYS
     * @param array<string, array<string, string>> $settings by repository/project
     * @param string[]                             $saved    the maps which have settings now
     */
    protected static function setMaps($ini, $module, array $settings, array $saved): void
    {
        foreach (array_unique(array_merge($saved, array_keys($settings))) as $map) {
            $section = ModuleMaps::section($map);
            foreach (array_keys(ModuleMaps::KEYS[$module]) as $key) {
                if (isset($settings[$map][$key])) {
                    $ini->setValue($key, $settings[$map][$key], $section);
                } else {
                    $ini->removeValue($key, $section);
                }
            }
            if (!$ini->getValues($section)) {
                $ini->removeSection($section);
            }
        }
    }
}
