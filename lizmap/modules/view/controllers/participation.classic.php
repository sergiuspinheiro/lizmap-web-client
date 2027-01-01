<?php

/**
 * Participations: list, page to participate, page of an author, management and moderation.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

use Lizmap\Alerts\AlertStore;
use Lizmap\App\ModuleProjects;
use Lizmap\App\SameOrigin;
use Lizmap\App\SitePage;
use Lizmap\Participation\Contribution;
use Lizmap\Participation\ParticipationStore;
use Lizmap\Participation\Retention;
use Lizmap\Request\SiteInfo;

class participationCtrl extends jController
{
    /** The color of the state of a contribution, for its author */
    protected const STATUS_COLORS = array(
        Contribution::PENDING => 'info', Contribution::APPROVED => 'success', Contribution::REJECTED => 'secondary',
    );

    /** The texts used by the script of the page */
    protected const TEXTS = array(
        'siteinfo.search.none', 'siteinfo.search.choose', 'siteinfo.search.error', 'siteinfo.locate.error', 'siteinfo.map.error', 'siteinfo.place',
        'participation.noplace', 'participation.sending', 'participation.sent', 'participation.follow.link', 'participation.follow',
        'participation.invalid', 'participation.limit', 'participation.error', 'participation.published',
        'participation.none', 'participation.answer', 'participation.edited', 'participation.show', 'participation.more',
        'participation.list.error', 'participation.left', 'participation.copy', 'participation.copied', 'participation.follow.keep',
    );

    /**
     * The participations.
     *
     * @return jResponseHtml|jResponseRedirect
     */
    public function index()
    {
        if (!ParticipationStore::isVisible()) {
            return $this->refuse('view~default.participation.closed');
        }
        $items = array();
        $canManage = ParticipationStore::canManage();
        foreach ($canManage ? ParticipationStore::all() : ParticipationStore::visible() as $participation) {
            $items[] = array(
                'id' => $participation->id,
                'title' => $participation->title,
                'period' => $this->period($participation),
                'pending' => $canManage ? ParticipationStore::contributionDao()->countByStatus($participation->id, Contribution::PENDING) : 0,
            );
        }
        $rep = $this->page(jLocale::get('view~default.participation.title'));
        $tpl = new jTpl();
        $tpl->assign('items', $items);
        $tpl->assign('canManage', $canManage);
        $rep->body->assign('MAIN', $tpl->fetch('view~participations'));

        return $rep;
    }

    /**
     * The page to participate and to read the contributions published. Parameter: id.
     *
     * @return jResponseHtml|jResponseRedirect
     */
    public function show()
    {
        $participation = null;
        if (ParticipationStore::isEnabled()) {
            ParticipationStore::ensureInstalled();
            $participation = ParticipationStore::get($this->intParam('id'));
        }
        $canManage = ParticipationStore::canManage();
        $project = $participation ? ParticipationStore::project($participation) : null;
        if (!$project || (!(int) $participation->published && !$canManage)) {
            return $this->refuse('view~default.participation.closed');
        }
        $params = array('repository' => $participation->repository, 'project' => $participation->project);
        $searches = SiteInfo::searches($project->getUpdatedConfig()->options);

        $texts = array();
        foreach (self::TEXTS as $key) {
            $texts[preg_replace('/^(siteinfo|participation)\./', '', $key)] = jLocale::get('view~default.'.$key);
        }
        $id = array('id' => $participation->id);
        $rep = $this->page($participation->title, array('full' => true));
        $rep->addJSLink(jApp::urlBasePath().'assets/js/participation.js', array('defer' => ''));
        $rep->addJsVariable('lizmapParticipation', array(
            'id' => (int) $participation->id,
            'contributeUrl' => jUrl::get('lizmap~participation:contribute'),
            'publishedUrl' => jUrl::get('lizmap~participation:published', $id),
            'params' => $params,
            'searches' => $searches,
            'bbox' => $project->getBbox(),
            'proj' => $project->getProj(),
            'texts' => $texts,
        ));

        $tpl = new jTpl();
        $tpl->assign('participation', $participation);
        $tpl->assign('intro', $this->paragraphs($participation->intro));
        $tpl->assign('period', $this->period($participation));
        $tpl->assign('isOpen', Contribution::period($participation, date('Y-m-d')) === 'open');
        $tpl->assign('categories', Contribution::categories($participation->categories));
        $tpl->assign('maxText', Contribution::MAX_TEXT);
        $tpl->assign('privacy', $this->paragraphs($participation->privacy));
        $tpl->assign('retention', $this->retention($participation));
        $tpl->assign('withSearch', count($searches) > 0);
        $tpl->assign('embedUrl', jUrl::get('view~embed:index', $params));
        $tpl->assign('mapUrl', jUrl::get('view~map:index', $params));
        $tpl->assign('canManage', $canManage);
        $rep->body->assign('MAIN', $tpl->fetch('view~participation'));

        return $rep;
    }

    /**
     * The page where an author follows a contribution, and can delete it.
     *
     * Parameters: token, and with POST: do=delete.
     *
     * @return jResponseHtml
     */
    public function follow()
    {
        ParticipationStore::ensureInstalled();
        $contribution = ParticipationStore::byToken($this->param('token'));
        $deleted = false;
        if ($contribution && $this->request->isPostMethod() && $this->param('do') === 'delete'
            && !SameOrigin::isCrossSiteRequest($this->request)) {
            ParticipationStore::contributionDao()->deleteByToken($contribution->token);
            $contribution = null;
            $deleted = true;
        }

        $rep = $this->page(jLocale::get('view~default.participation.follow'), array('private' => true));
        $rep->addHeadContent('<meta name="robots" content="noindex">');
        // The address of the page gives access to the contribution
        $rep->addHeadContent('<meta name="referrer" content="no-referrer">');
        $rep->addHttpHeader('Cache-Control', 'no-store');
        $tpl = new jTpl();
        $tpl->assign('deleted', $deleted);
        $tpl->assign('contribution', $contribution);
        if ($contribution) {
            $tpl->assign('participation', ParticipationStore::get($contribution->participation));
            $tpl->assign('color', self::STATUS_COLORS[$contribution->status] ?? 'info');
            $tpl->assign('status', jLocale::get('view~default.participation.status.'.$contribution->status));
            $tpl->assign('edited', $contribution->status === Contribution::APPROVED && Contribution::isEdited($contribution)
                ? $contribution->publishedText : '');
        }
        $rep->body->assign('MAIN', $tpl->fetch('view~participation_follow'));

        return $rep;
    }

    /**
     * The form of a participation. Parameter: id, none for a new one.
     *
     * @return jResponseHtml|jResponseRedirect
     */
    public function edit()
    {
        if (!$this->canManage()) {
            return $this->refuse('view~default.repository.access.denied');
        }
        $participation = ParticipationStore::get($this->intParam('id'));

        return $this->editPage($participation, $participation ? $this->values($participation) : array(
            'title' => '', 'intro' => '', 'categories' => '', 'privacy' => '', 'opens' => '', 'closes' => '',
            'retention' => '', 'privateRetention' => '', 'notify' => '', 'published' => false, 'map' => '',
        ));
    }

    /**
     * Save a participation. Parameters (POST): id, title, intro, categories, privacy, opens, closes,
     * retention, privateRetention, notify, published and map.
     *
     * @return jResponseHtml|jResponseRedirect the form again when the values are not valid
     */
    public function save()
    {
        if (!$this->canManage(true)) {
            return $this->refuse('view~default.repository.access.denied');
        }
        $participation = ParticipationStore::get($this->intParam('id'));
        $values = array('published' => $this->param('published') === '1');
        foreach (array('title', 'intro', 'categories', 'privacy', 'opens', 'closes', 'retention', 'privateRetention', 'notify', 'map') as $name) {
            $value = $this->param($name);
            $values[$name] = is_string($value) ? $value : '';
        }
        $id = ParticipationStore::save($participation, $values);
        if ($id === null) {
            $error = ParticipationStore::emails($values['notify']) === null
                ? 'email' : ParticipationStore::retentionError(ParticipationStore::get($this->intParam('id')), $values);

            return $this->editPage($participation, $values, jLocale::get('view~default.participation.edit.'.($error ?? 'invalid')));
        }
        if ($values['published'] && Contribution::text($values['privacy']) === '') {
            return $this->editPage(
                ParticipationStore::get($id),
                array('published' => false) + $values,
                jLocale::get('view~default.participation.edit.noprivacy'),
            );
        }

        return $this->redirect('view~participation:moderate', array('id' => $id));
    }

    /**
     * Delete a participation with its contributions. Parameters (POST): id and confirm=1.
     *
     * @return jResponseRedirect
     */
    public function delete()
    {
        if (!$this->canManage(true)) {
            return $this->refuse('view~default.repository.access.denied');
        }
        if ($this->param('confirm') === '1') {
            ParticipationStore::delete($this->intParam('id'));
        }

        return $this->redirect('view~participation:index');
    }

    /**
     * The moderation of a participation. Parameters: id, status, page, and to filter: search and category.
     *
     * @return jResponseHtml|jResponseRedirect
     */
    public function moderate()
    {
        $participation = $this->canManage() ? ParticipationStore::get($this->intParam('id')) : null;
        if (!$participation) {
            return $this->refuse('view~default.repository.access.denied');
        }
        $dao = ParticipationStore::contributionDao();
        $current = $this->status();
        $tabs = array();
        foreach (Contribution::STATUSES as $status) {
            $tabs[] = array(
                'status' => $status,
                'label' => jLocale::get('view~default.participation.tab.'.$status),
                'count' => $dao->countByStatus($participation->id, $status),
                'current' => $status === $current,
            );
        }
        list($search, $category) = $this->filters();
        $found = ParticipationStore::search($participation->id, $current, $search, $category, $this->intParam('page', 1));

        $contributions = array();
        $params = array('repository' => $participation->repository, 'project' => $participation->project);
        foreach ($found['records'] as $record) {
            $contributions[] = array(
                'id' => $record->id,
                'version' => ParticipationStore::version($record),
                'date' => substr($record->created, 0, 16),
                'category' => $record->category,
                'text' => $record->text,
                'edited' => Contribution::isEdited($record),
                'publishedText' => $record->publishedText ?? $record->text,
                'answer' => $record->answer,
                'moderator' => $record->moderator,
                'moderated' => substr((string) $record->moderated, 0, 16),
                'mapUrl' => jUrl::get('view~map:index', $params).$this->hash($record),
            );
        }

        $rep = $this->page($participation->title);
        $tpl = new jTpl();
        $tpl->assign('participation', $participation);
        $tpl->assign('period', $this->period($participation));
        $tpl->assign('deadlines', $this->deadlines($participation));
        $tpl->assign('publicUrl', jUrl::getFull('view~participation:show', array('id' => $participation->id)));
        $tpl->assign('tabs', $tabs);
        $tpl->assign('status', $current);
        $tpl->assign('contributions', $contributions);
        $tpl->assign('page', $found['page']);
        $tpl->assign('pages', $found['pages']);
        $tpl->assign('count', $found['count']);
        $tpl->assign('search', $search);
        $tpl->assign('category', $category);
        $tpl->assign('categories', array_unique(array_merge(
            Contribution::categories($participation->categories),
            // Another filter was chosen before the categories were changed
            $category !== '' ? array($category) : array(),
        )));
        $tpl->assign('maxText', Contribution::MAX_TEXT);
        $rep->body->assign('MAIN', $tpl->fetch('view~participation_moderate'));

        return $rep;
    }

    /**
     * Decide about a contribution.
     *
     * Parameters (POST): id, text, answer, version, do (approved, rejected, pending or delete),
     * and to come back to the same page: participation, status, page, search and category.
     *
     * Several contributions at once: selected (1) and versions, by identifier,
     * with do=approved-all or rejected-all.
     *
     * @return jResponseRedirect
     */
    public function decide()
    {
        if (!$this->canManage(true)) {
            return $this->refuse('view~default.repository.access.denied');
        }
        $do = (string) $this->param('do');
        if ($do === 'delete') {
            ParticipationStore::contributionDao()->delete($this->intParam('id'));
        } elseif (in_array($do, array('approved-all', 'rejected-all'), true)) {
            $this->decideAll(substr($do, 0, -4));
        } else {
            $error = ParticipationStore::moderate($this->intParam('id'), $do, $this->param('text'), $this->param('answer'), $this->param('version'));
            if ($error !== null) {
                jMessage::add(jLocale::get('view~default.participation.moderate.'.$error), 'error');
            }
        }
        list($search, $category) = $this->filters();

        return $this->redirect('view~participation:moderate', array(
            'id' => $this->intParam('participation'),
            'status' => $this->status(),
            'page' => $this->intParam('page', 1),
        ) + array_filter(array('search' => $search, 'category' => $category), 'strlen'));
    }

    /**
     * @param string $status
     */
    protected function decideAll($status): void
    {
        $selected = $this->param('selected');
        $versions = $this->param('versions');
        $versions = is_array($selected) && is_array($versions) ? array_intersect_key($versions, $selected) : array();
        if (!$versions) {
            jMessage::add(jLocale::get('view~default.participation.moderate.noselection'), 'error');

            return;
        }
        $result = ParticipationStore::moderateAll($versions, $status);
        jMessage::add(jLocale::get('view~default.participation.moderate.all.'.$status, array($result['done'])), 'ok');
        if ($result['skipped']) {
            jMessage::add(jLocale::get('view~default.participation.moderate.skipped', array($result['skipped'])), 'error');
        }
    }

    /**
     * The text searched and the category chosen in the moderation.
     *
     * @return array{string, string}
     */
    protected function filters(): array
    {
        $search = $this->param('search');
        $category = $this->param('category');

        return array(
            is_string($search) ? mb_substr(Contribution::text($search), 0, 100) : '',
            is_string($category) ? mb_substr(Contribution::text($category), 0, 100) : '',
        );
    }

    /**
     * All the contributions in a file, for the managers. Parameters: id and format (csv or geojson).
     *
     * @return jResponseBinary|jResponseRedirect
     */
    public function export()
    {
        $participation = $this->canManage() ? ParticipationStore::get($this->intParam('id')) : null;
        if (!$participation) {
            return $this->refuse('view~default.repository.access.denied');
        }
        $records = ParticipationStore::contributionDao()->findByParticipation($participation->id);
        $isGeojson = $this->param('format') === 'geojson';

        /** @var jResponseBinary $rep */
        $rep = $this->getResponse('binary');
        $rep->doDownload = true;
        $rep->content = $isGeojson
            ? json_encode(Contribution::geojson($records, array(Contribution::class, 'exported')), JSON_UNESCAPED_UNICODE)
            : Contribution::csv($records);
        $rep->mimeType = $isGeojson ? 'application/geo+json' : 'text/csv; charset=UTF-8';
        $rep->outputFileName = 'participation-'.$participation->id.($isGeojson ? '.geojson' : '.csv');
        $rep->addHttpHeader('Cache-Control', 'no-store');

        return $rep;
    }

    /**
     * @param bool $post is the action changing something
     */
    protected function canManage($post = false): bool
    {
        if (!ParticipationStore::isEnabled() || !ParticipationStore::canManage()
            || ($post && (!$this->request->isPostMethod() || SameOrigin::isCrossSiteRequest($this->request)))) {
            return false;
        }
        ParticipationStore::ensureInstalled();

        return true;
    }

    /**
     * The state of the contributions shown in the moderation.
     */
    protected function status(): string
    {
        $status = $this->param('status');

        return in_array($status, Contribution::STATUSES, true) ? $status : Contribution::PENDING;
    }

    /**
     * @param object $participation
     *
     * @return array the values of its form
     */
    protected function values($participation): array
    {
        return array(
            'title' => $participation->title,
            'intro' => $participation->intro,
            'categories' => $participation->categories,
            'privacy' => $participation->privacy,
            'opens' => $participation->opens,
            'closes' => $participation->closes,
            'retention' => (string) $participation->retention,
            'privateRetention' => (string) $participation->privateRetention,
            'notify' => (string) $participation->notify,
            'published' => (bool) (int) $participation->published,
            'map' => $participation->repository.'/'.$participation->project,
        );
    }

    /**
     * @param null|object $participation
     * @param array       $values
     * @param string      $error
     *
     * @return jResponseHtml
     */
    protected function editPage($participation, $values, $error = '')
    {
        $maps = ModuleProjects::titles();
        if ($participation) {
            // Kept, even if this manager cannot see it
            $map = $participation->repository.'/'.$participation->project;
            $maps += array($map => $map);
        }
        $title = $participation ? $participation->title : jLocale::get('view~default.participation.new');
        $rep = $this->page($title);
        $tpl = new jTpl();
        $tpl->assign('title', $title);
        $tpl->assign('id', $participation ? $participation->id : '');
        $tpl->assign('values', $values);
        $tpl->assign('maps', $maps);
        $tpl->assign('months', Retention::MONTHS);
        $tpl->assign('hasSender', AlertStore::hasSender());
        $tpl->assign('timeZone', date_default_timezone_get().', '.date('H:i'));
        $tpl->assign('error', $error);
        $rep->body->assign('MAIN', $tpl->fetch('view~participation_edit'));

        return $rep;
    }

    /**
     * When a participation is open, in words.
     *
     * @param object $participation
     */
    protected function period($participation): string
    {
        $period = Contribution::period($participation, date('Y-m-d'));
        $day = $period === 'before' ? $participation->opens : $participation->closes;
        if ($period === 'open' && !$day) {
            $period = 'always';
        }

        return jLocale::get('view~default.participation.period.'.$period, array((string) $day));
    }

    /**
     * How long the contributions are kept, for the visitors.
     *
     * @param object $participation
     */
    protected function retention($participation): string
    {
        $all = Retention::lastDay($participation->closes, $participation->retention);
        $private = Retention::lastDay($participation->closes, $participation->privateRetention);
        $texts = array(jLocale::get('view~default.participation.retention.'.($all ? 'until' : 'always'), array((string) $all)));
        if ($private && (!$all || $private < $all)) {
            $texts[] = jLocale::get('view~default.participation.retention.private', array($private));
        } elseif (!$all) {
            $texts[] = jLocale::get('view~default.participation.retention.private.always');
        }

        return implode(' ', $texts);
    }

    /**
     * What will be deleted and when, for the managers.
     *
     * @param object $participation
     *
     * @return string[]
     */
    protected function deadlines($participation): array
    {
        $texts = array();
        foreach (array('all' => $participation->retention, 'private' => $participation->privateRetention) as $what => $months) {
            $day = Retention::lastDay($participation->closes, $months);
            if ($day) {
                $texts[] = jLocale::get('view~default.participation.deadline.'.$what.($day < date('Y-m-d') ? '.over' : ''), array($day));
            }
        }

        return $texts;
    }

    /**
     * The view around a contribution, as the hash of a Lizmap permalink.
     *
     * @param object $record
     */
    protected function hash($record): string
    {
        return '#'.implode(',', array_map(static fn ($value) => sprintf('%.6F', $value), array(
            $record->lon - 0.002, $record->lat - 0.002, $record->lon + 0.002, $record->lat + 0.002,
        )));
    }

    /**
     * @param string $text
     *
     * @return string[]
     */
    protected function paragraphs($text): array
    {
        return preg_split('/\s*\R\s*/', (string) $text, -1, PREG_SPLIT_NO_EMPTY) ?: array();
    }

    /**
     * @param string $title   the title of the page
     * @param array  $options the options of SitePage::prepare()
     *
     * @return myHtmlResponse
     */
    protected function page($title, $options = array())
    {
        /** @var myHtmlResponse $rep */
        $rep = $this->getResponse('html');
        SitePage::prepare(
            $rep,
            $title,
            jLocale::get('view~default.participation.title'),
            array('siteinfo', 'alert', 'participation', 'guide'),
            $options + array('current' => 'participation')
        );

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

        return $this->redirect('view~default:index');
    }
}
