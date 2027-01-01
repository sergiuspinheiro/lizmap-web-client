<?php

/**
 * The pages beside the maps (alerts, participations, story maps, "What applies
 * here?"): same header, theme and styles as the list of the maps.
 *
 * @author    3liz
 * @copyright 2027 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\App;

use Lizmap\Alerts\AlertStore;
use Lizmap\Participation\ParticipationStore;
use Lizmap\Stories\StoryStore;

class SitePage
{
    /** Key of the links of the visitors in the cache */
    protected const LINKS_KEY = 'lizmap-site-links';

    /** Time the links of the visitors are kept, in seconds */
    protected const LINKS_LIFETIME = 60;

    /**
     * Prepare the response of a page.
     *
     * @param \AbstractLizmapHtmlResponse $rep     the "html" response
     * @param string                      $title   the title of the page
     * @param string                      $section the name of the section, under the name of the application
     * @param string[]                    $styles  the style sheets of the page, in assets/css
     * @param array                       $options current: the link of the header to highlight (alerts, participation or stories),
     *                                             full: the page uses the whole window, for the pages with a map,
     *                                             private: the address of the page is secret, so it is not sent to the login page
     */
    public static function prepare($rep, $title, $section, $styles, $options = array())
    {
        $services = \lizmap::getServices();
        $rep->bodyTpl = 'view~page';
        $rep->title = $title.' - '.$services->appName;
        // The text can be enlarged, unlike in the maps
        $rep->viewport = 'width=device-width, initial-scale=1';
        foreach (array_merge(array('page'), $styles) as $css) {
            $rep->addCSSLink(\jApp::urlBasePath().'assets/css/'.$css.'.css');
        }
        self::addTheme($rep);

        $rep->body->assign('title', $services->appName);
        $rep->body->assign('subTitle', $section);
        $rep->body->assign('allowUserAccountRequests', $services->allowUserAccountRequests);
        $rep->body->assign('auth_url_return', empty($options['private'])
            ? \jUrl::getCurrentUrl() : \jUrl::get('view~default:index'));
        $rep->body->assign('currentPage', $options['current'] ?? '');
        $rep->body->assign('isFull', !empty($options['full']));
        self::addLinks($rep);
    }

    /**
     * Add the links to the pages in the header.
     *
     * @param \AbstractLizmapHtmlResponse $rep the response
     */
    public static function addLinks($rep)
    {
        DataCleaner::runSometimes();
        foreach (self::links() as $name => $action) {
            $rep->body->assign($name, \jUrl::get($action));
        }
    }

    /**
     * The pages the current user can see. It opens all their maps, so the
     * answer is kept for the visitors, who are most of the requests. The
     * connected users see the changes of the administration at once.
     *
     * @return array<string, string> the actions, by variable of the header
     */
    protected static function links(): array
    {
        $isVisitor = !\jAuth::isConnected();
        $links = $isVisitor ? \jCache::get(self::LINKS_KEY) : null;
        if (is_array($links)) {
            return $links;
        }
        $links = array();
        if (AlertStore::isVisible()) {
            $links['alertsUrl'] = AlertStore::isOpen() ? 'view~alert:index' : 'view~alert:manage';
        }
        if (ParticipationStore::isVisible()) {
            $links['participationUrl'] = 'view~participation:index';
        }
        if (StoryStore::hasStories()) {
            $links['storiesUrl'] = 'view~story:index';
        }
        if ($isVisitor) {
            \jCache::set(self::LINKS_KEY, $links, self::LINKS_LIFETIME);
        }

        return $links;
    }

    /**
     * Override the default theme with the colors set in the administration.
     *
     * @param \AbstractLizmapHtmlResponse $rep the response
     */
    public static function addTheme($rep)
    {
        $file = \jApp::varPath('lizmap-theme-config/').'theme.css';
        $css = file_exists($file) ? file_get_contents($file) : '';
        if ($css) {
            $rep->addHeadContent('<style type="text/css">'.$css.'</style>');
        }
    }
}
