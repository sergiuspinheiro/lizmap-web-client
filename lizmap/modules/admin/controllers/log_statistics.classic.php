<?php

/**
 * Lizmap administration: charts, report and map of the detailed log.
 *
 * @author    3liz
 * @copyright 2027 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

use Lizmap\App\HttpStatus;
use Lizmap\App\ModuleProjects;
use Lizmap\Logger\IpLocator;
use Lizmap\Logger\Statistics;
use Lizmap\Logger\StatisticsFilter;

class log_statisticsCtrl extends jController
{
    public $pluginParams = array(
        '*' => array('jacl2.right' => 'lizmap.admin.lizmap.log.view'),
    );

    /** Keys of the log with a translated name */
    protected const KEYS = array('viewmap', 'login', 'print', 'popup', 'editionSaveFeature', 'editionDeleteFeature', 'qgis-login', 'neighbours');

    /** Parts of the report, which can be left out: the element of the page, and its text */
    protected const REPORT_PARTS = array(
        'totals' => 'parts.totals', 'sentences' => 'parts.sentences', 'timeline' => 'timeline', 'by-key' => 'by.key',
        'by-repository' => 'by.repository', 'by-map' => 'by.map', 'by-user' => 'by.user', 'unopened' => 'unopened',
        'hours' => 'hours', 'places-map' => 'parts.map', 'places' => 'parts.places',
    );

    /** Texts used by the script of the page */
    protected const TEXTS = array(
        'total', 'total.all', 'total.by.day', 'maps', 'users', 'users.help', 'maps.anonymous', 'maps.anonymous.help', 'previous', 'previous.same', 'previous.none',
        'empty', 'error', 'records', 'others', 'show.all', 'show.less', 'filter.by', 'filter.remove', 'unit.day', 'unit.week', 'unit.month',
        'unit.hour', 'unit.weekday', 'unit.grid', 'average', 'partial', 'partial.short', 'now', 'before', 'before.none', 'keyboard', 'table', 'date', 'hour', 'less', 'more',
        'place', 'ips', 'country.only', 'map.none', 'map.nodata', 'map.nofile', 'map.internal', 'map.unknown', 'map.click', 'image.error', 'report.page', 'report.error', 'parts.count', 'loading', 'unit.calendar', 'turn.base', 'turn.left',
        'unopened.none', 'unopened.map', 'unopened.last', 'unopened.never', 'summary.maps', 'summary.map', 'summary.day', 'summary.hours',
        'summary.unopened',
    );

    /**
     * The page, whose charts are filled by the script with the action data.
     *
     * Parameters: the ones of StatisticsFilter.
     *
     * @return AbstractLizmapHtmlResponse
     */
    public function index()
    {
        /** @var AbstractLizmapHtmlResponse $rep */
        $rep = $this->getResponse('html');
        $filter = $this->filter();
        $choices = (new Statistics(jDb::getConnection('lizlog')))->choices();

        $none = StatisticsFilter::NONE;
        $options = array(
            'key' => $this->options($choices['keys'], $filter->key, fn ($key) => $this->keyLabel($key)),
            'repository' => $this->options(array_merge($choices['repositories'], array($none)), $filter->repository, fn ($key) => $this->repositoryLabel($key)),
            'map' => $this->options(array_merge($choices['maps'], array($none)), $filter->map, fn ($map) => $this->mapLabel($map)),
            'user' => $this->options(array_merge($choices['users'], array($none)), $filter->user, fn ($user) => $this->userLabel($user)),
        );
        $periods = array();
        foreach (StatisticsFilter::PERIODS as $period) {
            $periods[] = array('value' => $period, 'label' => $this->text('period.'.$period), 'selected' => $filter->period === $period);
        }

        $texts = array();
        foreach (self::TEXTS as $name) {
            $texts[$name] = $this->text($name);
        }
        $basePath = jApp::urlBasePath();
        $rep->addJsVariable('logStatistics', array(
            'url' => jUrl::get('admin~log_statistics:data'),
            'moreUrl' => jUrl::get('admin~log_statistics:more'),
            'exportUrl' => jUrl::get('admin~log_statistics:export'),
            'keys' => self::KEYS,
            'lang' => str_replace('_', '-', jApp::config()->locale),
            'texts' => $texts,
        ));
        $rep->addCSSLink($basePath.'assets/css/ol.css');
        $rep->addCSSLink($basePath.'assets/css/log-statistics.css');
        $rep->addJSLink($basePath.'assets/js/log-statistics.js', array('defer' => ''));

        $tpl = new jTpl();
        $tpl->assign('periods', $periods);
        $tpl->assign('filters', $options);
        $tpl->assign('ringColors', range(1, 8));
        $tpl->assign('reportParts', array_map(fn ($name) => $this->text($name), self::REPORT_PARTS));
        $tpl->assign('from', (string) $filter->from);
        $tpl->assign('to', (string) $filter->to);
        $tpl->assign('siteName', lizmap::getServices()->appName);
        $rep->body->assign('MAIN', $tpl->fetch('log_statistics'));
        $rep->body->assign('selectedMenuItem', 'lizmap_logs');

        return $rep;
    }

    /**
     * The counts of the records chosen.
     *
     * Parameters: the ones of StatisticsFilter.
     *
     * @return jResponseJson
     */
    public function data()
    {
        return $this->json(fn (StatisticsFilter $filter) => $this->counts($filter));
    }

    /**
     * What takes longer to know about the records chosen: the places of the addresses, and the maps
     * nobody opened, for which all the projects are read. The charts do not wait for them.
     *
     * Parameters: the ones of StatisticsFilter.
     *
     * @return jResponseJson
     */
    public function more()
    {
        return $this->json(fn (StatisticsFilter $filter) => $this->details($filter));
    }

    /**
     * An answer about the records chosen.
     *
     * @param callable(StatisticsFilter): array<string, mixed> $read
     *
     * @return jResponseJson
     */
    protected function json(callable $read)
    {
        /** @var jResponseJson $rep */
        $rep = $this->getResponse('json');

        try {
            $filter = $this->filter();
            // Nothing is written in the session: the next request does not wait for this one
            session_write_close();
            $rep->data = $read($filter);
        } catch (Exception $e) {
            jLog::logEx($e, 'error');
            $rep->setHttpStatus(500, HttpStatus::phrase(500));
            $rep->data = array('error' => 'The log cannot be read');
        }

        return $rep;
    }

    /**
     * Download the records chosen, in CSV.
     *
     * Parameters: the ones of StatisticsFilter.
     *
     * @return jResponseBinary
     */
    public function export()
    {
        $tempPath = jApp::tempPath('export');
        jFile::createDir($tempPath);
        $fileName = tempnam($tempPath, 'lizmap_logs-');
        $file = fopen($fileName, 'w');
        (new Statistics(jDb::getConnection('lizlog')))->export($this->filter(), $file);
        fclose($file);

        /** @var jResponseBinary $rep */
        $rep = $this->getResponse('binary');
        $rep->mimeType = 'text/csv';
        $rep->addHttpHeader('charset', 'UTF-8');
        $rep->doDownload = true;
        $rep->deleteFileAfterSending = true;
        $rep->fileName = $fileName;
        $rep->outputFileName = 'lizmap_logs_'.date('YmdHi').'.csv';

        return $rep;
    }

    /**
     * @return array<string, mixed>
     */
    protected function counts(StatisticsFilter $filter): array
    {
        $statistics = new Statistics(jDb::getConnection('lizlog'));
        $today = date('Y-m-d');
        $totals = $statistics->totals($filter);
        $params = $filter->toParams();
        $chosen = array('key' => $filter->key, 'repository' => $filter->repository, 'map' => $filter->map, 'user' => $filter->user);
        // The same number of days just before, without the current day which is not over
        $complete = $filter->complete($today);
        $previous = $filter->sameWeekdaysBefore();
        $completePrevious = $complete ? $complete->previous() : null;
        // A period before the log is not a fall, nor a period without visitors
        $first = (string) $statistics->firstDay();
        $previous = $previous && $previous->from >= $first ? $previous : null;
        $completePrevious = $completePrevious && $completePrevious->from >= $first ? $completePrevious : null;
        // All the log has no period before, but it has a length
        $filter = $filter->between($totals['first'], $totals['last']);
        $complete = $complete ? $complete->between($totals['first'], null) : null;
        $labels = array(
            'key' => fn ($key) => $this->keyLabel($key),
            'repository' => fn ($key) => $this->repositoryLabel($key),
            'map' => fn ($map) => $this->mapLabel($map),
            'user' => fn ($user) => $this->userLabel($user),
        );
        $by = array();
        foreach ($labels as $name => $label) {
            $by[$name] = array_map(
                static fn ($item) => $item + array('label' => $label($item['value'])),
                $statistics->countBy($filter->without($name), $name)
            );
        }
        // The maps opened, for the summary
        $openings = clone $filter;
        $openings->key = 'viewmap';
        $opened = in_array($filter->key, array('', 'viewmap'), true) ? ($statistics->countBy($openings, 'map')[0] ?? null) : null;

        return array(
            'params' => (object) $params,
            'chosen' => $chosen,
            'today' => $today,
            'from' => $filter->from,
            'to' => $filter->to,
            'totals' => $totals,
            'comparison' => $completePrevious
                ? array('current' => $statistics->totals($complete), 'previous' => $statistics->totals($completePrevious)) : null,
            'days' => (object) $statistics->days($filter),
            'previousDays' => $previous ? (object) $statistics->days($previous) : null,
            'previousFrom' => $previous ? $previous->from : null,
            // The period of the hours: only the current day when it is the only one
            'hours' => array(
                'from' => ($complete ?? $filter)->from,
                'to' => ($complete ?? $filter)->to,
                'counts' => $statistics->hours($complete ?? $filter),
            ),
            'by' => $by,
            'mostOpened' => $opened ? $opened + array('label' => $this->mapLabel($opened['value'])) : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function details(StatisticsFilter $filter): array
    {
        $statistics = new Statistics(jDb::getConnection('lizlog'));
        $ips = $statistics->ips($filter);
        $locator = $ips ? IpLocator::ofSite(substr(jApp::config()->locale, 0, 2)) : null;

        return array(
            'unopened' => $this->unopened($statistics, $filter),
            'ipCount' => count($ips),
            'places' => $locator ? $locator->places($ips) : null,
        );
    }

    /**
     * The maps of the server nobody opened in the period, whatever the subject and the user chosen.
     *
     * @return array<int, array{id: string, title: string, last: null|string}> the maps, with the last day they were opened
     */
    protected function unopened(Statistics $statistics, StatisticsFilter $filter): array
    {
        $openings = $filter->without('user')->without('map');
        $openings->key = 'viewmap';
        $opened = array_column($statistics->countBy($openings, 'map'), 'count', 'value');
        $last = $statistics->lastOpenings();
        $maps = array();
        foreach (ModuleProjects::all() as $repository) {
            foreach ($repository['projects'] as $project) {
                $inRepository = $filter->repository === '' || strtok($project['id'], '/') === $filter->repository;
                if ($inRepository && !isset($opened[$project['id']])) {
                    $maps[] = array('id' => $project['id'], 'title' => $project['title'], 'last' => $last[$project['id']] ?? null);
                }
            }
        }
        // The ones never opened, then the ones opened the longest time ago
        usort($maps, static fn ($a, $b) => array((string) $a['last'], $a['id']) <=> array((string) $b['last'], $b['id']));

        return $maps;
    }

    protected function filter(): StatisticsFilter
    {
        $params = array();
        foreach (array('period', 'from', 'to', 'key', 'repository', 'map', 'user') as $name) {
            $params[$name] = $this->param($name);
        }

        return new StatisticsFilter($params, date('Y-m-d'));
    }

    /**
     * @param string[] $values
     *
     * @return array<int, array{value: string, label: string, selected: bool}>
     */
    protected function options(array $values, string $selected, callable $label): array
    {
        // Keep a value of the address which is not in the log any more
        if ($selected !== '' && !in_array($selected, $values, true)) {
            $values[] = $selected;
        }

        return array_map(static fn ($value) => array(
            'value' => $value, 'label' => $label($value), 'selected' => $value === $selected,
        ), $values);
    }

    protected function keyLabel(string $key): string
    {
        if (in_array($key, self::KEYS, true)) {
            return $this->text('key.'.$key);
        }

        return (string) (lizmap::getLogConfig()->getLogItem($key)->getData('label') ?: $key);
    }

    protected function repositoryLabel(string $key): string
    {
        if ($key === StatisticsFilter::NONE) {
            return $this->text('none.repository');
        }
        // The repository can be deleted since
        $repository = lizmap::getRepository($key);

        return $repository ? (string) $repository->getLabel() : $key;
    }

    protected function mapLabel(string $map): string
    {
        return $map === StatisticsFilter::NONE ? $this->text('none.map') : $map;
    }

    protected function userLabel(string $user): string
    {
        return $user === StatisticsFilter::NONE ? $this->text('none.user') : $user;
    }

    protected function text(string $name): string
    {
        return jLocale::get('admin~log_statistics.'.$name);
    }
}
