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

use Lizmap\App\ModulesConfig;

class modulesCtrl extends jController
{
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

        $config = new ModulesConfig();
        // Keep the form with its errors after a failed save
        $form = $this->param('errors') ? jForms::get('admin~modules') : null;
        if (!$form) {
            $form = jForms::create('admin~modules');
            foreach ($config->formValues() as $key => $value) {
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
                'allowed' => implode(', ', $names),
                'connected' => in_array($module, ModulesConfig::CONNECTED_ONLY_MODULES, true),
            );
        }
        $tpl->assign('modules', $rows);
        $tpl->assign('hasIsochronesKey', $config->isochronesConfig()['apiKey'] !== '');
        $tpl->assign('form', $form);
        $tpl->assign('hasApiKey', $config->hasApiKey());
        // The models installed in Ollama, to choose one
        $models = (new \Lizmap\Ai\Assistant($config->aiConfig()))->installedModels();
        $tpl->assign('isOllama', $models !== null || ($config->aiConfig()['provider'] ?? '') === 'ollama');
        $tpl->assign('models', $models ?? array());
        $tpl->assign('modelsJson', json_encode($models ?? array(), JSON_UNESCAPED_UNICODE));
        $tpl->assign('canUpdate', jAcl2::check('lizmap.admin.services.update'));
        $rep->body->assign('MAIN', $tpl->fetch('admin~modules'));
        $rep->body->assign('selectedMenuItem', 'lizmap_modules');

        return $rep;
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
            $modules['hiddenIn'][$module] = $form->getData($module.'Hidden');
            $modules['groups'][$module] = array_filter((array) $form->getData($module.'Groups'));
            $modules['users'][$module] = $form->getData($module.'Users');
            $users = array_merge($users, ModulesConfig::splitList($modules['users'][$module]));
        }
        foreach (ModulesConfig::CONNECTED_ONLY_MODULES as $module) {
            $modules['connectedOnly'][$module] = $form->getData($module.'Connected') === 'on';
        }

        $errors = (new ModulesConfig())->save($modules + array(
            'provider' => $form->getData('provider'),
            'model' => $form->getData('model'),
            'searchModel' => $form->getData('searchModel'),
            'url' => $form->getData('url'),
            'apiKey' => $form->getData('apiKey'),
            'removeApiKey' => (bool) $form->getData('removeApiKey'),
            'allowAnonymous' => $form->getData('allowAnonymous') === 'on',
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
