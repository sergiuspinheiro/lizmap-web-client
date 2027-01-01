<?php

/**
 * How long the contributions of a participation are kept.
 *
 * Without a deadline, they stay as the history of the participation.
 *
 * @author    3liz
 * @copyright 2027 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\Participation;

class Retention
{
    /** The deadlines proposed, in months after the last day of the participation */
    public const MONTHS = array(6, 12, 24, 36, 60, 120);

    /**
     * @param mixed $value
     *
     * @return null|int the number of months, null to keep without a deadline
     */
    public static function months($value): ?int
    {
        return is_numeric($value) && in_array((int) $value, self::MONTHS, true) ? (int) $value : null;
    }

    /**
     * The last day the contributions are kept.
     *
     * @param null|string $closes the last day of the participation, as Y-m-d
     * @param mixed       $months
     *
     * @return null|string as Y-m-d, null when there is no deadline
     */
    public static function lastDay($closes, $months): ?string
    {
        $months = self::months($months);
        if (!$closes || $months === null) {
            return null;
        }
        $first = new \DateTimeImmutable(substr($closes, 0, 7).'-01 +'.$months.' months');
        // Six months after the 31st of August is the last day of February
        $day = min((int) substr($closes, 8, 2), (int) $first->format('t'));

        return $first->format('Y-m-').sprintf('%02d', $day);
    }

    /**
     * Is the deadline over.
     *
     * @param null|string $closes the last day of the participation, as Y-m-d
     * @param mixed       $months
     * @param string      $today  as Y-m-d
     */
    public static function isOver($closes, $months, $today): bool
    {
        $lastDay = self::lastDay($closes, $months);

        return $lastDay !== null && $today > $lastDay;
    }

    /**
     * Check the deadlines chosen.
     *
     * @param null|string $closes  the last day of the participation, as Y-m-d
     * @param mixed       $all     the months all the contributions are kept
     * @param mixed       $private the months what is not public is kept
     * @param string      $today   as Y-m-d
     *
     * @return null|string nolastday when there is nothing to count the months from,
     *                     past when something would be deleted right away
     */
    public static function error($closes, $all, $private, $today): ?string
    {
        if (!$closes) {
            return self::months($all) !== null || self::months($private) !== null ? 'nolastday' : null;
        }

        return self::isOver($closes, $all, $today) || self::isOver($closes, $private, $today) ? 'past' : null;
    }
}
