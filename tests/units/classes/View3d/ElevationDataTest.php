<?php

use Lizmap\App\ModulesConfig;
use Lizmap\View3d\ElevationData;
use Lizmap\View3d\MapArea;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversNothing]
class ElevationDataTest extends TestCase
{
    protected const INFO = array(
        'crs' => 'EPSG:3763',
        'proj4' => '+proj=tmerc +lat_0=39.66825833333333 +lon_0=-8.133108333333334 +ellps=GRS80 +units=m +no_defs',
        'extent' => array(-91000, -37000, -85000, -31000),
        'resolution' => 0.5,
        'source' => 'DGT',
        'private' => '/a/path',
    );

    /** @var string */
    protected $folder;

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir().'/'.uniqid('view3d_');
        mkdir($this->folder);
        $this->writeInfo(self::INFO);
        touch($this->folder.'/terrain.tif');
    }

    protected function tearDown(): void
    {
        jFile::removeDir($this->folder);
    }

    protected function writeInfo(array $info): void
    {
        file_put_contents($this->folder.'/info.json', json_encode($info));
    }

    public function testInfoTellsWhichFilesExist(): void
    {
        $info = (new ElevationData($this->folder.'/'))->info();
        $this->assertSame(array(false, false, false), array($info['surface'], $info['points'], $info['buildings']));
        $this->assertSame(self::INFO['extent'], $info['extent']);
        $this->assertArrayNotHasKey('private', $info);

        touch($this->folder.'/surface.tif');
        touch($this->folder.'/points.copc.laz');
        mkdir($this->folder.'/buildings');
        $info = (new ElevationData($this->folder))->info();
        $this->assertSame(array(true, true, true), array($info['surface'], $info['points'], $info['buildings']));
    }

    public function testProblem(): void
    {
        $problem = fn ($folder) => (new ElevationData($folder))->problem();
        $this->assertSame('', $problem($this->folder));
        $this->assertSame('folder', $problem($this->folder.'/none'));
        $this->writeInfo(array('crs' => 'x') + self::INFO);
        $this->assertSame('invalid', $problem($this->folder));
        unlink($this->folder.'/terrain.tif');
        $this->assertSame('terrain', $problem($this->folder));
        unlink($this->folder.'/info.json');
        $this->assertSame('info', $problem($this->folder));
    }

    public function testDiagnosis(): void
    {
        $this->writeInfo(self::INFO + array('buildings' => 120));
        mkdir($this->folder.'/buildings');
        $diagnosis = (new ElevationData($this->folder))->diagnosis();
        $this->assertSame(array('', 120, 36.0, false), array($diagnosis['problem'], $diagnosis['buildings'], $diagnosis['area'], $diagnosis['surface']));
        $this->assertSame('folder', (new ElevationData('/none'))->diagnosis()['problem']);
    }

    public function testShareOfTheMap(): void
    {
        $info = (new ElevationData($this->folder))->info();
        $options = fn (array $bbox, $ref = 'EPSG:3763', $proj4 = self::INFO['proj4']) => (object) array('bbox' => $bbox, 'projection' => (object) array('ref' => $ref, 'proj4' => $proj4));
        // Half of the map is covered
        $this->assertEqualsWithDelta(0.5, MapArea::share($info, $options(array('-97000', '-37000', '-85000', '-31000'))), 0.001);
        $this->assertSame(0.0, MapArea::share($info, $options(array(0, 0, 1000, 1000))));
        // Another coordinate system: around Óbidos, then Lisbon
        $wgs84 = '+proj=longlat +datum=WGS84 +no_defs';
        $this->assertGreaterThan(0.9, MapArea::share($info, $options(array(-9.17, 39.36, -9.15, 39.37), 'EPSG:4326', $wgs84)));
        $this->assertSame(0.0, MapArea::share($info, $options(array(-9.2, 38.7, -9.1, 38.8), 'EPSG:4326', $wgs84)));
        // Unknown: the 3D view stays
        $this->assertGreaterThan(0, MapArea::share($info, $options(array())));
        $this->assertGreaterThan(0, MapArea::share($info, $options(array(0, 0, 1, 1), 'EPSG:9999', '')));
    }

    public function testInfoNeedsValidData(): void
    {
        $this->assertNull((new ElevationData(''))->info());
        $this->assertNull((new ElevationData($this->folder.'/none'))->info());
        foreach (array(array('crs' => 'x'), array('extent' => array(1, 2, 3)), array('extent' => 'a'), array('proj4' => null)) as $wrong) {
            $this->writeInfo($wrong + self::INFO);
            $this->assertNull((new ElevationData($this->folder))->info());
        }
        $this->writeInfo(self::INFO);
        unlink($this->folder.'/terrain.tif');
        $this->assertNull((new ElevationData($this->folder))->info());
    }

    public function testOnlyTheKnownFilesAreGiven(): void
    {
        $data = new ElevationData($this->folder);
        $this->assertSame($this->folder.'/terrain.tif', $data->path('terrain'));
        foreach (array('', 'surface', 'info.json', 'terrain.tif', '../terrain') as $name) {
            $this->assertNull($data->path($name));
        }
    }

    public function testBuildingsOfASquare(): void
    {
        mkdir($this->folder.'/buildings');
        touch($this->folder.'/buildings/-88_34.json');
        $data = new ElevationData($this->folder);
        $this->assertSame($this->folder.'/buildings/-88_34.json', $data->buildingsPath('-88', '34'));
        $this->assertNull($data->buildingsPath('-88', '35'));
        $this->assertNull($data->buildingsPath("-88\n", '34'));
        $this->assertNull($data->buildingsPath('../buildings/-88', '34'));
        $this->assertNull($data->buildingsPath(null, null));
    }

    #[DataProvider('ranges')]
    public function testRange(string $header, ?array $expected): void
    {
        $this->assertSame($expected, ElevationData::range($header, 100));
    }

    public static function ranges(): array
    {
        return array(
            array('bytes=0-9', array(0, 9)),
            array('bytes=90-', array(90, 99)),
            array('bytes=90-500', array(90, 99)),
            array('bytes=-10', array(90, 99)),
            array('bytes=-500', array(0, 99)),
            array('bytes=100-', null),
            array('bytes=9-5', null),
            array('bytes=-0', null),
            array('bytes=-', null),
            array('bytes=0-1,5-6', null),
            array('', null),
        );
    }

    public function testTheFolderIsSavedWhenItHasData(): void
    {
        $file = $this->folder.'/modules.ini.php';
        $config = new ModulesConfig($file);
        $this->assertSame(array('view3dFolder'), $config->save(array('provider' => 'ollama', 'view3dFolder' => $this->folder.'/none')));
        $this->assertSame(array(), $config->save(array('provider' => 'ollama', 'view3dFolder' => $this->folder)));
        $this->assertSame($this->folder, (new ModulesConfig($file))->view3dFolder());
        $this->assertSame(array(), $config->save(array('provider' => 'ollama', 'view3dFolder' => '')));
        $this->assertSame('', (new ModulesConfig($file))->view3dFolder());
    }
}
