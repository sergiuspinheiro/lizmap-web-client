<?php

use Lizmap\App\HttpStatus;
use Lizmap\App\SameOrigin;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversNothing]
class SameOriginTest extends TestCase
{
    public static function getRequests(): array
    {
        return array(
            // origin, sec-fetch-site, host, cross site
            array(null, 'same-origin', 'geo.cm.pt', false),
            array(null, 'none', 'geo.cm.pt', false),
            array('https://evil.example', 'cross-site', 'geo.cm.pt', true),
            array('https://other.cm.pt', 'same-site', 'geo.cm.pt', true),
            // Browsers without Sec-Fetch-Site: the Origin header
            array('https://geo.cm.pt', null, 'geo.cm.pt', false),
            array('https://geo.cm.pt', null, 'geo.cm.pt:443', false),
            array('http://localhost:8130', null, 'localhost:8130', false),
            array('https://evil.example', null, 'geo.cm.pt', true),
            array('null', null, 'geo.cm.pt', true),
            // Not a browser
            array(null, null, 'geo.cm.pt', false),
        );
    }

    #[DataProvider('getRequests')]
    public function testIsCrossSite($origin, $fetchSite, $host, $crossSite): void
    {
        $this->assertSame($crossSite, SameOrigin::isCrossSite($origin, $fetchSite, $host));
    }

    public function testHttpStatusPhrases(): void
    {
        $this->assertEquals('Too Many Requests', HttpStatus::phrase(429));
        $this->assertEquals('Server Error', HttpStatus::phrase(599));
    }
}
