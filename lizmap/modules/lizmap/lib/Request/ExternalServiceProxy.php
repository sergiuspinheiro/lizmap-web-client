<?php

/**
 * Reads the capabilities and the features of an external service for the browser,
 * when the service does not allow requests from the Lizmap site (CORS).
 *
 * Only public addresses are read, never the QGIS Server of Lizmap nor
 * a host of the local network, and redirections are checked the same way.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\Request;

class ExternalServiceProxy
{
    /** Maximum size of an answer, in bytes */
    public const MAX_SIZE = 50 * 1024 * 1024;

    /** Maximum number of redirections followed */
    public const MAX_REDIRECTS = 5;

    /**
     * @var null|callable resolves a host name into its IP addresses, for the tests
     */
    protected $resolver;

    /**
     * @var string URL of the QGIS Server used by Lizmap
     */
    protected $qgisServerUrl;

    /**
     * @param string        $qgisServerUrl URL of the QGIS Server used by Lizmap, never read
     * @param null|callable $resolver      resolves a host name into its IP addresses
     */
    public function __construct($qgisServerUrl = '', $resolver = null)
    {
        $this->qgisServerUrl = (string) $qgisServerUrl;
        $this->resolver = $resolver;
    }

    /**
     * Check that an URL can be read: http or https, a public host, not the QGIS Server.
     *
     * @param string $url the URL
     *
     * @return null|string the reason why the URL can not be read, null if it can
     */
    public function refusal($url)
    {
        return $this->check($url)[0];
    }

    /**
     * Check an URL and give the IP addresses checked for its host.
     *
     * @param string $url the URL
     *
     * @return array{0: null|string, 1: list<string>} the reason why the URL can not be read (null if it can)
     *                                                and the public IP addresses of its host
     */
    protected function check($url)
    {
        $refusal = $this->checkUrl($url, $ips);

        return array($refusal, $refusal === null ? $ips : array());
    }

    /**
     * @param string       $url the URL
     * @param list<string> $ips the IP addresses of the host, set by the check
     *
     * @return null|string the reason why the URL can not be read, null if it can
     */
    protected function checkUrl($url, &$ips)
    {
        $ips = array();
        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return 'Invalid URL';
        }
        if (!in_array(strtolower($parts['scheme']), array('http', 'https'), true)) {
            return 'Only http and https URLs can be read';
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return 'URLs with credentials can not be read';
        }
        if (isset($parts['port']) && !self::isAllowedPort($parts['port'])) {
            return 'Only the ports 80, 443 and from 1024 can be read';
        }
        if ($this->qgisServerUrl !== '' && stripos($url, $this->qgisServerUrl) === 0) {
            return 'The QGIS Server can not be read this way';
        }

        $host = strtolower(trim($parts['host'], '[]'));
        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal')) {
            return 'Local hosts can not be read';
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) !== false ? array($host) : $this->resolve($host);
        if (!count($ips)) {
            return 'Unknown host '.$host;
        }
        foreach ($ips as $ip) {
            if (!self::isPublicIp($ip)) {
                return 'Hosts of the local network can not be read';
            }
        }

        return null;
    }

    /**
     * Ranges which are never read: private, loopback, link local, shared,
     * reserved, documentation, benchmark and multicast addresses (RFC 6890).
     */
    public const BLOCKED_RANGES = array(
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16',
        '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16',
        '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
        '::/128', '::1/128', '100::/64', '2001::/23', '2001:db8::/32', 'fc00::/7', 'fe80::/10',
        'fec0::/10', 'ff00::/8',
    );

    /**
     * Is an IP address public.
     *
     * IPv6 addresses carrying an IPv4 address (IPv4 mapped or compatible,
     * NAT64 and 6to4) are checked with the IPv4 address they carry, whatever
     * their spelling (::ffff:7f00:1 is 127.0.0.1).
     *
     * @param string $ip the IP address
     *
     * @return bool
     */
    public static function isPublicIp($ip)
    {
        $binary = @inet_pton(trim((string) $ip, '[]'));
        if ($binary === false) {
            return false;
        }
        if (strlen($binary) === 16) {
            $embedded = self::embeddedIpv4($binary);
            if ($embedded !== null) {
                return self::isPublicIp($embedded);
            }
        }
        foreach (self::BLOCKED_RANGES as $range) {
            if (self::inRange($binary, $range)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The IPv4 address carried by an IPv6 address.
     *
     * @param string $binary the IPv6 address, 16 bytes
     *
     * @return null|string the IPv4 address, null if none
     */
    protected static function embeddedIpv4($binary)
    {
        $first12 = substr($binary, 0, 12);
        // IPv4 mapped ::ffff:0:0/96, IPv4 compatible ::/96 (not :: and ::1),
        // IPv4 translated ::ffff:0:0:0/96, NAT64 64:ff9b::/96 and 64:ff9b:1::/48
        if ($first12 === str_repeat("\0", 10)."\xff\xff"
            || $first12 === str_repeat("\0", 8)."\xff\xff\0\0"
            || $first12 === "\0\x64\xff\x9b".str_repeat("\0", 8)
            || ($first12 === str_repeat("\0", 12) && ltrim(substr($binary, 12), "\0") !== '' && substr($binary, 12) !== "\0\0\0\1")) {
            return inet_ntop(substr($binary, 12));
        }
        if (substr($binary, 0, 6) === "\0\x64\xff\x9b\0\x01") {
            return inet_ntop(substr($binary, 12));
        }
        // 6to4 2002::/16
        if (substr($binary, 0, 2) === "\x20\x02") {
            return inet_ntop(substr($binary, 2, 4));
        }

        return null;
    }

    /**
     * Is an IP address in a range.
     *
     * @param string $binary the address, from inet_pton
     * @param string $range  the range, in CIDR notation
     *
     * @return bool
     */
    protected static function inRange($binary, $range)
    {
        list($subnet, $bits) = explode('/', $range);
        $subnet = inet_pton($subnet);
        if (strlen($subnet) !== strlen($binary)) {
            return false;
        }
        $bits = (int) $bits;
        $bytes = intdiv($bits, 8);
        if (substr($binary, 0, $bytes) !== substr($subnet, 0, $bytes)) {
            return false;
        }
        $rest = $bits % 8;
        if ($rest === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $rest)) & 0xFF;

        return (ord($binary[$bytes]) & $mask) === (ord($subnet[$bytes]) & $mask);
    }

    /**
     * Can a port be read: 80, 443, and the ports from 1024 (no mail, SSH or
     * database port of a remote host).
     *
     * @param int $port the port
     *
     * @return bool
     */
    public static function isAllowedPort($port)
    {
        $port = (int) $port;

        return $port === 80 || $port === 443 || ($port >= 1024 && $port <= 65535);
    }

    /**
     * IP addresses of a host.
     *
     * @param string $host the host name
     *
     * @return list<string>
     */
    protected function resolve($host)
    {
        if ($this->resolver) {
            return call_user_func($this->resolver, $host);
        }
        $ips = gethostbynamel($host) ?: array();
        $records = @dns_get_record($host, DNS_AAAA) ?: array();
        foreach ($records as $record) {
            if (isset($record['ipv6'])) {
                $ips[] = $record['ipv6'];
            }
        }

        return array_values(array_unique($ips));
    }

    /**
     * Read an URL, following the allowed redirections.
     *
     * @param string $url the URL
     *
     * @return array{0: int, 1: string, 2: string} the HTTP code, the content type and the body
     *
     * @throws \InvalidArgumentException when the URL, or a redirection, can not be read
     */
    public function read($url)
    {
        for ($i = 0; $i <= self::MAX_REDIRECTS; ++$i) {
            list($refusal, $ips) = $this->check($url);
            if ($refusal !== null) {
                throw new \InvalidArgumentException($refusal);
            }
            $this->checkedIps = $ips;
            $tooBig = false;
            $curl = array();
            $pin = $this->pin($url);
            if ($pin !== null) {
                // Connect to the address checked, not to a new answer of the DNS
                $curl[CURLOPT_RESOLVE] = array($pin);
            }
            try {
                list($body, $contentType, $code, $headers) = $this->request($url, $curl, $tooBig);
            } catch (\Throwable $e) {
                if ($tooBig) {
                    throw new \InvalidArgumentException('The answer of the service is too big');
                }

                throw $e;
            }
            if ($tooBig) {
                throw new \InvalidArgumentException('The answer of the service is too big');
            }
            if (in_array($code, array(301, 302, 303, 307, 308), true)) {
                $location = self::header($headers, 'Location');
                if ($location === '') {
                    break;
                }
                $url = self::absoluteUrl($location, $url);

                continue;
            }

            return array($code, $contentType, $body);
        }

        throw new \InvalidArgumentException('Too many redirections');
    }

    /**
     * Send the request.
     *
     * @param string $url    the URL, already checked
     * @param array  $curl   the cURL options
     * @param bool   $tooBig set to true when the download is stopped because of its size
     *
     * @return array{0: string, 1: string, 2: int, 3: array} the body, the content type, the HTTP code and the headers
     */
    protected function request($url, array $curl, &$tooBig)
    {
        return Proxy::getRemoteData($url, array(
            'method' => 'GET',
            'allow_redirects' => false,
            'curl' => $curl,
            // The size is checked while downloading, not after
            'progress' => static function ($downloadTotal, $downloaded) use (&$tooBig) {
                if ($downloaded > self::MAX_SIZE) {
                    $tooBig = true;

                    return true;
                }

                return false;
            },
        ));
    }

    /**
     * @var list<string> IP addresses checked for the URL being read
     */
    protected $checkedIps = array();

    /**
     * The CURLOPT_RESOLVE entry connecting to the first IP address checked.
     *
     * @param string $url the URL
     *
     * @return null|string the entry, null for an IP address in the URL
     */
    protected function pin($url)
    {
        $parts = parse_url($url);
        $host = trim($parts['host'] ?? '', '[]');
        if ($host === '' || filter_var($host, FILTER_VALIDATE_IP) !== false || !count($this->checkedIps)) {
            return null;
        }
        $port = $parts['port'] ?? (strtolower($parts['scheme']) === 'https' ? 443 : 80);
        $ip = $this->checkedIps[0];
        if (str_contains($ip, ':')) {
            $ip = '['.$ip.']';
        }

        return $host.':'.$port.':'.$ip;
    }

    /**
     * Value of a response header.
     *
     * @param array<string, array<string>|string> $headers the headers
     * @param string                              $name    the header name
     *
     * @return string the first value, empty if none
     */
    protected static function header(array $headers, $name)
    {
        foreach ($headers as $key => $value) {
            if (strcasecmp($key, $name) === 0) {
                return trim(is_array($value) ? (string) ($value[0] ?? '') : (string) $value);
            }
        }

        return '';
    }

    /**
     * Absolute URL of a redirection.
     *
     * @param string $location the Location header
     * @param string $base     the URL redirected
     *
     * @return string
     */
    public static function absoluteUrl($location, $base)
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $location)) {
            return $location;
        }
        $parts = parse_url($base);
        $origin = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
        if (str_starts_with($location, '//')) {
            return $parts['scheme'].':'.$location;
        }
        if (str_starts_with($location, '/')) {
            return $origin.$location;
        }
        $path = $parts['path'] ?? '/';

        return $origin.substr($path, 0, strrpos($path, '/') + 1).$location;
    }
}
