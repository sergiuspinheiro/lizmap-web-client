<?php

use Lizmap\Request\ClientAddress;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 *
 * @coversNothing
 */
class ClientAddressTest extends TestCase
{
    public static function addresses(): array
    {
        return array(
            'direct' => array('203.0.113.5', null, '', '203.0.113.5'),
            'direct, header written by the visitor' => array('203.0.113.5', '1.1.1.1', '', '203.0.113.5'),
            'local proxy' => array('127.0.0.1', '203.0.113.5', '', '203.0.113.5'),
            'local proxy, header started by the visitor' => array('192.168.1.2', '1.1.1.1, 203.0.113.5', '', '203.0.113.5'),
            'local visitor who adds a public address' => array('127.0.0.1', '1.1.1.1, 192.168.1.20', '', '192.168.1.20'),
            'local proxy without the header' => array('10.0.0.1', null, '', '10.0.0.1'),
            'not an address' => array('10.0.0.1', '203.0.113.5, unknown', '', '10.0.0.1'),
            'no proxy' => array('10.0.0.1', '203.0.113.5', 'none', '10.0.0.1'),
            'two proxies' => array('10.0.0.1', '1.1.1.1, 203.0.113.5, 198.51.100.7', '10.0.0.1, 198.51.100.0/24', '203.0.113.5'),
            'other proxies than the ones set' => array('10.0.0.2', '203.0.113.5', '10.0.0.1', '10.0.0.2'),
            'network not on a byte' => array('172.31.255.1', '203.0.113.5', '', '203.0.113.5'),
            'outside of this network' => array('172.32.0.1', '203.0.113.5', '', '172.32.0.1'),
            'wrong network' => array('10.0.0.1', '203.0.113.5', '10.0.0.0/99', '10.0.0.1'),
            'port' => array('127.0.0.1', '203.0.113.5:4321', '', '203.0.113.5'),
            'IPv6 with a port' => array('::1', '[2001:db8:1:2:3:4:5:6]:4321', '', '2001:db8:1:2::/64'),
            'IPv6, another address of the same visitor' => array('2001:db8:1:2:ffff::1', null, '', '2001:db8:1:2::/64'),
            'IPv4 in IPv6' => array('::ffff:127.0.0.1', '::ffff:203.0.113.5', '', '203.0.113.5'),
            'no address' => array(null, '203.0.113.5', '', ''),
        );
    }

    /**
     * @dataProvider addresses
     *
     * @param mixed $remote
     * @param mixed $forwarded
     * @param mixed $proxies
     * @param mixed $expected
     */
    public function testFind($remote, $forwarded, $proxies, $expected): void
    {
        $server = array('REMOTE_ADDR' => $remote, 'HTTP_X_FORWARDED_FOR' => $forwarded, 'HTTP_CLIENT_IP' => '8.8.8.8');
        $this->assertSame($expected, ClientAddress::find($server, $proxies));
    }
}
