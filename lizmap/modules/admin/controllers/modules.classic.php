<?php

/**
 * Lizmap administration: activation of the optional modules of the map
 * (data catalog, layer comparison, AI assistant) and settings of the AI
 * assistant.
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
use Lizmap\App\ModuleProjects;
use Lizmap\App\ModulesConfig;
use Lizmap\Documents\DocumentStore;

class modulesCtrl extends jController
{
    /** The modules with an example of their result, in www/assets/images/modules */
    protected const EXAMPLES = array('layerCompare', 'neighbours', 'isochrones', 'siteInfo', 'placeSearch', 'locationPlan', 'alerts', 'participation', 'stories', 'chartFilter', 'view3d', 'guidedTour', 'aiAssistant');

    /** The page where the content of a module is written, for the ones which have one */
    protected const PAGES = array('documents' => 'admin~documents:index', 'alerts' => 'view~alert:manage', 'participation' => 'view~participation:index', 'stories' => 'view~story:index');

    /** The modules with their own settings, in a section of the page of the modules */
    protected const SETTINGS = array('userFiles', 'placeSearch', 'locationPlan', 'view3d', 'isochrones', 'aiAssistant', 'documents');

    public $pluginParams = array(
        '*' => array('jacl2.right' => 'lizmap.admin.services.view'),
        'save' => array('jacl2.right' => 'lizmap.admin.services.update'),
    );

    /**
     * Display the settings.
     *
     * @return jResponseHtml
     */
    public function index()
    {
        jClasses::inc('admin~listModuleGroupDatasource');

        /** @var jResponseHtml $rep */
        $rep = $this->getResponse('html');
        $rep->addCSSLink(jApp::urlBasePath().'assets/css/guide.css');

        $config = new ModulesConfig();
        $projects = ModuleProjects::all();
        // Keep the form with its errors after a failed save
        $form = $this->param('errors') ? jForms::get('admin~modules') : null;
        if (!$form) {
            $form = jForms::create('admin~modules');
            foreach ($config->formValues(array_column(array_merge(array(), ...array_column($projects, 'projects')), 'id')) as $key => $value) {
                $form->setData($key, $value);
            }
        }
        $form->setData('apiKey', '');
        $form->setData('isochronesApiKey', '');

        $tpl = new jTpl();
        $groups = new listModuleGroupDatasource('');
        $rows = array();
        foreach (ModulesConfig::MODULES as $module) {
            $names = array_merge(
                array_map(array($groups, 'getLabel'), array_filter((array) $form->getData($module.'Groups'))),
                ModulesConfig::splitList($form->getData($module.'Users')),
            );
            $rows[] = array(
                'name' => $module,
                'label' => jLocale::get('admin~modules.'.$module.'.label'),
                'allowed' => implode(', ', $names),
                'connected' => !in_array($module, ModulesConfig::ALWAYS_CONNECTED_MODULES, true),
            );
        }
        $tpl->assign('projectsJson', json_encode($projects, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        // Until the first save, the modules are in every project, the new ones too
        $tpl->assign('projectsSaved', $config->projects('catalog') !== null);
        $tpl->assign('importRightsDiffer', $config->importRightsDiffer());
        $tpl->assign('documentCount', count((new DocumentStore(jApp::varPath('documents/')))->collections()));
        $tpl->assign('modules', $rows);
        $tpl->assign('hasIsochronesKey', $config->isochronesConfig()['apiKey'] !== '');
        $tpl->assign('form', $form);
        $tpl->assign('hasApiKey', $config->hasApiKey());
        // The models installed in Ollama, to choose one
        $models = (new Assistant($config->aiConfig()))->installedModels();
        $tpl->assign('isOllama', $models !== null || ($config->aiConfig()['provider'] ?? '') === 'ollama');
        $tpl->assign('models', $models ?? array());
        $tpl->assign('modelsJson', json_encode($models ?? array(), JSON_UNESCAPED_UNICODE));
        $tpl->assign('canUpdate', jAcl2::check('lizmap.admin.services.update'));
        $rep->body->assign('MAIN', $tpl->fetch('admin~modules'));
        $rep->body->assign('selectedMenuItem', 'lizmap_modules');

        return $rep;
    }

    /**
     * The guide of a module: what it gives, how to set it up, and the check of a map.
     *
     * Parameters: name (of the module), and map (repository/project) to check it.
     *
     * @return jResponseHtml
     */
    public function guide()
    {
        $config = new ModulesConfig();
        $current = (string) $this->param('name');
        if (!in_array($current, ModulesConfig::MODULES, true)) {
            $current = 'siteInfo';
        }

        $modules = array();
        foreach (ModulesConfig::MODULES as $module) {
            $missing = ModuleCheck::missingSettings($module, $config);
            $modules[$module] = array(
                'label' => jLocale::get('admin~modules.'.$module.'.label'),
                'state' => !$config->isEnabled($module) ? 'off' : ($missing ? 'incomplete' : 'on'),
                'missing' => array_map(static fn ($name) => jLocale::get('admin~modules_guide.missing.'.$name), $missing),
            );
        }

        $tpl = new jTpl();
        $tpl->assign('modules', $modules);
        $tpl->assign('current', $current);
        $tpl->assign('advices', ModuleCheck::optionalSettings($current, $config));
        $tpl->assign('withSettings', in_array($current, self::SETTINGS, true));
        $tpl->assign('example', in_array($current, self::EXAMPLES, true)
            ? jApp::urlBasePath().'assets/images/modules/'.$current.'.webp' : '');
        $tpl->assign('page', isset(self::PAGES[$current]) && ($current === 'documents' || $config->isEnabledFor($current, null, null, jAuth::isConnected()))
            ? jUrl::get(self::PAGES[$current]) : '');
        $this->assignCheck($tpl, $current, $config);

        /** @var jResponseHtml $rep */
        $rep = $this->getResponse('html');
        $rep->title = jLocale::get('admin~modules_guide.title');
        $rep->addCSSLink(jApp::urlBasePath().'assets/css/guide.css');
        $rep->body->assign('MAIN', $tpl->fetch('admin~modules_guide'));
        $rep->body->assign('selectedMenuItem', 'lizmap_modules');

        return $rep;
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
        if (!isset($maps[$map])) {
            return;
        }

        list($repository, $projectKey) = explode('/', $map, 2);
        $check = ModuleCheck::project($module, lizmap::getProject($repository.'~'.$projectKey), $config);
        foreach ($check['notes'] as &$note) {
            $note['text'] = jLocale::get('admin~modules_guide.note.'.$note['key'], array($note['value']));
        }
        $params = array('repository' => $repository, 'project' => $projectKey);
        $tpl->assign('check', $check);
        $tpl->assign('mapUrl', jUrl::get('view~map:index', $params));
        $tpl->assign('pageUrl', $module === 'siteInfo' && $config->isEnabledFor('siteInfo', $repository, $projectKey, jAuth::isConnected())
            ? jUrl::get('view~siteinfo:index', $params) : '');
    }

    /**
     * Save the settings.
     *
     * @return jResponseRedirect
     */
    public function save()
    {
        /** @var jResponseRedirect $rep */
        $rep = $this->getResponse('redirect');
        $rep->action = 'admin~modules:index';

        /** @var null|jFormsBase $form */
        $form = jForms::get('admin~modules');
        if (!$form || !$this->request->isPostMethod()) {
            return $rep;
        }
        // Checks the token of the form too
        $form->initFromRequest();
        if (!$form->check()) {
            $rep->params['errors'] = '1';

            return $rep;
        }

        $modules = array();
        $users = array();
        foreach (ModulesConfig::MODULES as $module) {
            $modules['modules'][$module] = $form->getData($module) === 'on';
            $modules['projects'][$module] = $form->getData($module.'Projects');
            $modules['connectedOnly'][$module] = in_array($module, ModulesConfig::ALWAYS_CONNECTED_MODULES, true) || $form->getData($module.'Connected') === 'on';
            $modules['groups'][$module] = array_filter((array) $form->getData($module.'Groups'));
            $modules['users'][$module] = $form->getData($module.'Users');
            $users = array_merge($users, ModulesConfig::splitList($modules['users'][$module]));
        }

        $errors = (new ModulesConfig())->save($modules + array(
            'provider' => $form->getData('provider'),
            'model' => $form->getData('model'),
            'searchModel' => $form->getData('searchModel'),
            'url' => $form->getData('url'),
            'apiKey' => $form->getData('apiKey'),
            'removeApiKey' => (bool) $form->getData('removeApiKey'),
            'sendStatistics' => $form->getData('sendStatistics') === 'on',
            'maxFeatures' => $form->getData('maxFeatures'),
            'sendFeatures' => $form->getData('sendFeatures') === 'on',
            'maxRows' => $form->getData('maxRows'),
            'contextLength' => $form->getData('contextLength'),
            'requestsPerHour' => $form->getData('requestsPerHour'),
            'simultaneousRequests' => $form->getData('simultaneousRequests'),
            'requestsPerDay' => $form->getData('requestsPerDay'),
            'view3dFolder' => $form->getData('view3dFolder'),
            'locationPlanParcels' => $form->getData('locationPlanParcels'),
            'locationPlanCrs' => $form->getData('locationPlanCrs'),
            'placeSearch' => array(
                'parcels' => $form->getData('placeSearchParcels'),
                'parcelsFields' => $form->getData('placeSearchParcelsFields'),
                'addresses' => $form->getData('placeSearchAddresses'),
                'addressesFields' => $form->getData('placeSearchAddressesFields'),
                'cadastre' => $form->getData('placeSearchCadastre') === 'on',
            ),
            'isochrones' => array(
                'provider' => $form->getData('isochronesProvider'),
                'url' => $form->getData('isochronesUrl'),
                'apiKey' => $form->getData('isochronesApiKey'),
                'removeApiKey' => (bool) $form->getData('isochronesRemoveApiKey'),
            ),
            'quotaSize' => $form->getData('quotaSize'),
            'quotaLayers' => $form->getData('quotaLayers'),
        ));
        if ($errors) {
            foreach ($errors as $control) {
                $form->setErrorOn($control, jLocale::get(in_array($control, array('view3dFolder', 'locationPlanCrs', 'placeSearchParcelsFields', 'placeSearchAddressesFields'), true) ? 'admin~modules.'.$control.'.invalid' : 'admin~modules.error.invalid'));
            }
            $rep->params['errors'] = '1';

            return $rep;
        }

        $form->setData('apiKey', '');
        $form->setData('isochronesApiKey', '');
        jForms::destroy('admin~modules');
        jMessage::add(jLocale::get('admin~modules.saved'));
        $nowhere = array_filter(ModulesConfig::MODULES, static function ($module) use ($modules) {
            return $modules['modules'][$module] && !ModulesConfig::splitList($modules['projects'][$module]);
        });
        if ($nowhere) {
            $labels = array_map(static fn ($module) => jLocale::get('admin~modules.'.$module.'.label'), $nowhere);
            jMessage::add(jLocale::get('admin~modules.projects.nowhere', array(implode(', ', $labels))), 'warning');
        }
        // Saved all the same: the data can come back, e.g. with a disk mounted again
        if (in_array('view3d', ModuleCheck::missingSettings('view3d', new ModulesConfig()), true) && trim((string) $form->getData('view3dFolder')) !== '') {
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
