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
use Lizmap\Routing\IsochroneService;
use Lizmap\View3d\ElevationData;

class ModulesConfig
{
    /** Name of the configuration file, in var/config */
    public const FILE = 'lizmapModules.ini.php';

    /** The optional modules */
    public const MODULES = array('catalog', 'layerCompare', 'overlay', 'neighbours', 'isochrones', 'siteInfo', 'placeSearch', 'locationPlan', 'alerts', 'participation', 'stories', 'chartFilter', 'view3d', 'viewSharing', 'guidedTour', 'aiAssistant');

    /** The modules disabled until the administrator enables them */
    public const DISABLED_BY_DEFAULT = array('neighbours', 'isochrones', 'siteInfo', 'placeSearch', 'locationPlan', 'alerts', 'participation', 'stories', 'chartFilter', 'view3d', 'viewSharing', 'guidedTour');

    /** The modules that can be kept for the connected users: the AI assistant has its own setting, allowAnonymous, and the views are only for them */
    public const CONNECTED_ONLY_MODULES = array('catalog', 'layerCompare', 'overlay', 'neighbours', 'isochrones', 'siteInfo', 'placeSearch', 'locationPlan', 'alerts', 'participation', 'stories', 'chartFilter', 'view3d', 'guidedTour');

    /** The modules kept for the connected users until the administrator opens them: they list personal data */
    public const CONNECTED_ONLY_BY_DEFAULT = array('neighbours');

    /** CRS of the location plans: PT-TM06/ETRS89, the one of the official maps of mainland Portugal */
    public const DEFAULT_LOCATION_PLAN_CRS = 'EPSG:3763';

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

    /**
     * @param null|string $path     the configuration file, by default var/config/lizmapModules.ini.php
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
        if ($module === 'aiAssistant') {
            return self::bool($modules['aiAssistant'] ?? null, self::bool($this->localAi['enabled'] ?? null, false));
        }

        return self::bool($modules[$module] ?? null, !in_array($module, self::DISABLED_BY_DEFAULT, true));
    }

    /**
     * Is a module enabled and not hidden in a project, whoever the user is.
     *
     * @param string      $module     one of MODULES
     * @param null|string $repository the repository key, null to skip the check of the project
     * @param null|string $project    the project key
     */
    public function isEnabledIn($module, $repository, $project): bool
    {
        return $this->isEnabled($module)
            && ($repository === null || !in_array($repository.'/'.$project, $this->hiddenIn($module), true));
    }

    /**
     * Is a module shown in a map to the current user: enabled, not hidden in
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
        if (!in_array($module, self::CONNECTED_ONLY_MODULES, true)) {
            return false;
        }

        return self::bool($this->read()['modulesConnectedOnly'][$module] ?? null, in_array($module, self::CONNECTED_ONLY_BY_DEFAULT, true));
    }

    /**
     * The projects where a module is hidden.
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
     * Read a list of projects typed in the administration: repository/project,
     * separated by commas, spaces or new lines.
     *
     * @param string $value the list
     *
     * @return null|string[] the projects, null if one of them is not valid
     */
    public static function parseProjectList($value): ?array
    {
        $projects = array();
        foreach (preg_split('/[\s,;]+/', trim((string) $value)) ?: array() as $item) {
            if ($item === '') {
                continue;
            }
            if (!preg_match('#^[\w.-]+/[\w.-]+$#u', $item)) {
                return null;
            }
            $projects[] = $item;
        }

        return array_values(array_unique($projects));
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
     *
     * @return string
     */
    protected static function endpoint(array $config): string
    {
        $provider = strtolower(trim((string) ($config['provider'] ?? '')));
        if (!array_key_exists($provider, \Lizmap\Ai\Assistant::PROVIDERS)) {
            $provider = \Lizmap\Ai\Assistant::DEFAULT_PROVIDER;
        }
        $url = rtrim(trim((string) ($config['url'] ?? ($config['ollamaUrl'] ?? ''))), '/');

        return $provider.' '.($url ?: \Lizmap\Ai\Assistant::PROVIDERS[$provider]['url']);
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
     * Settings of the location plans.
     *
     * @return array{parcels: string, crs: string} the name of the layer of the parcels, and the CRS of the plans, in meters
     */
    public function locationPlanConfig(): array
    {
        $saved = $this->read()['locationPlan'] ?? array();

        return array(
            'parcels' => (string) ($saved['parcels'] ?? ''),
            'crs' => (string) (($saved['crs'] ?? '') ?: self::DEFAULT_LOCATION_PLAN_CRS),
        );
    }

    /**
     * Settings of the search box of the map.
     *
     * @return array{parcels: string, parcelsFields: string[], addresses: string, addressesFields: string[], cadastre: bool}
     *                                                                                                                      the names of the layers and of the fields searched, and the use of the national cadastre
     */
    public function placeSearchConfig(): array
    {
        $saved = $this->read()['placeSearch'] ?? array();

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
     * @return array the values
     */
    public function formValues(): array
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
            $modules[$module.'Hidden'] = implode(', ', $this->hiddenIn($module));
            $allowed = $this->allowed($module);
            $modules[$module.'Groups'] = $allowed['groups'];
            $modules[$module.'Users'] = implode(', ', $allowed['users']);
        }
        foreach (self::CONNECTED_ONLY_MODULES as $module) {
            $modules[$module.'Connected'] = $this->isConnectedOnly($module) ? 'on' : 'off';
        }

        return $modules + array(
            'provider' => array_key_exists((string) ($ai['provider'] ?? ''), \Lizmap\Ai\Assistant::PROVIDERS)
                ? $ai['provider'] : \Lizmap\Ai\Assistant::DEFAULT_PROVIDER,
            'model' => (string) ($ai['model'] ?? ''),
            'searchModel' => (string) ($ai['searchModel'] ?? ''),
            'url' => (string) ($ai['url'] ?? ($ai['ollamaUrl'] ?? '')),
            'allowAnonymous' => $bool($ai['allowAnonymous'] ?? null, false),
            // By default, the most frequent values of the attributes are sent to a local model only
            'sendStatistics' => $bool($ai['sendStatistics'] ?? null, \Lizmap\Ai\Assistant::isLocal(
                (string) ($ai['provider'] ?? \Lizmap\Ai\Assistant::DEFAULT_PROVIDER),
                (string) ($ai['url'] ?? '') ?: (\Lizmap\Ai\Assistant::PROVIDERS[$ai['provider'] ?? ''] ?? \Lizmap\Ai\Assistant::PROVIDERS[\Lizmap\Ai\Assistant::DEFAULT_PROVIDER])['url'],
            )),
            'maxFeatures' => (string) ($ai['maxFeatures'] ?? '1000'),
            // By default, the features are sent to a local model only
            'sendFeatures' => $bool($ai['sendFeatures'] ?? null, ($ai['provider'] ?? \Lizmap\Ai\Assistant::DEFAULT_PROVIDER) === 'ollama'),
            'maxRows' => (string) ($ai['maxRows'] ?? '100'),
            'contextLength' => (string) ($ai['contextLength'] ?? '8192'),
            'requestsPerHour' => (string) $this->requestsPerHour(),
            'simultaneousRequests' => (string) $this->simultaneousRequests(),
            'requestsPerDay' => (string) $this->requestsPerDay(),
            'view3dFolder' => $this->view3dFolder(),
            'locationPlanParcels' => $locationPlan['parcels'],
            'locationPlanCrs' => $locationPlan['crs'],
            'placeSearchParcels' => $placeSearch['parcels'],
            'placeSearchParcelsFields' => implode(', ', $placeSearch['parcelsFields']),
            'placeSearchAddresses' => $placeSearch['addresses'],
            'placeSearchAddressesFields' => implode(', ', $placeSearch['addressesFields']),
            'placeSearchCadastre' => $placeSearch['cadastre'] ? 'on' : 'off',
            'isochronesProvider' => $isochrones['provider'],
            'isochronesUrl' => $isochrones['url'],
            'quotaSize' => (string) ($import['quotaSize'] ?? '20'),
            'quotaLayers' => (string) ($import['quotaLayers'] ?? '20'),
        );
    }

    /**
     * Check and save the settings of the administration.
     *
     * @param array $data the form data: modules (bool by module), connectedOnly,
     *                    hiddenIn, groups and users by module, ai settings,
     *                    apiKey (empty to keep the current one), removeApiKey,
     *                    isochrones (provider, url, apiKey and removeApiKey),
     *                    view3dFolder, locationPlanParcels, locationPlanCrs,
     *                    placeSearch (parcels, parcelsFields, addresses,
     *                    addressesFields and cadastre),
     *                    quotaSize and quotaLayers
     *
     * @return string[] the errors, the settings are saved when there is none
     */
    public function save(array $data): array
    {
        $errors = array();
        $modules = array();
        $connectedOnly = array();
        $hiddenIn = array();
        $groups = array();
        $users = array();
        foreach (self::MODULES as $module) {
            $modules[$module] = !empty($data['modules'][$module]) ? 'on' : 'off';
            if (in_array($module, self::CONNECTED_ONLY_MODULES, true)) {
                $connectedOnly[$module] = !empty($data['connectedOnly'][$module]) ? 'on' : 'off';
            }
            $projects = self::parseProjectList($data['hiddenIn'][$module] ?? '');
            if ($projects === null) {
                $errors[] = $module.'Hidden';
            } else {
                $hiddenIn[$module] = implode(',', $projects);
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
        if (!array_key_exists($provider, \Lizmap\Ai\Assistant::PROVIDERS)) {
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
        if ($folder !== '' && (preg_match('/["\x00-\x1f]/', $folder) || (new ElevationData($folder))->info() === null)) {
            $errors[] = 'view3dFolder';
        }
        $locationPlan = array(
            'parcels' => trim((string) ($data['locationPlanParcels'] ?? '')),
            'crs' => strtoupper(trim((string) ($data['locationPlanCrs'] ?? ''))),
        );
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
        if ($errors) {
            return $errors;
        }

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
            'allowAnonymous' => !empty($data['allowAnonymous']) ? 'on' : 'off',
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
        $ini->setValues($modules, 'modules');
        $ini->setValues($connectedOnly, 'modulesConnectedOnly');
        $ini->setValues($hiddenIn, 'modulesHiddenIn');
        $ini->setValues($groups, 'modulesGroups');
        $ini->setValues($users, 'modulesUsers');
        $ini->setValues($ai, 'lizmapAi');
        $ini->setValues($isochrones, 'isochrones');
        $ini->setValue('folder', $folder, 'view3d');
        $ini->setValues($locationPlan, 'locationPlan');
        $ini->setValues($placeSearch, 'placeSearch');
        $ini->setValues(array('quotaSize' => $values['quotaSize'], 'quotaLayers' => $values['quotaLayers']), 'catalogImport');
        $ini->save();
        unset(self::$cache[$this->path]);

        return array();
    }
}
