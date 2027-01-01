<?php

use Lizmap\App\ModuleCheck;
use Lizmap\App\ModulesConfig;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversNothing]
class ModuleCheckTest extends TestCase
{
    /** A layer with everything */
    protected const READY = array(
        'popup' => true, 'wfs' => true, 'postgres' => true, 'table' => true, 'key' => true, 'fields' => true, 'abstract' => true,
    );

    public static function layers(): array
    {
        return array(
            'ready' => array('siteInfo', array(), array(), ModuleCheck::OK),
            // The other reasons do not matter: the layer is left out on purpose
            'no popup' => array('siteInfo', array('popup' => false, 'wfs' => false), array('popup'), ModuleCheck::IGNORED),
            'a file' => array('siteInfo', array('postgres' => false, 'table' => false, 'key' => false), array('postgres'), ModuleCheck::ERROR),
            'a file not published' => array('locationPlan', array('postgres' => false, 'table' => false, 'wfs' => false), array('postgres', 'wfs'), ModuleCheck::ERROR),
            'a query' => array('siteInfo', array('table' => false), array('table'), ModuleCheck::ERROR),
            'not published' => array('siteInfo', array('wfs' => false, 'fields' => false, 'abstract' => false), array('wfs'), ModuleCheck::ERROR),
            'no explanation' => array('siteInfo', array('fields' => false, 'abstract' => false), array('fields', 'abstract'), ModuleCheck::ADVICE),
            'overlay without popup nor abstract' => array('overlay', array('popup' => false, 'abstract' => false), array(), ModuleCheck::OK),
            'overlay without key' => array('overlay', array('key' => false), array(), ModuleCheck::OK),
            'alerts without key' => array('alerts', array('key' => false), array('key'), ModuleCheck::ERROR),
        );
    }

    #[DataProvider('layers')]
    public function testLayer($module, array $facts, array $reasons, $status): void
    {
        $this->assertSame($reasons, ModuleCheck::reasons($module, $facts + self::READY));
        $this->assertSame($status, ModuleCheck::status($reasons));
    }

    public function testOtherGeocoder(): void
    {
        $search = (object) array('type' => 'PlaceSearch', 'service' => 'lizmapPlaceSearch');
        $this->assertSame('', ModuleCheck::otherGeocoder(array()));
        $this->assertSame('', ModuleCheck::otherGeocoder(array($search, (object) array('type' => 'externalSearch', 'service' => 'nominatim'))));
        $this->assertSame('google', ModuleCheck::otherGeocoder(array((object) array('type' => 'externalSearch', 'service' => 'google'), $search)));
    }

    public function testEveryModuleHasItsGuide(): void
    {
        $guides = array();
        foreach (array('modules/admin/locales/en_US', 'app/locales/pt_PT/admin/locales') as $folder) {
            $content = file_get_contents(__DIR__.'/../../../../lizmap/'.$folder.'/modules_guide.UTF-8.properties');
            preg_match_all('/^([\w.]+)=.+$/m', $content, $matches);
            foreach (ModulesConfig::MODULES as $module) {
                foreach (array('result', 'where', 'steps', 'tips') as $part) {
                    $this->assertContains($module.'.'.$part, $matches[1], $folder);
                }
            }
            $guides[] = $matches[1];
        }
        $this->assertSame($guides[0], $guides[1]);
    }
}
