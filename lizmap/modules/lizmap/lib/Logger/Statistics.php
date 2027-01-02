<?php

/**
 * Counts of the detailed log, for the page of the statistics.
 *
 * @author    3liz
 * @copyright 2027 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\Logger;

class Statistics
{
    /** Addresses located for the map: the most frequent ones */
    public const MAX_IPS = 5000;

    /** Columns of the export */
    protected const COLUMNS = array('id', 'log_key', 'log_timestamp', 'log_user', 'log_content', 'log_repository', 'log_project', 'log_ip');

    /** @var \jDbConnection */
    protected $cnx;

    /** @var string */
    protected $table;

    /**
     * @param \jDbConnection $cnx connection with the profile of the log
     */
    public function __construct($cnx)
    {
        $this->cnx = $cnx;
        $this->table = $cnx->prefixTable('log_detail');
    }

    /**
     * The values of the whole log, to choose in the filters.
     *
     * @return array{keys: string[], repositories: string[], maps: string[], users: string[]}
     */
    public function choices(): array
    {
        $choices = array('keys' => array(), 'repositories' => array(), 'maps' => array(), 'users' => array());
        foreach ($this->rows('SELECT DISTINCT log_key, log_repository, log_project FROM '.$this->table) as $row) {
            $choices['keys'][] = (string) $row->log_key;
            $choices['repositories'][] = (string) $row->log_repository;
            if ((string) $row->log_project !== '') {
                $choices['maps'][] = $row->log_repository.'/'.$row->log_project;
            }
        }
        foreach ($this->rows('SELECT DISTINCT log_user FROM '.$this->table) as $row) {
            $choices['users'][] = (string) $row->log_user;
        }

        return array_map(static function ($values) {
            $values = array_values(array_unique(array_filter($values, static fn ($value) => $value !== '')));
            natcasesort($values);

            return array_values($values);
        }, $choices);
    }

    /**
     * @return array{total: int, maps: int, mapsAnonymous: int, users: int, first: null|string, last: null|string}
     */
    public function totals(StatisticsFilter $filter): array
    {
        $row = $this->rows('SELECT COUNT(*) AS total,'
            .' SUM(CASE WHEN log_key = \'viewmap\' THEN 1 ELSE 0 END) AS maps,'
            .' SUM(CASE WHEN log_key = \'viewmap\' AND COALESCE(log_user, \'\') = \'\' THEN 1 ELSE 0 END) AS maps_anonymous,'
            .' COUNT(DISTINCT CASE WHEN log_user <> \'\' THEN log_user END) AS users,'
            .' MIN(log_timestamp) AS first_time, MAX(log_timestamp) AS last_time'
            .$this->from($filter))[0];

        return array(
            'total' => (int) $row->total,
            'maps' => (int) $row->maps,
            'mapsAnonymous' => (int) $row->maps_anonymous,
            'users' => (int) $row->users,
            'first' => $row->first_time ? substr($row->first_time, 0, 10) : null,
            'last' => $row->last_time ? substr($row->last_time, 0, 10) : null,
        );
    }

    /**
     * The counts by day, for each key.
     *
     * @return array<string, array<string, int>> the days, as Y-m-d, by key
     */
    public function days(StatisticsFilter $filter): array
    {
        $day = $this->timestampPart(1, 10);
        $keys = array();
        foreach ($this->rows('SELECT log_key, '.$day.' AS log_day, COUNT(*) AS total'
            .$this->from($filter).' AND log_timestamp IS NOT NULL GROUP BY log_key, '.$day.' ORDER BY '.$day) as $row) {
            $keys[$row->log_key][$row->log_day] = (int) $row->total;
        }

        return $keys;
    }

    /**
     * The counts by hour of each day of the week.
     *
     * @return array<int, int[]> the hours of Monday first
     */
    public function hours(StatisticsFilter $filter): array
    {
        $day = $this->timestampPart(1, 10);
        $hour = $this->timestampPart(12, 2);
        $hours = array_fill(0, 7, array_fill(0, 24, 0));
        foreach ($this->rows('SELECT '.$day.' AS log_day, '.$hour.' AS log_hour, COUNT(*) AS total'
            .$this->from($filter).' AND log_timestamp IS NOT NULL GROUP BY '.$day.', '.$hour) as $row) {
            $weekday = (int) (new \DateTime($row->log_day))->format('N') - 1;
            $hours[$weekday][(int) $row->log_hour] += (int) $row->total;
        }

        return $hours;
    }

    /**
     * The first day of the whole log: there is nothing to compare with before it.
     *
     * @return null|string the day, as Y-m-d
     */
    public function firstDay(): ?string
    {
        $day = '';
        foreach ($this->rows('SELECT MIN(log_timestamp) AS first_time FROM '.$this->table) as $row) {
            $day = substr((string) $row->first_time, 0, 10);
        }

        return $day ?: null;
    }

    /**
     * The last day each map was opened, in the whole log.
     *
     * @return array<string, string> the day, as Y-m-d, by repository/project
     */
    public function lastOpenings(): array
    {
        $days = array();
        foreach ($this->rows('SELECT log_repository, log_project, MAX(log_timestamp) AS last_time FROM '.$this->table
            .' WHERE log_key = \'viewmap\' AND log_project <> \'\' GROUP BY log_repository, log_project') as $row) {
            $days[$row->log_repository.'/'.$row->log_project] = substr((string) $row->last_time, 0, 10);
        }

        return $days;
    }

    /**
     * The counts by key, repository, map or user, the highest first.
     *
     * @param string $by key, repository, map or user
     *
     * @return array<int, array{value: string, count: int}> the value is the one of the filter
     */
    public function countBy(StatisticsFilter $filter, string $by): array
    {
        $columns = array(
            'key' => array('log_key'),
            'repository' => array('log_repository'),
            'map' => array('log_repository', 'log_project'),
            'user' => array('log_user'),
        )[$by];
        $counts = array();
        foreach ($this->rows('SELECT '.implode(', ', $columns).', COUNT(*) AS total'.$this->from($filter)
            .' GROUP BY '.implode(', ', $columns)) as $row) {
            $value = (string) $row->{end($columns)};
            if ($value === '') {
                $value = StatisticsFilter::NONE;
            } elseif ($by === 'map') {
                $value = $row->log_repository.'/'.$value;
            }
            // NULL and the empty text are the same value
            $counts[$value] = ($counts[$value] ?? 0) + (int) $row->total;
        }
        uksort($counts, static fn ($a, $b) => $counts[$b] <=> $counts[$a] ?: strnatcasecmp((string) $a, (string) $b));
        $result = array();
        foreach ($counts as $value => $count) {
            $result[] = array('value' => (string) $value, 'count' => $count);
        }

        return $result;
    }

    /**
     * The records by IP address, the highest first.
     *
     * @return array<string, int>
     */
    public function ips(StatisticsFilter $filter): array
    {
        $ips = array();
        foreach ($this->rows('SELECT log_ip, COUNT(*) AS total'.$this->from($filter)
            .' AND log_ip <> \'\' GROUP BY log_ip ORDER BY COUNT(*) DESC LIMIT '.self::MAX_IPS) as $row) {
            $ips[(string) $row->log_ip] = (int) $row->total;
        }

        return $ips;
    }

    /**
     * Write the records in CSV, the oldest first.
     *
     * @param resource $file
     */
    public function export(StatisticsFilter $filter, $file): void
    {
        // Without this mark, Excel does not read the accents
        fwrite($file, "\xEF\xBB\xBF");
        fputcsv($file, self::COLUMNS, ';', '"', '');
        foreach ($this->cnx->query('SELECT '.implode(', ', self::COLUMNS).$this->from($filter).' ORDER BY id') as $row) {
            $values = array();
            foreach (self::COLUMNS as $column) {
                $value = (string) $row->{$column};
                // A spreadsheet must not run a text as a formula
                $values[] = preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
            }
            fputcsv($file, $values, ';', '"', '');
        }
    }

    /**
     * A part of the text of the date, which is the same in PostgreSQL, MySQL and SQLite.
     */
    protected function timestampPart(int $start, int $length): string
    {
        return 'SUBSTR(CAST(log_timestamp AS CHAR(19)), '.$start.', '.$length.')';
    }

    protected function from(StatisticsFilter $filter): string
    {
        return ' FROM '.$this->table.' WHERE '.$filter->toSql(fn ($text) => $this->cnx->quote($text));
    }

    /**
     * @return object[]
     */
    protected function rows(string $sql): array
    {
        $rows = array();
        foreach ($this->cnx->query($sql) as $row) {
            $rows[] = $row;
        }

        return $rows;
    }
}
