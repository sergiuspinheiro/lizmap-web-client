<?php

/**
 * Alerts by email: page to subscribe, page of a subscription, and management.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

use Lizmap\Alerts\AlertStore;
use Lizmap\Alerts\Subscription;
use Lizmap\App\SameOrigin;
use Lizmap\Request\SiteInfo;

class alertCtrl extends jController
{
    /** The texts used by the script of the page */
    protected const TEXTS = array(
        'siteinfo.search.none', 'siteinfo.search.choose', 'siteinfo.search.error', 'siteinfo.locate.error', 'siteinfo.place',
        'alerts.noplace', 'alerts.nosource', 'alerts.sending', 'alerts.sent', 'alerts.invalid', 'alerts.limit', 'alerts.error',
    );

    /** Maximum length of the text about the personal data */
    protected const MAX_PRIVACY = 5000;

    /**
     * The page to subscribe.
     *
     * @return jResponseHtml|jResponseRedirect
     */
    public function index()
    {
        if (!AlertStore::isVisible() || !AlertStore::isOpen()) {
            return $this->refuse('view~default.alerts.closed');
        }
        $sources = AlertStore::availableSources();
        // The map only helps to choose the place: the one of the first theme
        $project = AlertStore::project($sources[0]->repository, $sources[0]->project);
        $params = array('repository' => $sources[0]->repository, 'project' => $sources[0]->project);
        $searches = SiteInfo::searches($project->getUpdatedConfig()->options);

        $texts = array();
        foreach (self::TEXTS as $key) {
            $texts[preg_replace('/^(siteinfo|alerts)\./', '', $key)] = jLocale::get('view~default.'.$key);
        }
        $rep = $this->page(jLocale::get('view~default.alerts.title'));
        $rep->addJSLink(jApp::urlBasePath().'assets/js/alert.js', array('defer' => ''));
        $rep->addJsVariable('lizmapAlert', array(
            'url' => jUrl::get('lizmap~alert:subscribe'),
            'params' => $params,
            'searches' => $searches,
            'bbox' => $project->getBbox(),
            'proj' => $project->getProj(),
            'texts' => $texts,
        ));

        $tpl = new jTpl();
        $tpl->assign('sources', $sources);
        $tpl->assign('withSearch', count($searches) > 0);
        $tpl->assign('embedUrl', jUrl::get('view~embed:index', $params));
        $tpl->assign('radiuses', $this->radiuses());
        $tpl->assign('defaultRadius', Subscription::DEFAULT_RADIUS);
        $tpl->assign('privacy', $this->paragraphs(AlertStore::setting('privacy')));
        $tpl->assign('canManage', AlertStore::canManage());
        $rep->body->assign('MAIN', $tpl->fetch('view~alert'));

        return $rep;
    }

    /**
     * The page of a subscription, opened from the emails: confirm it or delete it.
     *
     * Nothing changes with a GET request: the mail servers open the links to check them.
     * Parameters: token, and with POST: do (confirm or delete).
     *
     * @return jResponseHtml
     */
    public function subscription()
    {
        AlertStore::ensureInstalled();
        $token = $this->param('token');
        $message = '';
        if ($this->request->isPostMethod()) {
            // List-Unsubscribe is sent by the mail services (RFC 8058)
            if ($this->param('do') === 'delete' || $this->param('List-Unsubscribe') === 'One-Click') {
                AlertStore::unsubscribe($token);
                $message = jLocale::get('view~default.alerts.deleted');
            } elseif ($this->param('do') === 'confirm' && AlertStore::subscription($token)) {
                AlertStore::confirm($token);
                $message = jLocale::get('view~default.alerts.confirmed');
            }
        }
        $subscription = AlertStore::subscription($token);

        $rep = $this->page(jLocale::get('view~default.alerts.title'));
        $rep->addHeadContent('<meta name="robots" content="noindex">');
        // The address of the page gives access to the subscription
        $rep->addHeadContent('<meta name="referrer" content="no-referrer">');
        $rep->addHttpHeader('Cache-Control', 'no-store');
        $tpl = new jTpl();
        $tpl->assign('message', $message);
        $tpl->assign('subscription', $subscription);
        if ($subscription) {
            $ids = explode(',', $subscription->sources);
            $labels = array();
            foreach (AlertStore::sources() as $source) {
                if (in_array((string) $source->id, $ids, true)) {
                    $labels[] = $source->label;
                }
            }
            $tpl->assign('labels', $labels);
            $tpl->assign('expires', substr($subscription->expires, 0, 10));
        }
        $rep->body->assign('MAIN', $tpl->fetch('view~alert_subscription'));

        return $rep;
    }

    /**
     * The management: layers watched and text about the personal data.
     *
     * Parameters: map (repository/project), to choose one of its layers.
     *
     * @return jResponseHtml|jResponseRedirect
     */
    public function manage()
    {
        if (!AlertStore::isEnabled() || !AlertStore::canManage()) {
            return $this->refuse('view~default.repository.access.denied');
        }
        AlertStore::ensureInstalled();

        $map = (string) $this->param('map');
        $layers = array();
        if (substr_count($map, '/') === 1) {
            list($repository, $projectKey) = explode('/', $map);
            $project = AlertStore::project($repository, $projectKey);
            $layers = $project ? AlertStore::layers($project) : array();
        }
        $sources = array();
        foreach (AlertStore::sources() as $source) {
            list($result, $count) = explode(':', ($source->lastResult ?: 'never').':');
            $sources[] = array(
                'id' => $source->id,
                'label' => $source->label,
                'layer' => $source->repository.'/'.$source->project.' › '.$source->layer,
                'lastRun' => $source->lastRun ? substr($source->lastRun, 0, 16) : '',
                'result' => jLocale::get('view~default.alerts.result.'.$result, array($count)),
            );
        }

        $rep = $this->page(jLocale::get('view~default.alerts.manage'));
        $tpl = new jTpl();
        $tpl->assign('sources', $sources);
        $tpl->assign('maps', $this->maps());
        $tpl->assign('map', $map);
        $tpl->assign('layers', $layers);
        $tpl->assign('privacy', AlertStore::setting('privacy'));
        $tpl->assign('count', AlertStore::subscriptionDao()->countConfirmed());
        $tpl->assign('hasSender', AlertStore::hasSender());
        $tpl->assign('isOpen', AlertStore::isOpen());
        $tpl->assign('subscriptionUrl', AlertStore::setting('subscriptionUrl'));
        $tpl->assign('console', jApp::appPath('console.php'));
        $rep->body->assign('MAIN', $tpl->fetch('view~alert_manage'));

        return $rep;
    }

    /**
     * Change the management. Parameters (POST): do, and
     * add: map, layer, label; delete: id; privacy: privacy.
     *
     * @return jResponseRedirect
     */
    public function save()
    {
        if (!AlertStore::isEnabled() || !AlertStore::canManage() || !$this->request->isPostMethod()
            || SameOrigin::isCrossSiteRequest($this->request)) {
            return $this->refuse('view~default.repository.access.denied');
        }
        AlertStore::ensureInstalled();

        switch ($this->param('do')) {
            case 'add':
                $map = explode('/', (string) $this->param('map'));
                if (count($map) === 2) {
                    AlertStore::addSource($map[0], $map[1], (string) $this->param('layer'), (string) $this->param('label'));
                }

                break;

            case 'delete':
                AlertStore::deleteSource($this->intParam('id'));

                break;

            case 'privacy':
                AlertStore::setSetting('privacy', mb_substr(trim((string) $this->param('privacy')), 0, self::MAX_PRIVACY));
                // The command does not know the address of the site
                AlertStore::setSetting('subscriptionUrl', jUrl::getFull('view~alert:subscription'));
                AlertStore::setSetting('mapUrl', jUrl::getFull('view~map:index'));

                break;
        }

        /** @var jResponseRedirect $rep */
        $rep = $this->getResponse('redirect');
        $rep->action = 'view~alert:manage';

        return $rep;
    }

    /**
     * The maps whose layers can be watched.
     *
     * @return array<string, string> the title by repository/project
     */
    protected function maps(): array
    {
        $maps = array();
        foreach (lizmap::getRepositoryList() as $key) {
            if (!jAcl2::check('lizmap.repositories.view', $key)) {
                continue;
            }
            $repository = lizmap::getRepository($key);
            foreach ($repository->getProjectsMainData() as $project) {
                if ($project->getAcl() && !$project->getHidden() && !$project->needsUpdateError()) {
                    $maps[$key.'/'.$project->getId()] = $repository->getLabel().' › '
                        .strip_tags((string) $project->getTitle()).' ('.$project->getId().')';
                }
            }
        }

        return $maps;
    }

    /**
     * @return array<int, string> the distances proposed, with their text
     */
    protected function radiuses(): array
    {
        $radiuses = array();
        foreach (Subscription::RADIUSES as $radius) {
            $radiuses[$radius] = $radius < 1000 ? $radius.' m' : ($radius / 1000).' km';
        }

        return $radiuses;
    }

    /**
     * @param string $text
     *
     * @return string[]
     */
    protected function paragraphs($text): array
    {
        return preg_split('/\s*\R\s*/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: array();
    }

    /**
     * @param string $title
     *
     * @return simpleHtmlResponse
     */
    protected function page($title)
    {
        /** @var simpleHtmlResponse $rep */
        $rep = $this->getResponse('htmlsimple');
        $rep->title = $title.' - '.lizmap::getServices()->appName;
        $rep->addHeadContent('<meta name="viewport" content="width=device-width, initial-scale=1">');
        $rep->addCSSLink(jApp::urlBasePath().'assets/css/siteinfo.css');
        $rep->addCSSLink(jApp::urlBasePath().'assets/css/alert.css');

        return $rep;
    }

    /**
     * @param string $message the locale key of the message
     *
     * @return jResponseRedirect
     */
    protected function refuse($message)
    {
        jMessage::add(jLocale::get($message), 'error');

        /** @var jResponseRedirect $rep */
        $rep = $this->getResponse('redirect');
        $rep->action = 'view~default:index';

        return $rep;
    }
}
