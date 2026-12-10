<?php

use Lizmap\Request\ExternalServiceProxy;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversNothing]
class ExternalServiceProxyTest extends TestCase
{
    public static function getUrls(): array
    {
        return array(
            array('https://cartografia.dgterritorio.gov.pt/wms/ortos2015?service=wms', true),
            array('http://127.0.0.1/x', false),
            array('http://[::1]/', false),
            array('http://localhost:8080/', false),
            array('http://intra.example/', false),
            array('http://mix.example/', false),
            array('file:///etc/passwd', false),
            array('http://user:pass@cartografia.dgterritorio.gov.pt/', false),
            array('http://map.example.org/qgis?SERVICE=WMS', false),
            array('http://169.254.169.254/latest', false),
            array('http://100.64.1.1/', false),
            array('http://[::ffff:10.0.0.1]/', false),
            array('http://unknown.example/', false),
            // IPv6 spellings of local IPv4 addresses
            array('http://[::ffff:7f00:1]:8080/', false),
            array('http://[0:0:0:0:0:ffff:7f00:1]/', false),
            array('http://[::ffff:a9fe:a9fe]/latest/meta-data/', false),
            array('http://[64:ff9b::a9fe:a9fe]/', false),
            array('http://[2002:7f00:1::]/', false),
            array('http://[::127.0.0.1]/', false),
            array('http://[fec0::1]/', false),
            array('http://198.18.0.1/', false),
            // Ports
            array('https://cartografia.dgterritorio.gov.pt:8443/wms', true),
            array('http://cartografia.dgterritorio.gov.pt:22/', false),
            array('http://cartografia.dgterritorio.gov.pt:25/', false),
        );
    }

    #[DataProvider('getUrls')]
    public function testRefusal($url, $allowed): void
    {
        $hosts = array(
            'cartografia.dgterritorio.gov.pt' => array('195.23.0.10'),
            'intra.example' => array('10.0.0.5'),
            'mix.example' => array('8.8.8.8', 'fd00::1'),
        );
        $proxy = new ExternalServiceProxy('http://map.example.org/qgis', static function ($host) use ($hosts) {
            return $hosts[$host] ?? array();
        });
        $this->assertSame($allowed, $proxy->refusal($url) === null, $url);
    }

    public static function getIps(): array
    {
        return array(
            array('8.8.8.8', true),
            array('2a00:1450:4003::1', true),
            array('::ffff:8.8.8.8', true),
            array('64:ff9b::808:808', true),
            array('2002:808:808::', true),
            array('127.0.0.1', false),
            array('::ffff:127.0.0.1', false),
            array('::ffff:7f00:1', false),
            array('::ffff:a9fe:a9fe', false),
            array('64:ff9b::7f00:1', false),
            array('2002:a00:1::', false),
            array('::1', false),
            array('::', false),
            array('fd12::1', false),
            array('fe80::1', false),
            array('192.0.0.170', false),
            array('224.0.0.1', false),
            array('not an ip', false),
        );
    }

    #[DataProvider('getIps')]
    public function testIsPublicIp($ip, $public): void
    {
        $this->assertSame($public, ExternalServiceProxy::isPublicIp($ip), $ip);
    }

    public function testAbsoluteUrl(): void
    {
        $this->assertSame('https://h.pt:8443/a/b', ExternalServiceProxy::absoluteUrl('/a/b', 'https://h.pt:8443/x/y?z'));
        $this->assertSame('https://h.pt/x/c', ExternalServiceProxy::absoluteUrl('c', 'https://h.pt/x/y'));
        $this->assertSame('https://o.pt/c', ExternalServiceProxy::absoluteUrl('//o.pt/c', 'https://h.pt/x/y'));
        $this->assertSame('http://o.pt/c', ExternalServiceProxy::absoluteUrl('http://o.pt/c', 'https://h.pt/x/y'));
    }
}
