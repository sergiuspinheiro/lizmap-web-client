<?php

/**
 * The areas reached from a place in a number of minutes, on foot, by bicycle or
 * by car, computed by a routing service: Valhalla, installed on the server of the
 * organisation, or openrouteservice.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      https://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\Routing;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

class IsochroneService
{
    public const DEFAULT_PROVIDER = 'valhalla';

    /** The services: default URL, needs a key, and what must be cited with the result */
    public const PROVIDERS = array(
        'valhalla' => array('url' => '', 'key' => false, 'attribution' => '© OpenStreetMap contributors'),
        'openrouteservice' => array(
            'url' => 'https://api.openrouteservice.org',
            'key' => true,
            'attribution' => '© openrouteservice.org by HeiGIT | Map data © OpenStreetMap contributors',
        ),
    );

    /** The means of transport, with their name in each service */
    public const MODES = array(
        'walk' => array('valhalla' => 'pedestrian', 'openrouteservice' => 'foot-walking'),
        'bicycle' => array('valhalla' => 'bicycle', 'openrouteservice' => 'cycling-regular'),
        'car' => array('valhalla' => 'auto', 'openrouteservice' => 'driving-car'),
    );

    /** Maximum number of minutes: the limit of openrouteservice for the cars */
    public const MAX_MINUTES = 60;

    /** Maximum number of areas of a request: Valhalla accepts 4 */
    public const MAX_AREAS = 4;

    /** Maximum size of an answer, in bytes */
    protected const MAX_ANSWER_SIZE = 20000000;

    /** @var string a key of PROVIDERS */
    protected $provider;

    /** @var string */
    protected $url;

    /** @var string */
    protected $apiKey;

    /**
     * @param array $config the settings: provider, url and apiKey
     */
    public function __construct(array $config)
    {
        $this->provider = self::providerOf($config);
        $this->url = self::urlOf($config);
        $this->apiKey = trim((string) ($config['apiKey'] ?? ''));
    }

    /**
     * @param array $config the settings
     *
     * @return string the provider, a key of PROVIDERS
     */
    public static function providerOf(array $config)
    {
        $provider = (string) ($config['provider'] ?? '');

        return array_key_exists($provider, self::PROVIDERS) ? $provider : self::DEFAULT_PROVIDER;
    }

    /**
     * @param array $config the settings
     *
     * @return string the URL of the service, empty if it is not set
     */
    public static function urlOf(array $config)
    {
        return rtrim(trim((string) ($config['url'] ?? '')) ?: self::PROVIDERS[self::providerOf($config)]['url'], '/');
    }

    /**
     * Can the service be used: it has its URL, and its key if it needs one.
     * An openrouteservice installed on another server has no key.
     *
     * @return bool
     */
    public function isConfigured()
    {
        $provider = self::PROVIDERS[$this->provider];

        return $this->url !== '' && ($this->apiKey !== '' || !$provider['key'] || $this->url !== $provider['url']);
    }

    /**
     * @return string what must be cited with the result
     */
    public function attribution()
    {
        return self::PROVIDERS[$this->provider]['attribution'];
    }

    /**
     * Read the minutes of a request.
     *
     * @param mixed $value the numbers, separated by commas
     *
     * @return null|list<int> the minutes, ascending and without duplicates, null if they are not valid
     */
    public static function parseMinutes($value)
    {
        $minutes = array();
        foreach (explode(',', (string) $value) as $item) {
            $item = trim($item);
            if (!ctype_digit($item) || strlen($item) > 3 || (int) $item < 1 || (int) $item > self::MAX_MINUTES) {
                return null;
            }
            $minutes[] = (int) $item;
        }
        $minutes = array_values(array_unique($minutes));
        sort($minutes);

        return count($minutes) <= self::MAX_AREAS ? $minutes : null;
    }

    /**
     * The areas reached from a place.
     *
     * @param float     $lon     the longitude
     * @param float     $lat     the latitude
     * @param string    $mode    a key of MODES
     * @param list<int> $minutes the minutes, from parseMinutes()
     *
     * @return list<array{minutes: int, geometry: array}> the areas in EPSG:4326, the smallest first
     *
     * @throws IsochroneException
     */
    public function areas($lon, $lat, $mode, array $minutes)
    {
        $request = $this->request($lon, $lat, $mode, $minutes);
        list($status, $body) = $this->post($request['url'], $request['headers'], $request['body']);
        $data = json_decode($body, true);
        if ($status !== 200) {
            throw $this->serviceError($status, is_array($data) ? $data : array());
        }

        return $this->parse(is_array($data) ? $data : array(), $minutes);
    }

    /**
     * The HTTP request to the service.
     *
     * @param float     $lon     the longitude
     * @param float     $lat     the latitude
     * @param string    $mode    a key of MODES
     * @param list<int> $minutes the minutes
     *
     * @return array{url: string, headers: array<string, string>, body: array}
     */
    public function request($lon, $lat, $mode, array $minutes)
    {
        $profile = self::MODES[$mode][$this->provider];
        // About 1 m: enough for a road network
        $lon = round($lon, 5);
        $lat = round($lat, 5);

        if ($this->provider === 'openrouteservice') {
            return array(
                'url' => $this->url.'/v2/isochrones/'.$profile.'/geojson',
                'headers' => $this->apiKey !== '' ? array('Authorization' => $this->apiKey) : array(),
                'body' => array(
                    'locations' => array(array($lon, $lat)),
                    'range_type' => 'time',
                    'range' => array_map(static function ($value) {
                        return $value * 60;
                    }, $minutes),
                ),
            );
        }

        return array(
            'url' => $this->url.'/isochrone',
            // A proxy in front of Valhalla can need a key
            'headers' => $this->apiKey !== '' ? array('Authorization' => 'Bearer '.$this->apiKey) : array(),
            'body' => array(
                'locations' => array(array('lon' => $lon, 'lat' => $lat)),
                'costing' => $profile,
                'contours' => array_map(static function ($value) {
                    return array('time' => $value);
                }, $minutes),
                'polygons' => true,
                // Without the small islands around the area
                'denoise' => 0.5,
                // The position found on the roads: without it, the place is far from any road
                'show_locations' => true,
            ),
        );
    }

    /**
     * Read the areas of an answer.
     *
     * @param array     $data    the GeoJSON of the service
     * @param list<int> $minutes the minutes asked
     *
     * @return list<array{minutes: int, geometry: array}> the areas, the smallest first
     *
     * @throws IsochroneException
     */
    public function parse(array $data, array $minutes)
    {
        $areas = array();
        foreach (is_array($data['features'] ?? null) ? $data['features'] : array() as $feature) {
            $geometry = $feature['geometry'] ?? null;
            $properties = $feature['properties'] ?? array();
            if (($properties['type'] ?? '') === 'snapped' && empty($geometry['coordinates'])) {
                throw new IsochroneException('noroad', 'No road near the place');
            }
            if (!in_array($geometry['type'] ?? '', array('Polygon', 'MultiPolygon'), true) || empty($geometry['coordinates'])) {
                continue;
            }
            // Minutes for Valhalla, seconds for openrouteservice
            $value = $this->provider === 'valhalla' ? ($properties['contour'] ?? null) : ($properties['value'] ?? 0) / 60;
            if (is_numeric($value) && in_array((int) round($value), $minutes, true)) {
                // The attributes are the ones of the service: only the geometry is kept
                $areas[(int) round($value)] = array(
                    'minutes' => (int) round($value),
                    'geometry' => array('type' => $geometry['type'], 'coordinates' => $geometry['coordinates']),
                );
            }
        }
        if (count($areas) === 0) {
            throw new IsochroneException('error', 'The answer of the routing service has no area');
        }
        ksort($areas);

        return array_values($areas);
    }

    /**
     * The error of an answer of the service.
     *
     * @param int   $status the HTTP status
     * @param array $data   the JSON answer
     *
     * @return IsochroneException
     */
    public function serviceError($status, array $data)
    {
        $error = $data['error'] ?? '';
        $message = is_array($error) ? ($error['message'] ?? '') : $error;
        $message = is_scalar($message) ? mb_substr((string) $message, 0, 500) : '';
        $reason = 'error';
        if ($status === 401 || $status === 403) {
            $reason = 'key';
        } elseif ($status === 429 || $status === 503) {
            $reason = 'busy';
        } elseif (preg_match('/exceed|maximum|greater than/i', $message)) {
            $reason = 'limit';
        } elseif (preg_match('/no suitable edges|no path|could not find|unable to build an isochrone/i', $message)) {
            $reason = 'noroad';
        }

        return new IsochroneException($reason, 'The routing service answered '.$status.' '.$message);
    }

    /**
     * @param string                $url     the URL
     * @param array<string, string> $headers the HTTP headers
     * @param array                 $body    the JSON request
     *
     * @return array{0: int, 1: string} the HTTP status and the answer
     *
     * @throws IsochroneException if the service does not answer
     */
    protected function post($url, array $headers, array $body)
    {
        try {
            $response = (new Client(array(
                'timeout' => 30,
                'connect_timeout' => 5,
                'http_errors' => false,
                // The key must not follow a redirection to another server
                'allow_redirects' => false,
            )))->post($url, array('json' => $body, 'headers' => $headers));
            $content = '';
            $stream = $response->getBody();
            while (!$stream->eof()) {
                $content .= $stream->read(65536);
                if (strlen($content) > self::MAX_ANSWER_SIZE) {
                    throw new IsochroneException('error', 'The answer of the routing service is too large');
                }
            }
        } catch (GuzzleException $e) {
            throw new IsochroneException('unreachable', 'The routing service cannot be reached: '.$e->getMessage());
        }

        return array($response->getStatusCode(), $content);
    }
}
