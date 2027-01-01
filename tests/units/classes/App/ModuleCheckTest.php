<?php

use Lizmap\App\ModuleCheck;
use Lizmap\App\ModulesConfig;
use Lizmap\App\ModuleSteps;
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

    public function testSummary(): void
    {
        $note = fn (string $status) => array('status' => $status, 'key' => $status, 'value' => '');
        $layer = fn (string $status) => array('title' => '', 'name' => '', 'status' => $status, 'reasons' => array());
        $this->assertSame(array('status' => ModuleCheck::OK, 'note' => null, 'ready' => 1, 'layers' => 2), ModuleCheck::summary(array(
            'notes' => array($note(ModuleCheck::OK)), 'layers' => array($layer(ModuleCheck::OK), $layer(ModuleCheck::IGNORED)),
        )));
        $this->assertSame(array('status' => ModuleCheck::ERROR, 'note' => $note(ModuleCheck::ERROR), 'ready' => 0, 'layers' => 0), ModuleCheck::summary(array(
            'notes' => array($note(ModuleCheck::ADVICE), $note(ModuleCheck::ERROR)), 'layers' => array(),
        )));
        $this->assertSame(ModuleCheck::ADVICE, ModuleCheck::summary(array('notes' => array(), 'layers' => array($layer(ModuleCheck::OK), $layer(ModuleCheck::ERROR))))['status']);
    }

    public function testStateOfSteps(): void
    {
        $this->assertSame(ModuleSteps::DONE, ModuleSteps::state('enabled', true, array(), array()));
        $this->assertSame(ModuleSteps::TODO, ModuleSteps::state('enabled', true, array('projects'), array()));
        $this->assertSame(ModuleSteps::TODO, ModuleSteps::state('enabled', false, array(), array()));
        $this->assertSame(ModuleSteps::CONFIRM, ModuleSteps::state(ModuleSteps::CONFIRM, true, array(), array()));
        $this->assertSame(ModuleSteps::TODO, ModuleSteps::state('missing:sheets', true, array('sheets'), array()));
        $this->assertSame(ModuleSteps::DONE, ModuleSteps::state('missing:sheets', true, array(), array()));
        // Not checked while the module is disabled
        $this->assertSame(ModuleSteps::CONFIRM, ModuleSteps::state('missing:sheets', false, array(), array()));
        $this->assertSame(ModuleSteps::OPTIONAL, ModuleSteps::state('optional:parcels', true, array(), array('parcels')));
        $this->assertSame(ModuleSteps::DONE, ModuleSteps::state('optional:parcels', true, array(), array()));
    }

    public function testEveryModuleHasItsGuide(): void
    {
        $grouped = array_merge(...array_values(ModuleSteps::GROUPS));
        $this->assertEqualsCanonicalizing(ModulesConfig::MODULES, $grouped);
        $guides = array();
        foreach (array('modules/admin/locales/en_US', 'app/locales/pt_PT/admin/locales') as $folder) {
            $content = file_get_contents(__DIR__.'/../../../../lizmap/'.$folder.'/modules_guide.UTF-8.properties');
            preg_match_all('/^([\w.]+)=.+$/m', $content, $matches);
            foreach (ModulesConfig::MODULES as $module) {
                foreach (array('result', 'where', 'steps', 'tips') as $part) {
                    $this->assertContains($module.'.'.$part, $matches[1], $folder);
                }
                // A text by step, but the one to enable the module
                preg_match('/^'.$module.'\.steps=(.+)$/m', $content, $steps);
                $this->assertCount(count(array_filter(ModuleSteps::STEPS[$module], fn ($step) => $step !== ModuleSteps::ENABLE)), explode('\n', $steps[1]), $module);
            }
            $guides[] = $matches[1];
        }
        $this->assertSame($guides[0], $guides[1]);
    }
}
