<?php

/**
 * Approximate places of IP addresses, read in a file of the server: the
 * addresses of the visitors are not sent to another service.
 *
 * @author    3liz
 * @copyright 2027 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\Logger;

use MaxMind\Db\Reader;

class IpLocator
{
    /** Addresses listed for each place */
    protected const MAX_IPS_BY_PLACE = 20;

    /** @var Reader */
    protected $reader;

    /** @var string language of the names */
    protected $lang;

    /**
     * @param string $path file in the MMDB format, with the cities
     *
     * @throws \Exception when the file cannot be read
     */
    public function __construct(string $path, string $lang = 'en')
    {
        $this->reader = new Reader($path);
        $this->lang = $lang;
    }

    /**
     * The file of this site, installed by the command logs:geoip.
     */
    public static function sitePath(): string
    {
        return \jApp::varPath('geoip/ip-city.mmdb');
    }

    /**
     * The locator of this site.
     *
     * @return null|self null when the file or the library is not installed
     */
    public static function ofSite(string $lang): ?self
    {
        if (!is_readable(self::sitePath()) || !class_exists(Reader::class)) {
            return null;
        }

        try {
            return new self(self::sitePath(), $lang);
        } catch (\Exception $e) {
            \jLog::logEx($e, 'error');

            return null;
        }
    }

    /**
     * Is it an address of the local network, which has no place.
     */
    public static function isInternal(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP) !== false
            && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }

    public function databaseType(): string
    {
        return $this->reader->metadata()->databaseType;
    }

    /**
     * @return null|array{lon: float, lat: float, city: string, region: string, country: string}
     */
    public function locate(string $ip): ?array
    {
        try {
            $record = $this->reader->get($ip);
        } catch (\Exception $e) {
            // Not an address, or IPv6 in a file of IPv4
            return null;
        }
        if (!isset($record['location']['longitude'], $record['location']['latitude'])) {
            return null;
        }

        return array(
            'lon' => round((float) $record['location']['longitude'], 4),
            'lat' => round((float) $record['location']['latitude'], 4),
            'city' => $this->name($record['city'] ?? null),
            'region' => $this->name($record['subdivisions'][0] ?? null),
            'country' => $this->name($record['country'] ?? null),
        );
    }

    /**
     * Group the addresses by region and by country: the cities given for an address
     * are often wrong, because they are the ones of the equipment of the operator.
     *
     * @param array<string, int> $ips the number of records of each address
     *
     * @return array{regions: array<int, array<string, mixed>>, countries: array<int, array<string, mixed>>, internal: int, unknown: int}
     *                                                                                                                                    the places, and the records of the local network and without a place
     */
    public function places(array $ips): array
    {
        $regions = $countries = array();
        $internal = $unknown = 0;
        foreach ($ips as $ip => $count) {
            $ip = (string) $ip;
            if (self::isInternal($ip)) {
                $internal += $count;

                continue;
            }
            $place = $this->locate($ip);
            if (!$place) {
                $unknown += $count;

                continue;
            }
            $country = array('region' => '', 'country' => $place['country']);
            self::add($countries, $country, $place, $ip, $count);
            self::add($regions, array('region' => $place['region']) + $country, $place, $ip, $count);
        }

        return array(
            'regions' => self::sorted($regions), 'countries' => self::sorted($countries),
            'internal' => $internal, 'unknown' => $unknown,
        );
    }

    /**
     * Add an address to its group.
     *
     * @param array<string, array<string, mixed>> $groups the groups
     * @param array<string, string>               $names  the names of the group
     * @param array<string, mixed>                $place  the place of the address
     */
    protected static function add(array &$groups, array $names, array $place, string $ip, int $count): void
    {
        $id = implode('|', $names);
        $group = $groups[$id] ?? $names + array('lon' => 0, 'lat' => 0, 'count' => 0, 'ipCount' => 0, 'ips' => array());
        // The place of the group is the one of most of its records, never in the sea between two of them
        $position = $place['region'].'|'.$place['city'];
        $group['positions'][$position] = ($group['positions'][$position] ?? 0) + $count;
        if ($group['positions'][$position] >= max($group['positions'])) {
            $group['lon'] = $place['lon'];
            $group['lat'] = $place['lat'];
        }
        $group['count'] += $count;
        ++$group['ipCount'];
        if (count($group['ips']) < self::MAX_IPS_BY_PLACE) {
            $group['ips'][] = array('ip' => $ip, 'count' => $count);
        }
        $groups[$id] = $group;
    }

    /**
     * @param array<string, array<string, mixed>> $groups
     *
     * @return array<int, array<string, mixed>> the groups with the most records first
     */
    protected static function sorted(array $groups): array
    {
        usort($groups, static fn ($a, $b) => $b['count'] <=> $a['count']);

        return array_map(static function ($group) {
            unset($group['positions']);

            return $group;
        }, $groups);
    }

    /**
     * @param mixed $item part of a record, with its names by language
     */
    protected function name($item): string
    {
        $names = $item['names'] ?? array();

        foreach ($names as $lang => $name) {
            // Portuguese is only given as pt-BR, for example
            if (strtok((string) $lang, '-') === $this->lang) {
                return (string) $name;
            }
        }

        return (string) ($names['en'] ?? '');
    }
}
