<?php

/**
 * Lizmap administration: the optional modules of the maps, who can use them
 * and where, and a page by module with what to do, its settings and the check
 * of its maps.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

use Lizmap\Ai\Assistant;
use Lizmap\App\ModuleCheck;
use Lizmap\App\ModuleMaps;
use Lizmap\App\ModuleProjects;
use Lizmap\App\ModulesConfig;
use Lizmap\App\ModuleSteps;
use Lizmap\Import\SharedServices;
use Lizmap\LocationPlan\PlanSheet;
use Lizmap\LocationPlan\PlanStore;
use Lizmap\LocationPlan\SheetChoice;
use Lizmap\View3d\ElevationData;
use Lizmap\View3d\MapArea;

class modulesCtrl extends jController
{
    /** The modules with an example of their result, in www/assets/images/modules */
    protected const EXAMPLES = array('layerCompare', 'neighbours', 'isochrones', 'siteInfo', 'placeSearch', 'locationPlan', 'alerts', 'participation', 'stories', 'chartFilter', 'view3d', 'guidedTour', 'aiAssistant');

    /** The pages opened by the steps of the modules: the selector, the right needed and the anchor */
    protected const PAGES = array(
        'services' => array('admin~catalog_services:index', 'lizmap.admin.services.view', ''),
        'documents' => array('admin~documents:index', 'lizmap.admin.services.view', ''),
        'sender' => array('admin~config:modifyServices', 'lizmap.admin.services.update', '#jforms_admin_config_services_adminSenderEmail'),
        'repositories' => array('admin~maps:index', 'lizmap.admin.repositories.view', ''),
        'rights' => array('jacl2db_admin~groups:index', 'acl.group.view', ''),
    );

    /** The same for the pages which are only open when their module is enabled */
    protected const CONTENT_PAGES = array('alerts' => 'view~alert:manage', 'participation' => 'view~participation:index', 'stories' => 'view~story:index');

    public $pluginParams = array(
        '*' => array('jacl2.right' => 'lizmap.admin.services.view'),
        'save' => array('jacl2.right' => 'lizmap.admin.services.update'),
    );

    /**
     * Who can use each module, and in which projects.
     *
     * @return jResponseHtml
     */
    public function index()
    {
        $config = new ModulesConfig();
        $tpl = new jTpl();
        $rows = $this->modules($config);
        $tpl->assign('canUpdate', jAcl2::check('lizmap.admin.services.update'));
        $this->assignForm($tpl, null, $rows, $config);

        return $this->page('admin~modules', $tpl, jLocale::get('admin~modules.h1'));
    }

    /**
     * The page of a module: what it gives, what to do, its settings, and the check of its maps.
     *
     * Parameters: name (of the module), map (repository/project) to check it, or check=all
     * to check all the maps of the module.
     *
     * @return jResponseHtml
     */
    public function guide()
    {
        $config = new ModulesConfig();
        $current = $this->module() ?? 'siteInfo';
        $groups = $this->modules($config);

        $tpl = new jTpl();
        $tpl->assign('groups', $groups);
        $tpl->assign('current', $current);
        $label = jLocale::get('admin~modules.'.$current.'.label');
        $tpl->assign('label', $label);
        $tpl->assign('example', in_array($current, self::EXAMPLES, true)
            ? jApp::urlBasePath().'assets/images/modules/'.$current.'.webp' : '');
        $tpl->assign('steps', $this->steps($current, $config));
        $canUpdate = jAcl2::check('lizmap.admin.services.update');
        $tpl->assign('canUpdate', $canUpdate);
        if ($canUpdate) {
            $row = array();
            foreach ($groups as $group => $modules) {
                if (isset($modules[$current])) {
                    $row = array($group => array($current => $modules[$current]));
                }
            }
            $this->assignForm($tpl, $current, $row, $config);
            $this->assignSettings($tpl, $current, $config);
        }
        $tpl->assign('sharedServices', $current === 'catalog' ? (new SharedServices())->all() : null);
        $this->assignCheck($tpl, $current, $config);

        return $this->page('admin~modules_guide', $tpl, $label);
    }

    /**
     * @return null|string the module given in the parameters
     */
    protected function module()
    {
        $name = $this->param('name');

        return in_array($name, ModulesConfig::MODULES, true) ? $name : null;
    }

    /**
     * @param string $selector the template
     * @param jTpl   $tpl
     * @param string $title
     *
     * @return jResponseHtml
     */
    protected function page($selector, $tpl, $title)
    {
        /** @var jResponseHtml $rep */
        $rep = $this->getResponse('html');
        $rep->title = $title;
        $rep->addCSSLink(jApp::urlBasePath().'assets/css/guide.css');
        $rep->body->assign('MAIN', $tpl->fetch($selector));
        $rep->body->assign('selectedMenuItem', 'lizmap_modules');

        return $rep;
    }

    /**
     * The modules by group, with their state: on, off or incomplete.
     *
     * @return array<string, array<string, array{name: string, label: string, state: string, connected: bool}>>
     */
    protected function modules(ModulesConfig $config): array
    {
        $groups = array();
        foreach (ModuleSteps::GROUPS as $group => $modules) {
            foreach ($modules as $module) {
                $state = 'off';
                if ($config->isEnabled($module)) {
                    $state = ModuleCheck::missingSettings($module, $config) ? 'incomplete' : 'on';
                }
                $groups[$group][$module] = array(
                    'name' => $module,
                    'label' => jLocale::get('admin~modules.'.$module.'.label'),
                    'state' => $state,
                    'connected' => !in_array($module, ModulesConfig::ALWAYS_CONNECTED_MODULES, true),
                );
            }
        }

        return $groups;
    }

    /**
     * What to do for a module, with the links to do it.
     *
     * @param string $module
     *
     * @return list<array{place: string, text: string, how: string, state: string, url: string, button: string}>
     */
    protected function steps($module, ModulesConfig $config): array
    {
        $missing = ModuleCheck::missingSettings($module, $config);
        $optional = ModuleCheck::optionalSettings($module, $config);
        $steps = array();
        foreach (ModuleSteps::withTexts($module, jLocale::get('admin~modules_guide.'.$module.'.steps'), jLocale::get('admin~modules_guide.step.enable')) as $step) {
            list($url, $button) = $this->stepLink($module, $step['target'], $config);
            $steps[] = array(
                'place' => $step['place'],
                'text' => $step['text'],
                'how' => $step['how'],
                'state' => ModuleSteps::state($step['rule'], $config->isEnabled($module), $missing, $optional),
                'url' => $url,
                'button' => $button,
            );
        }

        return $steps;
    }

    /**
     * The link of a step, when the user can open it.
     *
     * @param string $module
     * @param string $target the second item of a step of ModuleSteps
     *
     * @return array{string, string} the URL, empty without link, and the text of the button: set, choose, open or check
     */
    protected function stepLink($module, $target, ModulesConfig $config): array
    {
        $nothing = array('', '');
        list($kind, $name) = explode(':', $target, 2) + array('', '');
        $canUpdate = jAcl2::check('lizmap.admin.services.update');
        if ($kind === 'setting') {
            // The layers are chosen in a list, over the fields of the form
            return $canUpdate ? array(isset(ModuleMaps::KEYS[$module]) ? '#options' : '#jforms_admin_modules_'.$name, 'set') : $nothing;
        }
        if ($kind === 'access') {
            return $canUpdate ? array('#access', 'choose') : $nothing;
        }
        if (in_array($kind, array('prepare', 'maps'), true)) {
            return $canUpdate ? array('#view3d-'.$kind, 'open') : $nothing;
        }
        if ($kind === 'check') {
            return array(jUrl::get('admin~modules:guide', array('name' => $module, 'check' => 'all')).'#check', 'check');
        }
        if ($kind === 'module') {
            return array(jUrl::get('admin~modules:guide', array('name' => $name)), 'open');
        }
        if (isset(self::CONTENT_PAGES[$kind])) {
            return $config->isEnabledFor($kind, null, null, jAuth::isConnected()) ? array(jUrl::get(self::CONTENT_PAGES[$kind]), 'open') : $nothing;
        }
        if (isset(self::PAGES[$kind]) && jAcl2::check(self::PAGES[$kind][1])) {
            return array(jUrl::get(self::PAGES[$kind][0]).self::PAGES[$kind][2], 'open');
        }

        return $nothing;
    }

    /**
     * The form of every module, or of a single one with its settings.
     *
     * @param jTpl        $tpl
     * @param null|string $module null for who can use each module
     * @param array       $rows   from modules(), the modules of the form
     */
    protected function assignForm($tpl, $module, array $rows, ModulesConfig $config): void
    {
        jClasses::inc('admin~listModuleGroupDatasource');
        $projects = ModuleProjects::all();
        // Keep the form with its errors after a failed save
        $id = $module ?? jForms::DEFAULT_ID;
        $form = $this->param('errors') ? jForms::get('admin~modules', $id) : null;
        if (!$form) {
            $form = jForms::create('admin~modules', $id);
            foreach ($config->formValues($this->projectIds($projects)) as $key => $value) {
                $form->setData($key, $value);
            }
        }
        // The other modules are not sent nor saved
        $controls = ModulesConfig::controls($module);
        foreach ($form->getControls() as $name => $control) {
            $form->deactivate($name, $name !== '_submit' && !in_array($name, $controls, true));
        }
        foreach (array('apiKey', 'isochronesApiKey') as $key) {
            $form->setData($key, '');
        }

        $groups = new listModuleGroupDatasource('');
        $isUnsaved = false;
        foreach ($rows as &$modules) {
            foreach ($modules as $name => &$row) {
                $row['allowed'] = implode(', ', array_merge(
                    array_map(array($groups, 'getLabel'), array_filter((array) $form->getData($name.'Groups'))),
                    ModulesConfig::splitList($form->getData($name.'Users')),
                ));
                $isUnsaved = $isUnsaved || $config->projects($name) === null;
            }
        }
        $tpl->assign('form', $form);
        $tpl->assign('single', $module !== null);
        $tpl->assign('rows', $rows);
        $tpl->assign('projectsJson', json_encode($projects, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        // Until the first save, the modules are in every project, the new ones too
        $tpl->assign('projectsSaved', !$isUnsaved);
        $tpl->assign('importRightsDiffer', in_array('userFiles', $controls, true) && $config->importRightsDiffer());
    }

    /**
     * What the settings of a module show besides the form.
     *
     * @param jTpl   $tpl
     * @param string $module
     */
    protected function assignSettings($tpl, $module, ModulesConfig $config): void
    {
        $tpl->assign('withSettings', isset(ModulesConfig::SETTINGS[$module]));
        if ($module === 'isochrones') {
            $tpl->assign('hasIsochronesKey', $config->isochronesConfig()['apiKey'] !== '');
        }
        if (isset(ModuleMaps::KEYS[$module])) {
            $tpl->assign('layersJson', json_encode($this->layersOptions($module, $config), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        }
        if ($module === 'view3d') {
            $tpl->assign('elevation', array_map(static fn ($folder) => (new ElevationData($folder))->diagnosis(), $config->view3dFolders()));
            $tpl->assign('covered', $this->coveredMaps($config));
            $tpl->assign('script', realpath(jApp::appPath('scripts/view3d-prepare.py')));
        }
        if ($module === 'locationPlan') {
            $tpl->assign('sheetsJson', json_encode($this->sheetsOptions(), JSON_UNESCAPED_UNICODE));
            $tpl->assign('modelsUrl', jApp::urlBasePath().'assets/location-plans/');
            $tpl->assign('register', PlanStore::ofSite()->state());
            $tpl->assign('serverTime', date(jLocale::get('view~locationplan.date.format')));
            $tpl->assign('timezone', date_default_timezone_get());
        }
        if ($module === 'aiAssistant') {
            $tpl->assign('hasApiKey', $config->hasApiKey());
            // The models installed in Ollama, to choose one
            $models = (new Assistant($config->aiConfig()))->installedModels();
            $tpl->assign('isOllama', $models !== null || ($config->aiConfig()['provider'] ?? '') === 'ollama');
            $tpl->assign('models', $models ?? array());
            $tpl->assign('modelsJson', json_encode($models ?? array(), JSON_UNESCAPED_UNICODE));
        }
    }

    /**
     * What the choice of the layers and of the fields needs, see modules_layers.tpl.
     *
     * @param string $module a module of ModuleMaps::KEYS
     */
    protected function layersOptions($module, ModulesConfig $config): array
    {
        $titles = ModuleProjects::titles();
        // The maps of the module, all of them until they are chosen
        $maps = array_filter($titles, static fn ($map) => $config->isInProject($module, ...explode('/', $map, 2)), ARRAY_FILTER_USE_KEY) ?: $titles;
        $texts = array();
        foreach (array('map', 'only', 'onlyOn', 'onlyOff', 'absent', 'own', 'none', 'inherited', 'suggested', 'fields', 'example', 'personal', 'personalChosen', 'nofield', 'gone',
            'try', 'found', 'nothing', 'loading', 'failed', 'reason.postgres', 'reason.table', 'reason.wfs', 'reason.fields', 'reason.polygon') as $key) {
            $texts[$key] = jLocale::get('admin~modules.layers.'.$key);
        }
        $kinds = array();
        if ($module === 'locationPlan') {
            $inherited = array('' => $config->placeSearchConfig()['parcels']);
            foreach (array_keys($config->maps()) as $map) {
                $inherited[$map] = $config->placeSearchConfig($map)['parcels'];
            }
            $kinds[] = array(
                'kind' => 'planParcels', 'key' => 'planParcels', 'layer' => 'locationPlanParcels', 'fields' => null,
                'label' => jLocale::get('admin~modules.locationPlanParcels.label'),
                // The layer of the search box is used when none is chosen here
                'inherited' => $inherited,
            );
        } else {
            foreach (array('parcels' => 'placeSearchParcels', 'addresses' => 'placeSearchAddresses') as $kind => $control) {
                $kinds[] = array(
                    'kind' => $kind, 'key' => $kind, 'layer' => $control, 'fields' => $control.'Fields',
                    'label' => jLocale::get('admin~modules.'.$control.'.label'),
                    'example' => jLocale::get('admin~modules.layers.try.'.$kind),
                    'notsearched' => jLocale::get('admin~modules.layers.notsearched.'.$kind),
                );
            }
        }

        return array(
            'control' => $module.'Maps',
            'kinds' => $kinds,
            'maps' => array_map(static fn ($id, $title) => array('id' => $id, 'title' => $title), array_keys($maps), $maps),
            'texts' => $texts,
            'layersUrl' => jUrl::get('admin~module_layers:index'),
            'fieldsUrl' => jUrl::get('admin~module_layers:fields'),
            'searchUrl' => jUrl::get('admin~module_layers:search'),
        );
    }

    /**
     * The maps covered by the elevation data.
     *
     * @return list<array{id: string, title: string, given: bool}> given: is the module given to the map
     */
    protected function coveredMaps(ModulesConfig $config): array
    {
        $maps = array();
        if (in_array('view3d', ModuleCheck::missingSettings('view3d', $config), true)) {
            return $maps;
        }
        foreach (ModuleProjects::titles() as $id => $title) {
            list($repository, $projectKey) = explode('/', $id, 2);

            try {
                $isCovered = MapArea::data($config->view3dFolders(), lizmap::getProject($repository.'~'.$projectKey)) !== null;
            } catch (Exception $e) {
                $isCovered = false;
            }
            if ($isCovered) {
                $maps[] = array('id' => $id, 'title' => $title, 'given' => $config->isInProject('view3d', $repository, $projectKey));
            }
        }

        return $maps;
    }

    /**
     * Why the folders typed cannot be used.
     *
     * @param string $folders one by line
     */
    protected function folderError($folders): string
    {
        $errors = array();
        foreach (array_filter(array_map('trim', explode("\n", $folders)), 'strlen') as $folder) {
            $problem = (new ElevationData($folder))->problem();
            if ($problem !== '') {
                $errors[] = $folder.': '.jLocale::get('admin~modules.view3d.problem.'.$problem);
            }
        }

        return implode(' ', $errors) ?: jLocale::get('admin~modules.error.invalid');
    }

    /**
     * What the choice of the sheets of the location plans needs, see modules_sheets.tpl.
     */
    protected function sheetsOptions(): array
    {
        $texts = array();
        foreach (array('scale', 'theme', 'locked', 'notheme', 'missing', 'complete', 'sheetTitle', 'up', 'down', 'max', 'empty', 'nolayout', 'failed', 'reason.map', 'reason.plugin',
            'testing', 'printing', 'testDone', 'testFailed', 'testFailed.place', 'testFailed.sheet', 'testFailed.large', 'testFailed.limit', 'testApplicant', 'testPurpose') as $key) {
            $texts[$key] = jLocale::get('admin~modules.sheets.'.$key);
        }

        return array(
            'texts' => $texts,
            'labels' => SheetChoice::LABELS,
            'max' => PlanSheet::MAX_SHEETS,
            'urls' => array(
                'sheets' => jUrl::get('admin~location_plan:sheets'),
                'start' => jUrl::get('lizmap~locationplan:start'),
                'sheet' => jUrl::get('lizmap~locationplan:sheet'),
                'document' => jUrl::get('lizmap~locationplan:document'),
            ),
        );
    }

    /**
     * @param array $projects from ModuleProjects::all()
     *
     * @return string[] repository/project
     */
    protected function projectIds(array $projects): array
    {
        return array_column(array_merge(array(), ...array_column($projects, 'projects')), 'id');
    }

    /**
     * The check of a map in the guide.
     *
     * @param jTpl          $tpl
     * @param string        $module
     * @param ModulesConfig $config
     */
    protected function assignCheck($tpl, $module, $config)
    {
        $withCheck = in_array($module, ModuleCheck::MODULES, true);
        $map = $withCheck && is_string($this->param('map')) ? $this->param('map') : '';
        $maps = $withCheck ? ModuleProjects::titles() : array();
        $tpl->assign('withCheck', $withCheck);
        $tpl->assign('maps', $maps);
        $tpl->assign('map', $map);
        $tpl->assign('check', null);
        $tpl->assign('checks', $withCheck && $this->param('check') === 'all' ? $this->checkAll($module, $maps, $config) : null);
        if (!isset($maps[$map])) {
            return;
        }

        list($repository, $projectKey) = explode('/', $map, 2);
        $check = ModuleCheck::project($module, lizmap::getProject($repository.'~'.$projectKey), $config);
        foreach ($check['notes'] as &$note) {
            $note['text'] = $this->noteText($note);
        }
        $params = array('repository' => $repository, 'project' => $projectKey);
        $tpl->assign('check', $check);
        $tpl->assign('mapUrl', jUrl::get('view~map:index', $params));
        $tpl->assign('pageUrl', $module === 'siteInfo' && $config->isEnabledFor('siteInfo', $repository, $projectKey, jAuth::isConnected())
            ? jUrl::get('view~siteinfo:index', $params) : '');
    }

    /**
     * @param array{status: string, key: string, value: string} $note from ModuleCheck::project()
     */
    protected function noteText(array $note): string
    {
        return jLocale::get('admin~modules_guide.note.'.$note['key'], array($note['value']));
    }

    /**
     * Check all the maps of a module.
     *
     * @param string                $module
     * @param array<string, string> $maps   the maps the user can see, from ModuleProjects::titles()
     *
     * @return list<array{title: string, status: string, text: string, url: string}>
     */
    protected function checkAll($module, array $maps, ModulesConfig $config): array
    {
        $rows = array();
        foreach ($config->projects($module) ?? array_keys($maps) as $map) {
            list($repository, $projectKey) = explode('/', $map, 2);
            if (!$config->isInProject($module, $repository, $projectKey)) {
                continue;
            }
            if (!isset($maps[$map])) {
                $rows[] = array('title' => $map, 'status' => ModuleCheck::ERROR, 'text' => jLocale::get('admin~modules_guide.check.denied'), 'url' => '');

                continue;
            }
            $summary = ModuleCheck::summary(ModuleCheck::project($module, lizmap::getProject($repository.'~'.$projectKey), $config));
            $text = $summary['note'] ? $this->noteText($summary['note']) : '';
            if ($text === '' && $summary['layers']) {
                $text = jLocale::get('admin~modules_guide.check.ready', array($summary['ready'], $summary['layers']));
            }
            $rows[] = array(
                'title' => $maps[$map],
                'status' => $summary['status'],
                'text' => $text,
                'url' => jUrl::get('admin~modules:guide', array('name' => $module, 'map' => $map)).'#check',
            );
        }

        return $rows;
    }

    /**
     * Save who can use the modules or, with the parameter name, a module and its settings.
     *
     * @return jResponseRedirect
     */
    public function save()
    {
        /** @var jResponseRedirect $rep */
        $rep = $this->getResponse('redirect');
        $module = $this->module();
        $rep->action = $module === null ? 'admin~modules:index' : 'admin~modules:guide';
        if ($module !== null) {
            $rep->params['name'] = $module;
        }
        $id = $module ?? jForms::DEFAULT_ID;

        /** @var null|jFormsBase $form */
        $form = jForms::get('admin~modules', $id);
        if (!$form || !$this->request->isPostMethod()) {
            return $rep;
        }
        // Checks the token of the form too
        $form->initFromRequest();
        if (!$form->check()) {
            $rep->params['errors'] = '1';

            return $rep;
        }

        $config = new ModulesConfig();
        $controls = ModulesConfig::controls($module);
        // The rest as it is now: it can have been saved since the form was opened
        $saved = $config->formValues($this->projectIds(ModuleProjects::all()));
        $get = static function ($control) use ($form, $controls, $saved) {
            return in_array($control, $controls, true) ? $form->getData($control) : ($saved[$control] ?? null);
        };
        $modules = array();
        $users = array();
        foreach (ModulesConfig::MODULES as $name) {
            $modules['modules'][$name] = $get($name) === 'on';
            $modules['projects'][$name] = $get($name.'Projects');
            $modules['connectedOnly'][$name] = in_array($name, ModulesConfig::ALWAYS_CONNECTED_MODULES, true) || $get($name.'Connected') === 'on';
            $modules['groups'][$name] = array_filter((array) $get($name.'Groups'));
            $modules['users'][$name] = $get($name.'Users');
            if (in_array($name, $controls, true)) {
                $users = array_merge($users, ModulesConfig::splitList($modules['users'][$name]));
            }
        }

        $errors = $config->save($modules + array(
            'provider' => $get('provider'),
            'model' => $get('model'),
            'searchModel' => $get('searchModel'),
            'url' => $get('url'),
            'apiKey' => $get('apiKey'),
            'removeApiKey' => (bool) $get('removeApiKey'),
            'sendStatistics' => $get('sendStatistics') === 'on',
            'maxFeatures' => $get('maxFeatures'),
            'sendFeatures' => $get('sendFeatures') === 'on',
            'maxRows' => $get('maxRows'),
            'contextLength' => $get('contextLength'),
            'requestsPerHour' => $get('requestsPerHour'),
            'simultaneousRequests' => $get('simultaneousRequests'),
            'requestsPerDay' => $get('requestsPerDay'),
            'view3dFolder' => $get('view3dFolder'),
            'view3dOtherFolders' => $get('view3dOtherFolders'),
            'locationPlanParcels' => $get('locationPlanParcels'),
            'locationPlanOrganisation' => $get('locationPlanOrganisation'),
            'locationPlanNotice' => $get('locationPlanNotice'),
            'locationPlanCrs' => $get('locationPlanCrs'),
            'maps' => array('placeSearch' => $get('placeSearchMaps'), 'locationPlan' => $get('locationPlanMaps')),
            'placeSearch' => array(
                'parcels' => $get('placeSearchParcels'),
                'parcelsFields' => $get('placeSearchParcelsFields'),
                'addresses' => $get('placeSearchAddresses'),
                'addressesFields' => $get('placeSearchAddressesFields'),
                'cadastre' => $get('placeSearchCadastre') === 'on',
            ),
            'isochrones' => array(
                'provider' => $get('isochronesProvider'),
                'url' => $get('isochronesUrl'),
                'apiKey' => $get('isochronesApiKey'),
                'removeApiKey' => (bool) $get('isochronesRemoveApiKey'),
            ),
            'quotaSize' => $get('quotaSize'),
            'quotaLayers' => $get('quotaLayers'),
        ), $controls);
        if ($errors) {
            foreach ($errors as $control) {
                if (in_array($control, array('view3dFolder', 'view3dOtherFolders'), true)) {
                    $form->setErrorOn($control, $this->folderError((string) $form->getData($control)));

                    continue;
                }
                $form->setErrorOn($control, jLocale::get(in_array($control, array('locationPlanCrs', 'placeSearchParcelsFields', 'placeSearchAddressesFields'), true) ? 'admin~modules.'.$control.'.invalid' : 'admin~modules.error.invalid'));
            }
            $rep->params['errors'] = '1';

            return $rep;
        }

        $form->setData('apiKey', '');
        $form->setData('isochronesApiKey', '');
        jForms::destroy('admin~modules', $id);
        jMessage::add($module === null ? jLocale::get('admin~modules.saved')
            : jLocale::get('admin~modules_guide.saved', array(jLocale::get('admin~modules.'.$module.'.label'))));
        $nowhere = array_filter(ModulesConfig::MODULES, static function ($name) use ($modules, $controls) {
            return in_array($name, $controls, true) && $modules['modules'][$name] && !ModulesConfig::splitList($modules['projects'][$name]);
        });
        if ($nowhere) {
            $labels = array_map(static fn ($name) => jLocale::get('admin~modules.'.$name.'.label'), $nowhere);
            jMessage::add(jLocale::get('admin~modules.projects.nowhere', array(implode(', ', $labels))), 'warning');
        }
        // Saved all the same: the data can come back, e.g. with a disk mounted again
        if ($module === 'view3d' && array_filter($config->view3dFolders(), static fn ($folder) => (new ElevationData($folder))->info() === null)) {
            jMessage::add(jLocale::get('admin~modules.view3dFolder.unreadable'), 'warning');
        }
        // Saved all the same: with LDAP or SAML, a user is created at the first connection
        $unknown = array_filter(array_unique($users), static function ($login) {
            /** @var null|false|object $user */
            $user = jAuth::getUser($login);

            return !$user;
        });
        if ($unknown) {
            jMessage::add(jLocale::get('admin~modules.users.unknown', array(implode(', ', $unknown))), 'warning');
        }

        return $rep;
    }
}
