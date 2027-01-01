<?php

/**
 * The address of the visitor, to limit the number of requests.
 *
 * jRequest::getIP() believes the X-Forwarded-For and Client-IP headers, which
 * anybody can write: a new address at each request would avoid every limit.
 * Here X-Forwarded-For is only read when the request comes from a proxy, and
 * only the addresses added by the proxies are believed, from the last one.
 *
 * @author    3liz
 * @copyright 2027 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\Request;

class ClientAddress
{
    /** The proxies when none are set: on the same server or in the local network */
    public const LOCAL_NETWORKS = array(
        '127.0.0.0/8', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '::1/128', 'fc00::/7',
    );

    /**
     * The address of the current visitor, with the proxies of the configuration:
     * trustedProxies in the section [requestLimits].
     */
    public static function current(): string
    {
        $config = \jApp::config();
        $settings = isset($config->requestLimits) ? (array) $config->requestLimits : array();

        return self::find($_SERVER, (string) ($settings['trustedProxies'] ?? ''));
    }

    /**
     * @param array  $server  the variables of the server, as $_SERVER
     * @param string $proxies addresses or networks of the proxies, separated by commas. Empty:
     *                        one proxy at most, in LOCAL_NETWORKS. "none": there is no proxy
     *
     * @return string the address. An IPv6 address is the one of its network (/64), because
     *                a visitor has all of them
     */
    public static function find(array $server, $proxies = ''): string
    {
        $address = self::clean($server['REMOTE_ADDR'] ?? '');
        $trusted = preg_split('/[\s,;]+/', (string) $proxies, -1, PREG_SPLIT_NO_EMPTY) ?: array();
        $isDefault = $trusted === array();
        if ($isDefault) {
            $trusted = self::LOCAL_NETWORKS;
        }
        $forwarded = preg_split('/[\s,]+/', (string) ($server['HTTP_X_FORWARDED_FOR'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: array();
        while ($forwarded && self::isIn($address, $trusted)) {
            $previous = self::clean(array_pop($forwarded));
            if ($previous === '') {
                break;
            }
            $address = $previous;
            if ($isDefault) {
                // The other addresses may have been written by the visitor
                break;
            }
        }

        return self::network($address);
    }

    /**
     * @param string   $address  an address
     * @param string[] $networks addresses or networks, e.g. 10.0.0.0/8
     */
    protected static function isIn($address, array $networks): bool
    {
        $binary = @inet_pton($address);
        if ($binary === false) {
            return false;
        }
        foreach ($networks as $network) {
            list($base, $bits) = explode('/', $network, 2) + array(1 => null);
            $base = @inet_pton($base);
            if ($base === false || strlen($base) !== strlen($binary)) {
                continue;
            }
            $size = strlen($base) * 8;
            if ($bits !== null && (!ctype_digit($bits) || (int) $bits > $size)) {
                continue;
            }
            $mask = self::mask($bits === null ? $size : (int) $bits, strlen($base));
            if (($binary & $mask) === ($base & $mask)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param int $bits   number of bits of the network
     * @param int $length length of the address, in bytes
     */
    protected static function mask($bits, $length): string
    {
        $mask = str_repeat("\xff", intdiv($bits, 8));
        if ($bits % 8) {
            $mask .= chr(0xFF << (8 - $bits % 8) & 0xFF);
        }

        return str_pad($mask, $length, "\0");
    }

    /**
     * @param string $address an address, as written by a proxy: it can have a port
     *
     * @return string the address, empty when it is not valid
     */
    protected static function clean($address): string
    {
        $address = trim((string) $address);
        if (preg_match('/^\[([^\]]+)\](?::\d+)?$/', $address, $match) || preg_match('/^(\d+(?:\.\d+){3}):\d+$/', $address, $match)) {
            $address = $match[1];
        }
        // An IPv4 address written in IPv6
        $address = (string) preg_replace('/^::ffff:(?=\d+\.)/i', '', $address);

        return filter_var($address, FILTER_VALIDATE_IP) === false ? '' : $address;
    }

    /**
     * @param string $address an address
     */
    protected static function network($address): string
    {
        $binary = @inet_pton($address);
        if ($binary === false || strlen($binary) === 4) {
            return $address;
        }

        return inet_ntop($binary & self::mask(64, 16)).'/64';
    }
}
