<?php

use Lizmap\Routing\IsochroneException;
use Lizmap\Routing\IsochroneService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Service whose HTTP answer is given by the test.
 */
class IsochroneServiceForTests extends IsochroneService
{
    public $answer = array(200, '');

    protected function post($url, array $headers, array $body)
    {
        return $this->answer;
    }
}

/**
 * @internal
 */
#[CoversNothing]
class IsochroneServiceTest extends TestCase
{
    protected const SQUARE = array(array(array(0, 0), array(1, 0), array(1, 1), array(0, 0)));

    protected static function feature(array $properties, array $coordinates = self::SQUARE, string $type = 'Polygon'): array
    {
        return array('type' => 'Feature', 'properties' => $properties, 'geometry' => array('type' => $type, 'coordinates' => $coordinates));
    }

    public function testIsConfigured(): void
    {
        $this->assertFalse((new IsochroneService(array()))->isConfigured());
        $this->assertTrue((new IsochroneService(array('url' => 'http://localhost:8002')))->isConfigured());
        $this->assertFalse((new IsochroneService(array('provider' => 'openrouteservice')))->isConfigured());
        $this->assertTrue((new IsochroneService(array('provider' => 'openrouteservice', 'apiKey' => 'k')))->isConfigured());
        // Installed on another server
        $this->assertTrue((new IsochroneService(array('provider' => 'openrouteservice', 'url' => 'http://ors:8080/ors')))->isConfigured());
        $this->assertSame('valhalla', IsochroneService::providerOf(array('provider' => 'evil')));
    }

    public function testParseMinutes(): void
    {
        $this->assertSame(array(5, 10, 15), IsochroneService::parseMinutes('10, 5,15,5'));
        foreach (array('', '0', '61', '5,', '-5', '5.5', '1,2,3,4,5', 'a', '1e1', null) as $value) {
            $this->assertNull(IsochroneService::parseMinutes($value), var_export($value, true));
        }
    }

    public function testValhallaRequest(): void
    {
        $request = (new IsochroneService(array('url' => 'http://localhost:8002/')))->request(-9.1234567, 39.1, 'walk', array(5, 10));
        $this->assertSame('http://localhost:8002/isochrone', $request['url']);
        $this->assertSame(array(), $request['headers']);
        $this->assertSame('pedestrian', $request['body']['costing']);
        $this->assertSame(array(array('lon' => -9.12346, 'lat' => 39.1)), $request['body']['locations']);
        $this->assertSame(array(array('time' => 5), array('time' => 10)), $request['body']['contours']);
    }

    public function testOpenrouteserviceRequest(): void
    {
        $request = (new IsochroneService(array('provider' => 'openrouteservice', 'apiKey' => 'secret')))->request(-9.1, 39.1, 'car', array(5, 10));
        $this->assertSame('https://api.openrouteservice.org/v2/isochrones/driving-car/geojson', $request['url']);
        $this->assertSame(array('Authorization' => 'secret'), $request['headers']);
        $this->assertSame(array(300, 600), $request['body']['range']);
        $this->assertSame(array(array(-9.1, 39.1)), $request['body']['locations']);
    }

    public function testAreas(): void
    {
        $service = new IsochroneServiceForTests(array('url' => 'http://localhost:8002'));
        // The largest first, with the place found on the roads
        $service->answer = array(200, json_encode(array('features' => array(
            self::feature(array('contour' => 10.0, 'fill' => 'red')),
            self::feature(array('contour' => 5.0)),
            self::feature(array('contour' => 99)),
            self::feature(array('type' => 'snapped'), array(array(0, 0)), 'MultiPoint'),
        ))));
        $areas = $service->areas(0, 0, 'walk', array(5, 10));
        $this->assertSame(array(5, 10), array_column($areas, 'minutes'));
        $this->assertSame(array('type' => 'Polygon', 'coordinates' => self::SQUARE), $areas[0]['geometry']);

        $service = new IsochroneServiceForTests(array('provider' => 'openrouteservice', 'apiKey' => 'k'));
        $service->answer = array(200, json_encode(array('features' => array(self::feature(array('value' => 300.0)), self::feature(array('value' => 600.0))))));
        $this->assertSame(array(5, 10), array_column($service->areas(0, 0, 'walk', array(5, 10)), 'minutes'));
    }

    public static function errors(): array
    {
        return array(
            'no road' => array(200, array('features' => array(self::feature(array('contour' => 5)), self::feature(array('type' => 'snapped'), array(), 'MultiPoint'))), 'noroad'),
            'nothing' => array(200, array(), 'error'),
            'not a list' => array(200, array('features' => 'x'), 'error'),
            'limit of Valhalla' => array(400, array('error' => 'Exceeded max time: 120'), 'limit'),
            'limit of openrouteservice' => array(400, array('error' => array('code' => 3004, 'message' => 'Parameter \'range\' exceeds the maximum')), 'limit'),
            'far from the roads' => array(400, array('error' => 'No suitable edges near location'), 'noroad'),
            'key' => array(403, array('error' => 'Access to this API has been disallowed'), 'key'),
            'quota' => array(429, array('error' => 'Rate limit exceeded'), 'busy'),
            'redirection' => array(302, array(), 'error'),
        );
    }

    #[DataProvider('errors')]
    public function testErrors(int $status, array $answer, string $reason): void
    {
        $service = new IsochroneServiceForTests(array('url' => 'http://localhost:8002'));
        $service->answer = array($status, json_encode($answer));

        try {
            $service->areas(0, 0, 'car', array(5));
            $this->fail('No exception');
        } catch (IsochroneException $e) {
            $this->assertSame($reason, $e->getReason());
        }
    }
}
