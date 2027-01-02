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
use Lizmap\Logger\IpLocator;
use Lizmap\Logger\Statistics;
use Lizmap\Logger\StatisticsFilter;

class log_statisticsCtrl extends jController
{
    public $pluginParams = array(
        '*' => array('jacl2.right' => 'lizmap.admin.lizmap.log.view'),
    );

    /** Keys of the log with a translated name */
    protected const KEYS = array('login', 'viewmap', 'print', 'popup', 'editionSaveFeature', 'editionDeleteFeature', 'qgis-login', 'neighbours');

    /** Texts used by the script of the page */
    protected const TEXTS = array(
        'total', 'total.by.day', 'maps', 'users', 'anonymous', 'anonymous.help', 'previous', 'previous.none', 'empty', 'error',
        'records', 'others', 'show.all', 'show.less', 'filter.by', 'unit.day', 'unit.week', 'unit.month', 'unit.hour', 'unit.weekday',
        'table', 'date', 'hour', 'less', 'more', 'place', 'ips', 'country.only', 'map.none', 'map.nodata', 'map.nofile', 'map.internal',
        'map.unknown', 'map.click', 'image.error',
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
            'exportUrl' => jUrl::get('admin~log_statistics:export'),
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
        /** @var jResponseJson $rep */
        $rep = $this->getResponse('json');

        try {
            $rep->data = $this->counts($this->filter());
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
        $totals = $statistics->totals($filter);
        $previous = $filter->previous();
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
                $statistics->countBy($filter, $name)
            );
        }
        $ips = $statistics->ips($filter);
        $locator = $ips ? IpLocator::ofSite(substr(jApp::config()->locale, 0, 2)) : null;

        return array(
            'params' => (object) $filter->toParams(),
            'from' => $filter->from ?? $totals['first'],
            'to' => $filter->to ?? $totals['last'],
            'totals' => $totals,
            // Nothing to compare with before the first record of the log
            'previous' => $previous ? $statistics->totals($previous) : null,
            'times' => $statistics->times($filter),
            'by' => $by,
            'ipCount' => count($ips),
            'places' => $locator ? $locator->places($ips) : null,
        );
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
