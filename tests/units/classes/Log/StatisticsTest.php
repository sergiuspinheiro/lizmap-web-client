<?php

use Lizmap\Logger\IpLocator;
use Lizmap\Logger\Statistics;
use Lizmap\Logger\StatisticsFilter;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 *
 * @coversNothing
 */
class StatisticsTest extends TestCase
{
    /** @var Statistics */
    protected $statistics;

    protected function setUp(): void
    {
        $cnx = new class('sqlite::memory:') extends PDO {
            public function prefixTable($name)
            {
                return $name;
            }
        };
        $cnx->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_OBJ);
        $cnx->exec('CREATE TABLE log_detail (id INTEGER PRIMARY KEY, log_key TEXT, log_timestamp TEXT, log_user TEXT,
            log_content TEXT, log_repository TEXT, log_project TEXT, log_ip TEXT)');
        $insert = $cnx->prepare('INSERT INTO log_detail (log_key, log_timestamp, log_user, log_content, log_repository, log_project, log_ip)
            VALUES (?, ?, ?, ?, ?, ?, ?)');
        foreach (array(
            // Monday
            array('viewmap', '2026-12-28 09:10:00', 'ana', null, 'pdm', 'obidos', '1.2.3.4'),
            array('viewmap', '2026-12-28 09:50:00', null, null, 'pdm', 'obidos', '1.2.3.4'),
            array('viewmap', '2026-12-29 23:59:59', '', '=1+1', 'obras', 'obidos', null),
            array('login', '2027-01-02 10:00:00', 'ana', null, null, null, '10.0.0.1'),
            array('print', '2027-01-02 10:00:00', "o'neil", null, 'pdm', 'redes', ''),
        ) as $row) {
            $insert->execute($row);
        }
        $this->statistics = new Statistics($cnx);
    }

    protected function filter(array $params = array()): StatisticsFilter
    {
        return new StatisticsFilter($params + array('period' => 'all'), '2027-01-02');
    }

    public function testPeriods(): void
    {
        $days = static function ($params) {
            $filter = new StatisticsFilter($params, '2027-01-02');

            return array($filter->period, $filter->from, $filter->to);
        };
        $this->assertSame(array('30', '2026-12-04', '2027-01-02'), $days(array()));
        $this->assertSame(array('7', '2026-12-27', '2027-01-02'), $days(array('period' => '7', 'from' => '2020-01-01')));
        $this->assertSame(array('year', '2027-01-01', '2027-01-02'), $days(array('period' => 'year')));
        $this->assertSame(array('all', null, null), $days(array('period' => 'all')));
        $this->assertSame(array('custom', '2026-01-01', '2026-02-01'), $days(array('from' => '2026-02-01', 'to' => '2026-01-01')));
        $this->assertSame(array('custom', '2026-02-01', null), $days(array('period' => 'custom', 'from' => '2026-02-01', 'to' => '2026-02-30')));
        $this->assertSame(array('30', '2026-12-04', '2027-01-02'), $days(array('period' => array('7'), 'from' => "' OR 1=1")));
    }

    public function testPrevious(): void
    {
        $previous = (new StatisticsFilter(array('period' => '7', 'key' => 'login'), '2027-01-02'))->previous();
        $this->assertSame(array('2026-12-20', '2026-12-26', 'login'), array($previous->from, $previous->to, $previous->key));
        $this->assertNull($this->filter()->previous());
    }

    public function testTotals(): void
    {
        $this->assertSame(
            array('total' => 5, 'maps' => 3, 'users' => 2, 'anonymous' => 2, 'first' => '2026-12-28', 'last' => '2027-01-02'),
            $this->statistics->totals($this->filter())
        );
        // The last day is included
        $this->assertSame(1, $this->statistics->totals($this->filter(array('period' => 'custom', 'from' => '2026-12-29', 'to' => '2026-12-29')))['total']);
        $this->assertSame(
            array('total' => 0, 'maps' => 0, 'users' => 0, 'anonymous' => 0, 'first' => null, 'last' => null),
            $this->statistics->totals($this->filter(array('key' => "x' OR '1'='1")))
        );
    }

    public function testFilters(): void
    {
        foreach (array(
            array(array('user' => "o'neil"), 1),
            array(array('user' => StatisticsFilter::NONE), 2),
            array(array('repository' => 'pdm'), 3),
            array(array('repository' => StatisticsFilter::NONE), 1),
            array(array('map' => 'pdm/obidos'), 2),
            array(array('map' => StatisticsFilter::NONE), 1),
            array(array('map' => 'pdm/obidos', 'user' => 'ana', 'key' => 'viewmap'), 1),
        ) as list($params, $total)) {
            $this->assertSame($total, $this->statistics->totals($this->filter($params))['total'], json_encode($params));
        }
    }

    public function testTimes(): void
    {
        $times = $this->statistics->times($this->filter());
        $this->assertSame(array('2026-12-28' => 2, '2026-12-29' => 1, '2027-01-02' => 2), $times['days']);
        $this->assertSame(2, $times['hours'][0][9]);
        $this->assertSame(1, $times['hours'][1][23]);
        $this->assertSame(2, $times['hours'][5][10]);
        $this->assertSame(5, array_sum(array_map('array_sum', $times['hours'])));
    }

    public function testCountBy(): void
    {
        $this->assertSame(array(
            array('value' => 'viewmap', 'count' => 3), array('value' => 'login', 'count' => 1), array('value' => 'print', 'count' => 1),
        ), $this->statistics->countBy($this->filter(), 'key'));
        // The maps with the same name are different in each repository
        $this->assertSame(
            array('pdm/obidos' => 2, StatisticsFilter::NONE => 1, 'obras/obidos' => 1, 'pdm/redes' => 1),
            array_column($this->statistics->countBy($this->filter(), 'map'), 'count', 'value')
        );
        // NULL and empty users are the same visitors
        $this->assertSame(
            array(StatisticsFilter::NONE => 2, 'ana' => 2, "o'neil" => 1),
            array_column($this->statistics->countBy($this->filter(), 'user'), 'count', 'value')
        );
    }

    public function testChoices(): void
    {
        $this->assertSame(array(
            'keys' => array('login', 'print', 'viewmap'),
            'repositories' => array('obras', 'pdm'),
            'maps' => array('obras/obidos', 'pdm/obidos', 'pdm/redes'),
            'users' => array('ana', "o'neil"),
        ), $this->statistics->choices());
    }

    public function testIps(): void
    {
        $this->assertSame(array('1.2.3.4' => 2, '10.0.0.1' => 1), $this->statistics->ips($this->filter()));
    }

    public function testInternalIps(): void
    {
        foreach (array('10.0.0.1', '192.168.1.20', '172.18.0.1', '127.0.0.1', '::1', 'fd00::1') as $ip) {
            $this->assertTrue(IpLocator::isInternal($ip), $ip);
        }
        foreach (array('8.8.8.8', '2a00:1450:4003::1', 'unknown') as $ip) {
            $this->assertFalse(IpLocator::isInternal($ip), $ip);
        }
    }

    public function testExport(): void
    {
        $file = fopen('php://memory', 'r+');
        $this->statistics->export($this->filter(array('repository' => 'obras')), $file);
        rewind($file);
        $this->assertSame(
            "\xEF\xBB\xBFid;log_key;log_timestamp;log_user;log_content;log_repository;log_project;log_ip\n"
            ."3;viewmap;\"2026-12-29 23:59:59\";;'=1+1;obras;obidos;\n",
            stream_get_contents($file)
        );
    }
}
