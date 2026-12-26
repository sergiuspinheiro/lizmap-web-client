<?php

/**
 * "What applies here?": a simple page to choose a place and read which layers of a map cover it.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

use Lizmap\Alerts\AlertStore;
use Lizmap\App\ModulesConfig;
use Lizmap\Request\SiteInfo;

class siteinfoCtrl extends jController
{
    /** The texts used by the script of the page */
    protected const TEXTS = array(
        'search.none', 'search.choose', 'search.error', 'locate.error', 'loading', 'place', 'applies',
        'nothing', 'absent', 'unchecked', 'unchecked.help', 'more', 'link', 'truncated', 'error',
        'error.limit', 'nolayer',
    );

    /**
     * Parameters: repository, project.
     *
     * @return jResponseHtml|jResponseRedirect
     */
    public function index()
    {
        /** @var jResponseRedirect $redirect */
        $redirect = $this->getResponse('redirect');
        $redirect->action = 'view~default:index';

        $repository = (string) $this->param('repository');
        $projectKey = (string) $this->param('project');
        $project = null;
        if ($repository !== '' && $projectKey !== '') {
            try {
                $project = lizmap::getProject($repository.'~'.$projectKey);
            } catch (Exception $e) {
                $project = null;
            }
        }
        if (!$project || !$project->checkAcl()) {
            jMessage::add(jLocale::get('view~default.repository.access.denied'), 'error');
            if (!jAuth::isConnected()) {
                $redirect->action = 'jcommunity~login:index';
            }

            return $redirect;
        }
        if ($project->getBooleanOption('hideProject') || $project->needsUpdateError()
            || !(new ModulesConfig())->isEnabledFor('siteInfo', $repository, $projectKey, jAuth::isConnected())) {
            jMessage::add(jLocale::get('view~default.siteinfo.disabled'), 'error');

            return $redirect;
        }

        $searches = SiteInfo::searches($project->getUpdatedConfig()->options);

        $params = array('repository' => $repository, 'project' => $projectKey);
        $texts = array();
        foreach (self::TEXTS as $key) {
            $texts[$key] = jLocale::get('view~default.siteinfo.'.$key);
        }

        $alertUrl = '';
        if (AlertStore::isVisible() && AlertStore::isOpen()) {
            $alertUrl = jUrl::get('view~alert:index');
            $texts['alert'] = jLocale::get('view~default.siteinfo.alert');
        }

        /** @var simpleHtmlResponse $rep */
        $rep = $this->getResponse('htmlsimple');
        $title = strip_tags($project->getTitle());
        $rep->title = jLocale::get('view~default.siteinfo.title').' - '.$title;
        $rep->addHeadContent('<meta name="viewport" content="width=device-width, initial-scale=1">');
        $bp = jApp::urlBasePath();
        $rep->addCSSLink($bp.'assets/css/siteinfo.css');
        $rep->addJSLink($bp.'assets/js/siteinfo.js', array('defer' => ''));
        $rep->addJsVariable('siteInfo', array(
            'url' => jUrl::get('lizmap~siteinfo:index'),
            'alertUrl' => $alertUrl,
            'params' => $params,
            'searches' => $searches,
            'bbox' => $project->getBbox(),
            'proj' => $project->getProj(),
            'texts' => $texts,
        ));

        $tpl = new jTpl();
        $tpl->assign('title', $title);
        $tpl->assign('withSearch', count($searches) > 0);
        $tpl->assign('embedUrl', jUrl::get('view~embed:index', $params));
        $tpl->assign('mapUrl', jUrl::get('view~map:index', $params));
        // For the administrators: which layers are checked, and what the other ones need
        $tpl->assign('guideUrl', jAcl2::check('lizmap.admin.services.view')
            ? jUrl::get('admin~modules:guide', array('name' => 'siteInfo', 'map' => $repository.'/'.$projectKey)) : '');
        $rep->body->assign('MAIN', $tpl->fetch('view~siteinfo'));

        return $rep;
    }
}
