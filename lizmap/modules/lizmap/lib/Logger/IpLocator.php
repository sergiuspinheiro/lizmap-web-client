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
     * Group the addresses by place.
     *
     * @param array<string, int> $ips the number of records of each address
     *
     * @return array{places: array<int, array<string, mixed>>, internal: int, unknown: int} the records of each place,
     *                                                                                      of the local network, and without a place
     */
    public function places(array $ips): array
    {
        $places = array();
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
            $id = implode('|', array($place['country'], $place['region'], $place['city']));
            $places[$id] = $places[$id] ?? $place + array('count' => 0, 'ipCount' => 0, 'ips' => array());
            $places[$id]['count'] += $count;
            ++$places[$id]['ipCount'];
            if (count($places[$id]['ips']) < self::MAX_IPS_BY_PLACE) {
                $places[$id]['ips'][] = array('ip' => $ip, 'count' => $count);
            }
        }
        usort($places, static fn ($a, $b) => $b['count'] <=> $a['count']);

        return array('places' => $places, 'internal' => $internal, 'unknown' => $unknown);
    }

    /**
     * @param mixed $item part of a record, with its names by language
     */
    protected function name($item): string
    {
        $names = $item['names'] ?? array();

        return (string) ($names[$this->lang] ?? $names['en'] ?? '');
    }
}
