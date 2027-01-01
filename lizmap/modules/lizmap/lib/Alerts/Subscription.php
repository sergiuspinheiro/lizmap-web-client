<?php

/**
 * What a visitor asks to receive the new features of a zone by email.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\Alerts;

use Lizmap\Request\SiteInfo;

class Subscription
{
    /** The distances proposed around the place, in meters */
    public const RADIUSES = array(250, 500, 1000, 2000, 5000);

    /** The distance proposed first */
    public const DEFAULT_RADIUS = 500;

    /** Maximum number of confirmed subscriptions of an email address */
    public const MAX_BY_EMAIL = 10;

    /** Maximum number of subscriptions of an address waiting for a confirmation: they send it emails */
    public const MAX_PENDING_BY_EMAIL = 3;

    /** Time given to confirm a subscription, then deleted */
    public const CONFIRMATION_DELAY = '+2 days';

    /** Duration of a subscription, then deleted */
    public const DURATION = '+2 years';

    /** Time before the end when the visitor is asked to renew the subscription */
    public const RENEWAL_DELAY = '+30 days';

    /** Maximum number of features described in an email */
    public const MAX_FEATURES = 50;

    /** Number of attributes of a feature in an email */
    public const MAX_ATTRIBUTES = 4;

    /**
     * Check the values typed by the visitor.
     *
     * @param array $values    email, lon, lat, radius and sources (identifiers separated by commas)
     * @param int[] $available the identifiers of the sources the visitor can choose
     *
     * @return null|array{email: string, lon: float, lat: float, radius: int, sources: int[]} null when they are not valid
     */
    public static function normalize(array $values, array $available): ?array
    {
        $email = trim((string) ($values['email'] ?? ''));
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        $place = SiteInfo::point($values['lon'] ?? null, $values['lat'] ?? null);
        $radius = (int) ($values['radius'] ?? 0);
        $sources = array_values(array_intersect($available, array_map('intval', explode(',', (string) ($values['sources'] ?? '')))));
        if ($place === null || !in_array($radius, self::RADIUSES, true) || !$sources) {
            return null;
        }
        // About one meter: more is useless, and the place says where someone lives
        list($lon, $lat) = $place['coordinates'];

        return array(
            'email' => mb_strtolower($email),
            'lon' => round($lon, 5),
            'lat' => round($lat, 5),
            'radius' => $radius,
            'sources' => $sources,
        );
    }

    /**
     * @param mixed $token
     */
    public static function isToken($token): bool
    {
        return is_string($token) && preg_match('/^[0-9a-f]{48}$/', $token);
    }

    /**
     * The new features among the ones of a layer.
     *
     * @param string[] $keys the identifiers of the features of the layer
     * @param string[] $seen the identifiers already seen
     *
     * @return array{new: string[], removed: string[]}
     */
    public static function compare(array $keys, array $seen): array
    {
        $keys = array_fill_keys($keys, true);
        $seen = array_fill_keys($seen, true);

        return array(
            'new' => array_map('strval', array_keys(array_diff_key($keys, $seen))),
            'removed' => array_map('strval', array_keys(array_diff_key($seen, $keys))),
        );
    }

    /**
     * Add features to the ones waiting to be sent.
     *
     * @param null|string $pending the JSON of the features waiting
     * @param array[]     $items   source, text and extent
     *
     * @return string the JSON: items, limited, and count of all of them
     */
    public static function addPending($pending, array $items): string
    {
        $data = json_decode((string) $pending, true) ?: array('count' => 0, 'items' => array());

        return json_encode(array(
            'count' => $data['count'] + count($items),
            'items' => array_slice(array_merge($data['items'], $items), 0, self::MAX_FEATURES),
        ));
    }

    /**
     * Is a subscription near its end: it can be renewed.
     *
     * @param object $subscription confirmed and expires
     * @param int    $now          a timestamp
     */
    public static function isEnding($subscription, $now): bool
    {
        return (int) $subscription->confirmed && strtotime($subscription->expires) <= strtotime(self::RENEWAL_DELAY, $now);
    }

    /**
     * A feature described on one line, from its first attributes with a value.
     *
     * @param array<array{label: string, value: string}> $attributes
     */
    public static function describe(array $attributes): string
    {
        return implode('; ', array_map(static function ($attribute) {
            $value = trim(preg_replace('/\s+/u', ' ', strip_tags($attribute['value'])));

            return $attribute['label'].': '.mb_strimwidth($value, 0, 200, '…');
        }, array_slice($attributes, 0, self::MAX_ATTRIBUTES)));
    }

    /**
     * The view of a feature in a map, as the hash of a Lizmap permalink.
     *
     * @param null|float[] $extent the extent of the feature, in EPSG:4326
     */
    public static function hash($extent): string
    {
        if (!$extent) {
            return '';
        }
        // A point needs some context
        $margin = max(0.002, ($extent[2] - $extent[0]) / 5, ($extent[3] - $extent[1]) / 5);

        return '#'.implode(',', array_map(static fn ($value) => sprintf('%.6F', $value), array(
            $extent[0] - $margin, $extent[1] - $margin, $extent[2] + $margin, $extent[3] + $margin,
        )));
    }
}
