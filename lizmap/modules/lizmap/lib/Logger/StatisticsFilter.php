<?php

/**
 * The records of the log chosen in the page of the statistics.
 *
 * @author    3liz
 * @copyright 2027 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\Logger;

class StatisticsFilter
{
    /** Value of a filter for the records without a user, a repository or a map */
    public const NONE = '(none)';

    /** The periods offered, in days except for the last three */
    public const PERIODS = array('7', '30', '90', '365', 'year', 'all', 'custom');

    public const DEFAULT_PERIOD = '30';

    /** @var string one of PERIODS */
    public $period;

    /** @var null|string first day, as Y-m-d */
    public $from;

    /** @var null|string last day, included, as Y-m-d */
    public $to;

    /** @var string key of the log, empty for all */
    public $key = '';

    /** @var string key of the repository, empty for all */
    public $repository = '';

    /** @var string repository/project, empty for all */
    public $map = '';

    /** @var string login, empty for all */
    public $user = '';

    /**
     * @param array<string, mixed> $params the parameters of the request: period, from, to, key, repository, map and user
     * @param string               $today  the current day, as Y-m-d
     */
    public function __construct(array $params, string $today)
    {
        foreach (array('key', 'repository', 'map', 'user') as $name) {
            $value = $params[$name] ?? '';
            $this->{$name} = is_string($value) ? trim($value) : '';
        }
        $from = self::day($params['from'] ?? null);
        $to = self::day($params['to'] ?? null);
        $period = $params['period'] ?? '';
        if (!in_array($period, self::PERIODS, true)) {
            $period = $from || $to ? 'custom' : self::DEFAULT_PERIOD;
        }
        if ($period === 'custom') {
            // The days chosen in the wrong order are the same period
            if ($from && $to && $from > $to) {
                list($from, $to) = array($to, $from);
            }
        } elseif ($period === 'all') {
            $from = $to = null;
        } else {
            $to = $today;
            $from = $period === 'year' ? substr($today, 0, 4).'-01-01' : self::addDays($today, 1 - (int) $period);
        }
        $this->period = $period;
        $this->from = $from;
        $this->to = $to;
    }

    /**
     * The same filter on the days just before, as many as in the period.
     *
     * @return null|self null when the period has no beginning or no end
     */
    public function previous(): ?self
    {
        if (!$this->from || !$this->to) {
            return null;
        }
        $length = (int) (new \DateTime($this->from))->diff(new \DateTime($this->to))->days + 1;
        $previous = clone $this;
        $previous->period = 'custom';
        $previous->from = self::addDays($this->from, -$length);
        $previous->to = self::addDays($this->from, -1);

        return $previous;
    }

    /**
     * The same filter on the days before, beginning on the same day of the week: two lines
     * over each other would otherwise compare a Saturday with a Thursday.
     *
     * @return null|self null when the period has no beginning or no end
     */
    public function sameWeekdaysBefore(): ?self
    {
        $previous = $this->previous();
        if ($previous) {
            $length = (new \DateTime($this->from))->diff(new \DateTime($this->to))->days + 1;
            $shift = (int) ceil($length / 7) * 7;
            $previous->from = self::addDays($this->from, -$shift);
            $previous->to = self::addDays($this->to, -$shift);
        }

        return $previous;
    }

    /**
     * The same filter without the current day, which is not over and would look like a fall.
     *
     * @param string $today the current day, as Y-m-d
     *
     * @return null|self null when there is no other day
     */
    public function complete(string $today): ?self
    {
        $complete = clone $this;
        if (!$this->to || $this->to >= $today) {
            $complete->period = 'custom';
            $complete->to = self::addDays($today, -1);
        }

        return $complete->from && $complete->from > $complete->to ? null : $complete;
    }

    /**
     * The same filter with all the values of one name: a list keeps its other items when one is chosen.
     *
     * @param string $name key, repository, map or user
     */
    public function without(string $name): self
    {
        $filter = clone $this;
        $filter->{$name} = '';

        return $filter;
    }

    /**
     * The same filter with a first and a last day.
     */
    public function between(?string $from, ?string $to): self
    {
        $filter = clone $this;
        $filter->from = $this->from ?? $from;
        $filter->to = $this->to ?? $to;

        return $filter;
    }

    /**
     * The SQL condition on the table log_detail.
     *
     * @param callable(string): string $quote quotes a text for the database
     */
    public function toSql(callable $quote): string
    {
        $conditions = array('1 = 1');
        if ($this->from) {
            $conditions[] = 'log_timestamp >= '.$quote($this->from.' 00:00:00');
        }
        if ($this->to) {
            $conditions[] = 'log_timestamp < '.$quote(self::addDays($this->to, 1).' 00:00:00');
        }
        $equals = array('log_key' => $this->key, 'log_repository' => $this->repository, 'log_user' => $this->user);
        if ($this->map === self::NONE) {
            $equals['log_project'] = self::NONE;
        } elseif ($this->map !== '') {
            $parts = explode('/', $this->map, 2);
            $conditions[] = 'log_repository = '.$quote($parts[0]);
            $conditions[] = 'log_project = '.$quote($parts[1] ?? '');
        }
        foreach ($equals as $column => $value) {
            if ($value === self::NONE) {
                $conditions[] = 'COALESCE('.$column.', \'\') = \'\'';
            } elseif ($value !== '') {
                $conditions[] = $column.' = '.$quote($value);
            }
        }

        return implode(' AND ', $conditions);
    }

    /**
     * The parameters of the address giving the same filter.
     *
     * @return array<string, string>
     */
    public function toParams(): array
    {
        $params = array('period' => $this->period);
        if ($this->period === 'custom') {
            $params += array('from' => (string) $this->from, 'to' => (string) $this->to);
        }

        return array_filter($params + array(
            'key' => $this->key,
            'repository' => $this->repository,
            'map' => $this->map,
            'user' => $this->user,
        ), static fn ($value) => $value !== '');
    }

    /**
     * @param mixed $value
     *
     * @return null|string the day, null when it is not one
     */
    protected static function day($value): ?string
    {
        if (!is_string($value) || !preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $value, $parts)) {
            return null;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $value : null;
    }

    protected static function addDays(string $day, int $days): string
    {
        return (new \DateTime($day))->modify($days.' days')->format('Y-m-d');
    }
}
