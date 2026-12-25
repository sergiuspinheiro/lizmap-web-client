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

        $errors = (new ModulesConfig())->save(array(
            'modules' => array(
                'catalog' => $form->getData('catalog') === 'on',
                'layerCompare' => $form->getData('layerCompare') === 'on',
                'overlay' => $form->getData('overlay') === 'on',
                'neighbours' => $form->getData('neighbours') === 'on',
                'isochrones' => $form->getData('isochrones') === 'on',
                'siteInfo' => $form->getData('siteInfo') === 'on',
                'alerts' => $form->getData('alerts') === 'on',
                'participation' => $form->getData('participation') === 'on',
                'stories' => $form->getData('stories') === 'on',
                'chartFilter' => $form->getData('chartFilter') === 'on',
                'viewSharing' => $form->getData('viewSharing') === 'on',
                'guidedTour' => $form->getData('guidedTour') === 'on',
                'aiAssistant' => $form->getData('aiAssistant') === 'on',
            ),
            'connectedOnly' => array(
                'catalog' => $form->getData('catalogConnected') === 'on',
                'layerCompare' => $form->getData('layerCompareConnected') === 'on',
                'overlay' => $form->getData('overlayConnected') === 'on',
                'neighbours' => $form->getData('neighboursConnected') === 'on',
                'isochrones' => $form->getData('isochronesConnected') === 'on',
                'siteInfo' => $form->getData('siteInfoConnected') === 'on',
                'alerts' => $form->getData('alertsConnected') === 'on',
                'participation' => $form->getData('participationConnected') === 'on',
                'stories' => $form->getData('storiesConnected') === 'on',
                'chartFilter' => $form->getData('chartFilterConnected') === 'on',
                'guidedTour' => $form->getData('guidedTourConnected') === 'on',
            ),
            'hiddenIn' => array(
                'catalog' => $form->getData('catalogHidden'),
                'layerCompare' => $form->getData('layerCompareHidden'),
                'overlay' => $form->getData('overlayHidden'),
                'neighbours' => $form->getData('neighboursHidden'),
                'isochrones' => $form->getData('isochronesHidden'),
                'siteInfo' => $form->getData('siteInfoHidden'),
                'alerts' => $form->getData('alertsHidden'),
                'participation' => $form->getData('participationHidden'),
                'stories' => $form->getData('storiesHidden'),
                'chartFilter' => $form->getData('chartFilterHidden'),
                'viewSharing' => $form->getData('viewSharingHidden'),
                'guidedTour' => $form->getData('guidedTourHidden'),
                'aiAssistant' => $form->getData('aiAssistantHidden'),
            ),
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
                $form->setErrorOn($control, jLocale::get('admin~modules.error.invalid'));
            }
            $rep->params['errors'] = '1';

            return $rep;
        }

        $form->setData('apiKey', '');
        $form->setData('isochronesApiKey', '');
        jForms::destroy('admin~modules');
        jMessage::add(jLocale::get('admin~modules.saved'));

        return $rep;
    }
}
