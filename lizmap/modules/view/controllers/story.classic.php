<?php

/**
 * Story maps: list, page of a story and editor.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

use Lizmap\App\SameOrigin;
use Lizmap\App\SitePage;
use Lizmap\Stories\Story;
use Lizmap\Stories\StoryStore;

class storyCtrl extends jController
{
    /** The texts used by the script of the page of a story */
    protected const VIEW_TEXTS = array('map.loading', 'map.error', 'map.denied', 'count', 'slides', 'slides.stop');

    /** The texts used by the script of the editor */
    protected const EDITOR_TEXTS = array(
        'save', 'saving', 'saved', 'unsaved', 'error', 'error.session', 'error.conflict', 'error.content',
        'error.right', 'error.link', 'optional', 'length', 'title.label', 'title.help', 'summary', 'summary.help', 'credits', 'credits.help', 'published', 'published.help', 'draft.help', 'preview', 'delete', 'delete.confirm',
        'steps', 'steps.none', 'step', 'step.untitled', 'step.add', 'step.up', 'step.down', 'step.delete', 'step.delete.confirm',
        'step.title', 'step.title.help', 'step.text', 'step.text.help', 'step.note', 'step.note.help', 'step.source', 'step.source.help',
        'step.link', 'step.link.help', 'step.link.url', 'step.link.url.help', 'step.link.url.example', 'step.link.url.error',
        'step.link.label', 'step.link.label.help', 'step.link.label.example', 'step.link.preview', 'step.link.missing',
        'image', 'image.add', 'image.add.help', 'image.alt', 'image.alt.help', 'image.remove', 'image.error',
        'map', 'map.choose', 'map.none', 'map.unknown', 'map.legend', 'map.capture', 'map.captured', 'map.nocapture',
        'map.show', 'map.view.set', 'map.view.unset', 'map.go', 'map.empty', 'map.previous', 'map.loading', 'map.error',
    );

    /**
     * The list of the stories.
     *
     * @return jResponseHtml|jResponseRedirect
     */
    public function index()
    {
        if (!StoryStore::isEnabled()) {
            return $this->refuse('view~default.stories.disabled');
        }
        StoryStore::ensureInstalled();

        $rep = $this->page(jLocale::get('view~default.stories.title'));
        $tpl = new jTpl();
        $stories = array();
        foreach (StoryStore::all() as $story) {
            $stories[] = $story + array(
                'url' => jUrl::get('view~story:view', array('id' => $story['id'])),
                'editUrl' => jUrl::get('view~story:edit', array('id' => $story['id'])),
            );
        }
        $tpl->assign('stories', $stories);
        $tpl->assign('canEdit', StoryStore::canEdit());
        $rep->body->assign('MAIN', $tpl->fetch('view~stories'));

        return $rep;
    }

    /**
     * The page of a story. Parameter: id.
     *
     * @return jResponseHtml|jResponseRedirect
     */
    public function view()
    {
        if (!StoryStore::isEnabled()) {
            return $this->refuse('view~default.stories.disabled');
        }
        StoryStore::ensureInstalled();
        $record = StoryStore::get($this->intParam('id'));
        if (!$record) {
            return $this->refuse('view~default.stories.unknown');
        }

        $content = StoryStore::content($record);
        $maps = array();
        $steps = array();
        foreach ($content['steps'] as $step) {
            $maps[] = $step['map'] ? $this->map($step['map']) : null;
            $steps[] = array(
                'title' => $step['title'],
                'paragraphs' => Story::paragraphs($step['text']),
                'note' => $step['note'],
                'source' => $step['source'],
                'linkUrl' => $step['link']['url'],
                'linkLabel' => $step['link']['label'] !== '' ? $step['link']['label'] : $step['link']['url'],
                'imageUrl' => $step['image'] ? jUrl::get('lizmap~story:image', array('image' => $step['image']['id'])) : '',
                'imageAlt' => $step['image']['alt'] ?? '',
            );
        }

        $rep = $this->page($record->title, array('full' => true));
        if ($content['summary'] !== '') {
            $rep->addMetaDescription($content['summary']);
        }
        $rep->addJSLink(jApp::urlBasePath().'assets/js/story.js', array('defer' => ''));
        $rep->addJsVariable('lizmapStory', array('maps' => $maps, 'texts' => $this->texts('story.', self::VIEW_TEXTS)));

        $tpl = new jTpl();
        $tpl->assign('title', $record->title);
        $tpl->assign('published', (bool) $record->published);
        $tpl->assign('summary', Story::paragraphs($content['summary']));
        $tpl->assign('credits', Story::paragraphs($content['credits']));
        $tpl->assign('steps', $steps);
        $tpl->assign('withMap', count(array_filter($maps)) > 0);
        $tpl->assign('editUrl', StoryStore::canEdit() ? jUrl::get('view~story:edit', array('id' => $record->id)) : '');
        $rep->body->assign('MAIN', $tpl->fetch('view~story'));

        return $rep;
    }

    /**
     * Create a story and open it in the editor. Parameter: title.
     *
     * @return jResponseRedirect
     */
    public function create()
    {
        if (!StoryStore::isEnabled() || !StoryStore::canEdit() || !$this->request->isPostMethod()
            || SameOrigin::isCrossSiteRequest($this->request)) {
            return $this->refuse('view~default.repository.access.denied');
        }
        StoryStore::ensureInstalled();

        /** @var jResponseRedirect $rep */
        $rep = $this->getResponse('redirect');

        try {
            $rep->params = array('id' => StoryStore::create($this->param('title', '')));
            $rep->action = 'view~story:edit';
        } catch (InvalidArgumentException $e) {
            $rep->action = 'view~story:index';
        }

        return $rep;
    }

    /**
     * The editor of a story. Parameter: id.
     *
     * @return jResponseHtml|jResponseRedirect
     */
    public function edit()
    {
        if (!StoryStore::isEnabled() || !StoryStore::canEdit()) {
            return $this->refuse('view~default.repository.access.denied');
        }
        StoryStore::ensureInstalled();
        $record = StoryStore::get($this->intParam('id'));
        if (!$record) {
            return $this->refuse('view~default.stories.unknown');
        }

        $rep = $this->page($record->title, array('full' => true));
        $rep->addJSLink(jApp::urlBasePath().'assets/js/story-editor.js', array('defer' => ''));
        $rep->addJsVariable('lizmapStory', array(
            'id' => (int) $record->id,
            'version' => (int) $record->version,
            'title' => $record->title,
            'published' => (bool) $record->published,
            'content' => StoryStore::content($record),
            'maps' => StoryStore::maps(),
            'urls' => array(
                'map' => jUrl::get('view~map:index'),
                'save' => jUrl::get('lizmap~story:save'),
                'delete' => jUrl::get('lizmap~story:delete'),
                'addImage' => jUrl::get('lizmap~story:addImage'),
                'image' => jUrl::get('lizmap~story:image'),
                'view' => jUrl::get('view~story:view', array('id' => $record->id)),
                'list' => jUrl::get('view~story:index'),
            ),
            'texts' => $this->texts('story.editor.', self::EDITOR_TEXTS),
        ));
        $tpl = new jTpl();
        $tpl->assign('isNew', (int) $record->version <= 1);
        $rep->body->assign('MAIN', $tpl->fetch('view~story_editor'));

        return $rep;
    }

    /**
     * What the page needs to show the map of a step.
     *
     * @param array $map the map of a normalized step
     *
     * @return array only denied=true when the current user cannot see the map
     */
    protected function map($map): array
    {
        $title = StoryStore::mapTitle($map['repository'], $map['project']);
        if ($title === null) {
            return array('denied' => true);
        }
        $params = array('repository' => $map['repository'], 'project' => $map['project']);

        return array(
            'title' => $title,
            'embedUrl' => jUrl::get('view~embed:index', $params),
            'url' => jUrl::get('view~map:index', $params),
            'view' => $map['view'],
            'legend' => $map['legend'],
        );
    }

    /**
     * @param string   $prefix
     * @param string[] $keys
     *
     * @return array<string, string>
     */
    protected function texts($prefix, $keys): array
    {
        $texts = array();
        foreach ($keys as $key) {
            $texts[$key] = jLocale::get('view~default.'.$prefix.$key);
        }

        return $texts;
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
            jLocale::get('view~default.stories.title'),
            array('story', 'guide'),
            $options + array('current' => 'stories')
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

        /** @var jResponseRedirect $rep */
        $rep = $this->getResponse('redirect');
        $rep->action = 'view~default:index';

        return $rep;
    }
}
