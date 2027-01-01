<?php

use Lizmap\App\ModulesConfig;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Configuration read by a user chosen by the test.
 */
class ModulesConfigForTests extends ModulesConfig
{
    public $user;

    public $rights = array();

    protected function importRights(): array
    {
        return $this->rights;
    }

    protected function hasImportRight($repository): bool
    {
        return in_array('gis', $this->rights[$repository]['groups'] ?? array(), true);
    }

    protected function currentUser(): ?array
    {
        return $this->user;
    }
}

/**
 * @internal
 */
#[CoversNothing]
class ModulesConfigTest extends TestCase
{
    protected $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir().'/'.uniqid('modules_').'.ini.php';
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    protected function config()
    {
        return new ModulesConfigForTests($this->file, (object) array(
            'lizmapAi' => array('enabled' => 'on', 'provider' => 'ollama', 'model' => 'gemma3:4b'),
            'catalogImport' => array('quotaSize' => '30'),
        ));
    }

    public function testDefaults(): void
    {
        $config = $this->config();
        $this->assertTrue($config->isEnabled('catalog'));
        $this->assertTrue($config->isEnabled('layerCompare'));
        // Disabled until the administrator enables it
        $this->assertFalse($config->isEnabled('neighbours'));
        $this->assertTrue($config->isConnectedOnly('neighbours'));
        $this->assertFalse($config->isConnectedOnly('overlay'));
        $this->assertFalse($config->isEnabled('isochrones'));
        $this->assertFalse($config->isEnabled('siteInfo'));
        $this->assertFalse($config->isEnabled('alerts'));
        $this->assertFalse($config->isEnabled('participation'));
        $this->assertFalse($config->isEnabled('stories'));
        $this->assertFalse($config->isEnabled('chartFilter'));
        $this->assertFalse($config->isEnabled('view3d'));
        $this->assertSame('', $config->view3dFolder());
        $this->assertFalse($config->isEnabled('viewSharing'));
        $this->assertFalse($config->isEnabled('guidedTour'));
        // From [lizmapAi] enabled
        $this->assertTrue($config->isEnabled('aiAssistant'));
        $this->assertEquals('30', $config->formValues()['quotaSize']);
        $this->assertEquals(ModulesConfig::DEFAULT_REQUESTS_PER_HOUR, $config->requestsPerHour());
        $this->assertEquals(ModulesConfig::DEFAULT_SIMULTANEOUS_REQUESTS, $config->simultaneousRequests());
        $this->assertFalse($config->hasApiKey());
    }

    public function testFormValuesOfEveryModule(): void
    {
        $config = $this->config();
        $this->assertEquals(array(), $config->save(array(
            'provider' => 'ollama',
            'modules' => array_fill_keys(ModulesConfig::MODULES, true),
            'connectedOnly' => array_fill_keys(ModulesConfig::MODULES, true),
            'projects' => array_fill_keys(ModulesConfig::MODULES, 'repo/map'),
            'groups' => array_fill_keys(ModulesConfig::MODULES, array('gis')),
            'users' => array_fill_keys(ModulesConfig::MODULES, 'ana'),
        )));
        // Without its values, the form would disable the module when it is saved
        $values = $this->config()->formValues();
        foreach (ModulesConfig::MODULES as $module) {
            $this->assertEquals('on', $values[$module] ?? null, $module);
            $this->assertEquals('repo/map', $values[$module.'Projects'] ?? null, $module);
            $this->assertEquals(array('gis'), $values[$module.'Groups'] ?? null, $module);
            $this->assertEquals('ana', $values[$module.'Users'] ?? null, $module);
            $this->assertEquals(in_array($module, ModulesConfig::ALWAYS_CONNECTED_MODULES, true) ? null : 'on', $values[$module.'Connected'] ?? null, $module);
        }
    }

    public function testIsochrones(): void
    {
        $save = function (array $isochrones) {
            return $this->config()->save(array('provider' => 'ollama', 'isochrones' => $isochrones));
        };
        $this->assertEquals(array('provider' => 'valhalla', 'url' => '', 'apiKey' => ''), $this->config()->isochronesConfig());
        $this->assertEquals(array(), $save(array('provider' => 'openrouteservice', 'url' => '', 'apiKey' => 'secret')));
        $this->assertEquals(array('provider' => 'openrouteservice', 'url' => '', 'apiKey' => 'secret'), $this->config()->isochronesConfig());
        $this->assertNotContains('secret', $this->config()->formValues());

        // An empty key keeps the saved one, for the same service only
        $save(array('provider' => 'openrouteservice', 'url' => 'https://api.openrouteservice.org/', 'apiKey' => ''));
        $this->assertEquals('secret', $this->config()->isochronesConfig()['apiKey']);
        $save(array('provider' => 'openrouteservice', 'url' => 'https://evil.example', 'apiKey' => ''));
        $this->assertEquals('', $this->config()->isochronesConfig()['apiKey']);

        $save(array('provider' => 'valhalla', 'url' => 'http://localhost:8002', 'apiKey' => 'k'));
        $save(array('provider' => 'valhalla', 'url' => 'http://localhost:8002', 'apiKey' => '', 'removeApiKey' => true));
        $this->assertEquals('', $this->config()->isochronesConfig()['apiKey']);

        $this->assertEquals(
            array('isochronesProvider', 'isochronesUrl', 'isochronesApiKey'),
            $save(array('provider' => 'evil', 'url' => 'file:///etc/passwd', 'apiKey' => 'a b')),
        );
    }

    public function testInvalidValues(): void
    {
        $errors = $this->config()->save(array(
            'provider' => 'evil',
            'url' => 'file:///etc/passwd',
            'apiKey' => "key\nother=1",
            'maxFeatures' => 'abc',
            'simultaneousRequests' => '0',
        ));
        $this->assertEquals(array('provider', 'url', 'apiKey', 'maxFeatures', 'simultaneousRequests'), $errors);
        $this->assertFileDoesNotExist($this->file);
    }

    public function testSave(): void
    {
        $data = array(
            'modules' => array('catalog' => true, 'layerCompare' => false, 'aiAssistant' => true),
            'provider' => 'claude',
            'model' => '',
            'searchModel' => 'claude-haiku-5-5',
            'url' => '',
            'apiKey' => 'sk-test-123',
            'requestsPerHour' => '30',
            'simultaneousRequests' => '1',
            'quotaSize' => '50',
        );
        $this->assertEquals(array(), $this->config()->save($data));
        $config = $this->config();
        $this->assertFalse($config->isEnabled('layerCompare'));
        $this->assertTrue($config->hasApiKey());
        $this->assertEquals(30, $config->requestsPerHour());
        $this->assertEquals(1, $config->simultaneousRequests());
        $this->assertEquals('claude', $config->aiConfig()['provider']);
        $this->assertEquals('claude-haiku-5-5', $config->formValues()['searchModel']);
        $this->assertEquals('sk-test-123', $config->aiConfig()['apiKey']);
        $this->assertEquals('50', $config->importConfig()['quotaSize']);
        $this->assertArrayNotHasKey('apiKey', $config->formValues());

        // An empty key keeps the saved one
        $data['apiKey'] = '';
        $this->config()->save($data);
        $this->assertTrue($this->config()->hasApiKey());
        $data['removeApiKey'] = true;
        $this->config()->save($data);
        $this->assertFalse($this->config()->hasApiKey());
    }

    public function testByProjectAndUser(): void
    {
        $config = $this->config();
        // By default, a module enabled is shown in every map, to every user
        $this->assertTrue($config->isEnabledFor('overlay', 'pdm', 'obidos', false));

        $this->assertEquals(array('pdm/obidos', 'publico/turismo'), ModulesConfig::parseProjectList("pdm/obidos, publico/turismo\npdm/obidos"));
        $this->assertNull(ModulesConfig::parseProjectList('pdm/../etc'));
        $this->assertNull(ModulesConfig::parseProjectList('obidos'));

        $errors = $config->save(array(
            'modules' => array('catalog' => true, 'layerCompare' => true, 'overlay' => true, 'aiAssistant' => true),
            'provider' => 'ollama',
            'projects' => array('catalog' => 'obidos'),
        ));
        $this->assertEquals(array('catalogProjects'), $errors);

        $errors = $config->save(array(
            'modules' => array('catalog' => true, 'layerCompare' => true, 'overlay' => true, 'aiAssistant' => true),
            'provider' => 'ollama',
            'connectedOnly' => array('overlay' => true, 'aiAssistant' => true),
            'projects' => array('overlay' => 'pdm/obidos', 'layerCompare' => 'pdm/obidos', 'aiAssistant' => 'publico/turismo, publico/Praias de Óbidos (2026)'),
        ));
        $this->assertEquals(array(), $errors);
        $config = $this->config();

        // Kept for the connected users
        $this->assertFalse($config->isEnabledFor('overlay', 'pdm', 'obidos', false));
        $this->assertTrue($config->isEnabledFor('overlay', 'pdm', 'obidos', true));
        $this->assertEquals('on', $config->formValues()['overlayConnected']);
        // The AI assistant keeps its own setting for the anonymous users
        $this->assertTrue($config->isConnectedOnly('aiAssistant'));
        $this->assertEquals('off', $config->aiConfig()['allowAnonymous']);

        // Only in the projects chosen: not in a new one, nor anywhere without a choice
        $this->assertFalse($config->isEnabledFor('catalog', 'pdm', 'obidos', true));
        $this->assertSame(array(), $config->projects('catalog'));
        $this->assertFalse($config->isEnabledFor('layerCompare', 'publico', 'turismo', true));
        $this->assertTrue($config->isEnabledFor('layerCompare', 'pdm', 'obidos', true));
        // Without a project, only the user is checked
        $this->assertTrue($config->isEnabledFor('layerCompare', null, null, false));
        $this->assertEquals('publico/turismo, publico/Praias de Óbidos (2026)', $config->formValues()['aiAssistantProjects']);
        $this->assertTrue($config->isEnabledFor('aiAssistant', 'publico', 'Praias de Óbidos (2026)', true));
        $this->assertFalse($config->isEnabledFor('aiAssistant', 'publico', 'turismo', false));
    }

    public function testAnonymousUsersOfTheAssistant(): void
    {
        // The setting of the previous versions is the value of the new column
        file_put_contents($this->file, "[lizmapAi]\nallowAnonymous=on\n");
        $config = $this->config();
        $this->assertFalse($config->isConnectedOnly('aiAssistant'));
        $this->assertEquals('off', $config->formValues()['aiAssistantConnected']);
        $this->assertTrue($config->isEnabledFor('aiAssistant', 'pdm', 'obidos', false));
        // The saved views and files belong to a user
        foreach (ModulesConfig::ALWAYS_CONNECTED_MODULES as $module) {
            $this->assertTrue($config->isConnectedOnly($module), $module);
        }
    }

    public function testUpdateKeepsTheProjects(): void
    {
        // A file of the previous versions
        file_put_contents($this->file, "[modules]\ncatalog=on\nlayerCompare=on\noverlay=off\nstories=off\n[modulesHiddenIn]\nlayerCompare=\"pdm/b\"\n");
        $all = array('pdm/a', 'pdm/b', 'publico/c');
        $config = $this->config();
        $this->assertNull($config->projects('layerCompare'));
        $this->assertFalse($config->isEnabledIn('layerCompare', 'pdm', 'b'));
        $this->assertTrue($config->isEnabledIn('layerCompare', 'pdm', 'new'));

        // The form has the same projects, and saving it stops the new ones
        $values = $config->formValues($all);
        $this->assertEquals('pdm/a, pdm/b, publico/c', $values['catalogProjects']);
        $this->assertEquals('pdm/a, publico/c', $values['layerCompareProjects']);
        $this->assertEquals('', $values['storiesProjects']);
        $this->assertEquals('pdm/a, pdm/b, publico/c', $values['documentsProjects']);
        $data = array('provider' => 'ollama');
        foreach (ModulesConfig::MODULES as $module) {
            $data['modules'][$module] = $values[$module] === 'on';
            $data['projects'][$module] = $values[$module.'Projects'];
        }
        $this->assertEquals(array(), $config->save($data));
        $config = $this->config();
        $this->assertTrue($config->isEnabledIn('layerCompare', 'pdm', 'a'));
        $this->assertFalse($config->isEnabledIn('layerCompare', 'pdm', 'b'));
        $this->assertFalse($config->isEnabledIn('layerCompare', 'pdm', 'new'));
        $this->assertFalse($config->isEnabledIn('catalog', 'pdm', 'new'));
    }

    public function testUserFilesKeepTheRightsOfTheRepositories(): void
    {
        $config = $this->config();
        $this->assertFalse($config->isEnabled('userFiles'));

        $config = $this->config();
        $config->rights = array(
            'pdm' => array('groups' => array('gis'), 'users' => array()),
            'publico' => array('groups' => array('others'), 'users' => array('ana')),
        );
        // Until the module is saved, the right of each repository
        $this->assertTrue($config->isEnabledFor('userFiles', 'pdm', 'a', true));
        $this->assertFalse($config->isEnabledFor('userFiles', 'pdm', 'a', false));
        $this->assertFalse($config->isEnabledFor('userFiles', 'publico', 'c', true));
        $this->assertTrue($config->importRightsDiffer());

        $values = $config->formValues(array('pdm/a', 'publico/c', 'other/d'));
        $this->assertEquals('on', $values['userFiles']);
        $this->assertEquals('pdm/a, publico/c', $values['userFilesProjects']);
        $this->assertEquals(array('gis', 'others'), $values['userFilesGroups']);
        $this->assertEquals('ana', $values['userFilesUsers']);

        // Once saved, the setting of the module
        $this->assertEquals(array(), $config->save(array(
            'provider' => 'ollama', 'modules' => array('userFiles' => true),
            'projects' => array('userFiles' => 'publico/c'), 'groups' => array('userFiles' => array('gis')),
        )));
        $config->user = array('login' => 'rui', 'groups' => array('gis'));
        $this->assertFalse($config->importRightsDiffer());
        $this->assertTrue($config->isEnabledFor('userFiles', 'publico', 'c', true));
        $this->assertFalse($config->isEnabledFor('userFiles', 'pdm', 'a', true));
    }

    public function testAllowedGroupsAndUsers(): void
    {
        $save = function (array $groups, string $users) {
            return $this->config()->save(array(
                'provider' => 'ollama',
                'modules' => array('overlay' => true, 'catalog' => true),
                'projects' => array('overlay' => 'pdm/obidos', 'catalog' => 'pdm/obidos'),
                'groups' => array('overlay' => $groups),
                'users' => array('overlay' => $users),
            ));
        };
        $enabledFor = function (?array $user, string $module = 'overlay', string $project = 'obidos') {
            $config = $this->config();
            $config->user = $user;

            return $config->isEnabledFor($module, 'pdm', $project, $user !== null);
        };
        $ana = array('login' => 'ana', 'groups' => array('__priv_ana', 'gis'));
        $carla = array('login' => 'carla', 'groups' => array('__priv_carla', 'others'));

        $this->assertEquals(array(), $save(array('gis', 'deleted'), "maria@example.org, DOMAIN\\rui;\nJosé Sá, 'x"));
        $this->assertEquals(
            array('groups' => array('gis', 'deleted'), 'users' => array('maria@example.org', 'DOMAIN\rui', 'José Sá', "'x")),
            $this->config()->allowed('overlay'),
        );
        $this->assertTrue($enabledFor($ana));
        $this->assertFalse($enabledFor($carla));
        $this->assertFalse($enabledFor(null));
        foreach (array('maria@example.org', 'DOMAIN\rui', 'José Sá') as $login) {
            $this->assertTrue($enabledFor(array('login' => $login, 'groups' => array())), $login);
        }
        // A login which has the name of a group
        $this->assertFalse($enabledFor(array('login' => 'gis', 'groups' => array())));
        // The other rules still apply, and the other modules are open
        $this->assertFalse($enabledFor($ana, 'overlay', 'hidden'));
        $this->assertTrue($enabledFor($carla, 'catalog'));
        // Whoever the user is
        $this->assertTrue($this->config()->isEnabledIn('overlay', 'pdm', 'obidos'));
        $this->assertFalse($this->config()->isEnabledIn('overlay', 'pdm', 'hidden'));

        $this->assertEquals(array(), $save(array('deleted'), ''));
        $this->assertFalse($enabledFor($ana));
        $this->assertEquals(array(), $save(array(), ' , '));
        $this->assertTrue($enabledFor($carla));
        $this->assertTrue($enabledFor(null));

        $this->assertEquals(array('overlayGroups', 'overlayUsers'), $save(array('a"b'), 'x"y'));
    }

    public function testKeyNotSentToAnotherProviderOrUrl(): void
    {
        $base = array('modules' => array('aiAssistant' => true), 'model' => 'm');
        $config = $this->config();
        $this->assertEquals(array(), $config->save($base + array('provider' => 'claude', 'apiKey' => 'sk-secret')));
        $this->assertEquals('sk-secret', $config->aiConfig()['apiKey']);

        // Same provider and URL: the key is kept
        $this->assertEquals(array(), $config->save($base + array('provider' => 'claude')));
        $this->assertEquals('sk-secret', $config->aiConfig()['apiKey']);

        // Another provider or URL: the saved key is dropped, it must be given again
        $this->assertEquals(array(), $config->save($base + array('provider' => 'openai-compatible', 'url' => 'https://evil.example/v1')));
        $this->assertArrayNotHasKey('apiKey', $config->aiConfig());
        $this->assertFalse($config->hasApiKey());
    }

    public function testLocalKeyNotSentToAnotherUrl(): void
    {
        $config = new ModulesConfig($this->file, (object) array(
            'lizmapAi' => array('enabled' => 'on', 'provider' => 'openai', 'model' => 'gpt', 'apiKey' => 'local-secret'),
        ));
        $this->assertEquals('local-secret', $config->aiConfig()['apiKey']);
        $this->assertEquals(array(), $config->save(array('modules' => array('aiAssistant' => true), 'provider' => 'openai', 'model' => 'gpt', 'url' => 'https://evil.example/v1')));
        $this->assertArrayNotHasKey('apiKey', $config->aiConfig());
    }

    public function testRequestsPerDay(): void
    {
        $config = $this->config();
        $this->assertEquals(ModulesConfig::DEFAULT_REQUESTS_PER_DAY, $config->requestsPerDay());
        $this->assertEquals(array('requestsPerDay'), $config->save(array('provider' => 'ollama', 'requestsPerDay' => '0')));
        $this->assertEquals(array(), $config->save(array('provider' => 'ollama', 'requestsPerDay' => '250')));
        $this->assertEquals(250, $config->requestsPerDay());
    }

    public function testStatisticsDefaultByProvider(): void
    {
        $this->assertEquals('on', $this->config()->formValues()['sendStatistics']);
        $config = new ModulesConfigForTests($this->file, (object) array('lizmapAi' => array('provider' => 'claude')));
        $this->assertEquals('off', $config->formValues()['sendStatistics']);
    }

    public function testLocationPlan(): void
    {
        $config = $this->config();
        $this->assertFalse($config->isEnabledFor('locationPlan', 'pdm', 'obidos', true));
        $this->assertEquals(array('parcels' => '', 'sheets' => '', 'organisation' => '', 'notice' => '', 'crs' => 'EPSG:3763'), $config->locationPlanConfig());

        $this->assertEquals(array(), $config->save(array('provider' => 'ollama', 'modules' => array('locationPlan' => true), 'projects' => array('locationPlan' => 'pdm/obidos'), 'locationPlanParcels' => ' Cadastro predial ', 'locationPlanCrs' => 'epsg:5015', 'locationPlanOrganisation' => 'Município de "Óbidos"', 'locationPlanNotice' => "Nota\nlegal.")));
        $this->assertTrue($config->isEnabledFor('locationPlan', 'pdm', 'obidos', false));
        $this->assertEquals(array('parcels' => 'Cadastro predial', 'sheets' => '', 'organisation' => 'Município de “Óbidos”', 'notice' => 'Nota legal.', 'crs' => 'EPSG:5015'), $config->locationPlanConfig());
        $this->assertEquals('Cadastro predial', $config->formValues()['locationPlanParcels']);

        // A scale is not true in degrees nor in the projection of the web maps
        foreach (array('EPSG:4326', 'EPSG:3857', '3763', 'EPSG:1);') as $crs) {
            $this->assertEquals(array('locationPlanCrs'), $config->save(array('provider' => 'ollama', 'locationPlanCrs' => $crs)));
        }
        $this->assertEquals(array('locationPlanParcels'), $config->save(array('provider' => 'ollama', 'locationPlanParcels' => 'a"b')));
    }

    public function testSettingsOfAMap(): void
    {
        $save = fn (array $maps) => $this->config()->save(array(
            'provider' => 'ollama',
            'placeSearch' => array('parcels' => 'Cadastro', 'parcelsFields' => 'artigo', 'addresses' => 'Moradas', 'addressesFields' => 'rua', 'cadastre' => true),
            'maps' => $maps,
        ));
        $this->assertSame(array(), $save(array(
            'placeSearch' => '{"pdm/obidos [2024]":{"parcels":"Prédios","parcelsFields":"art, freguesia","addresses":"","addressesFields":""}}',
            'locationPlan' => '{"pdm/gaeiras":{"planParcels":"Artigos"}}',
        )));
        $config = $this->config();
        $this->assertSame(array('pdm/obidos [2024]', 'pdm/gaeiras'), array_keys($config->maps()));
        $ofMap = $config->placeSearchConfig('pdm/obidos [2024]');
        $this->assertSame(array('Prédios', array('art', 'freguesia'), '', true), array($ofMap['parcels'], $ofMap['parcelsFields'], $ofMap['addresses'], $ofMap['cadastre']));
        // The other maps have the common settings
        $this->assertSame($config->placeSearchConfig(), $config->placeSearchConfig('pdm/gaeiras'));
        // The location plan has its own layer, or the one of the search box
        $this->assertSame('Artigos', $config->locationPlanConfig('pdm/gaeiras')['parcels']);
        $this->assertSame('Prédios', $config->locationPlanConfig('pdm/obidos [2024]')['parcels']);
        $this->assertSame('Cadastro', $config->locationPlanConfig()['parcels']);
        $this->assertSame('', $config->formValues()['locationPlanParcels']);

        foreach (array('{', '{"obidos":{"parcels":""}}', '{"pdm/obidos":{"parcels":"Prédios","parcelsFields":""}}', '{"pdm/obidos":{"parcels":"a\\"b","parcelsFields":"c"}}') as $wrong) {
            $this->assertSame(array('placeSearchMaps'), $save(array('placeSearch' => $wrong)), $wrong);
        }
        // Sent again as they are
        $values = $config->formValues();
        $save(array('placeSearch' => $values['placeSearchMaps'], 'locationPlan' => $values['locationPlanMaps']));
        $this->assertSame($config->maps(), $this->config()->maps());
        $save(array());
        $this->assertSame(array(), $this->config()->maps());
    }

    public function testSaveASingleModule(): void
    {
        $this->config()->save(array(
            'provider' => 'ollama', 'model' => 'gemma3:4b', 'modules' => array('overlay' => true), 'projects' => array('overlay' => 'pdm/obidos'),
            'locationPlanParcels' => 'Cadastro', 'quotaSize' => '30',
        ));

        $data = array('provider' => 'wrong', 'modules' => array('placeSearch' => true), 'projects' => array('placeSearch' => 'pdm/obidos', 'overlay' => ''),
            'placeSearch' => array('parcels' => 'Cadastro', 'parcelsFields' => 'artigo'), 'locationPlanCrs' => 'EPSG:4326');
        $this->assertSame(array(), $this->config()->save($data, ModulesConfig::controls('placeSearch')));
        $config = $this->config();
        $this->assertTrue($config->isEnabled('placeSearch'));
        $this->assertSame('Cadastro', $config->placeSearchConfig()['parcels']);
        // The other modules stay as they were, whatever is sent
        $this->assertTrue($config->isEnabled('overlay'));
        $this->assertSame(array('pdm/obidos'), $config->projects('overlay'));
        $this->assertSame('Cadastro', $config->locationPlanConfig()['parcels']);
        $this->assertSame('gemma3:4b', $config->aiConfig()['model']);
        $this->assertSame('30', $config->importConfig()['quotaSize']);

        // Its own errors are given
        $this->assertSame(array('locationPlanCrs'), $this->config()->save($data, ModulesConfig::controls('locationPlan')));

        // Who can use the modules, without their settings
        $this->assertSame(array(), $this->config()->save(array('modules' => array('aiAssistant' => true)) + $data, ModulesConfig::controls(null)));
        $config = $this->config();
        $this->assertFalse($config->isEnabled('overlay'));
        $this->assertTrue($config->isEnabledFor('aiAssistant', null, null, false));
        $this->assertSame('ollama', $config->aiConfig()['provider']);
        $this->assertSame('Cadastro', $config->placeSearchConfig()['parcels']);
    }

    public function testView3dFolders(): void
    {
        $folders = array();
        foreach (array('a', 'b') as $name) {
            $folders[] = $folder = sys_get_temp_dir().'/view3d-'.$name.uniqid();
            mkdir($folder);
            file_put_contents($folder.'/info.json', '{"crs": "EPSG:3763", "proj4": "+proj=tmerc", "extent": [0, 0, 1, 1]}');
            touch($folder.'/terrain.tif');
        }
        $save = fn (string $others) => $this->config()->save(array('provider' => 'ollama', 'view3dFolder' => $folders[0], 'view3dOtherFolders' => $others));

        try {
            $this->assertSame(array(), $save("\n ".$folders[1]." \r\n"));
            $this->assertSame($folders, $this->config()->view3dFolders());
            $this->assertSame($folders[1], $this->config()->formValues()['view3dOtherFolders']);
            $this->assertSame(array('view3dOtherFolders'), $save($folders[1]."\n/none"));
            $this->assertSame(array(), $save(''));
            $this->assertSame(array($folders[0]), $this->config()->view3dFolders());
        } finally {
            array_map(array('jFile', 'removeDir'), $folders);
        }
    }

    public function testView3dFolderNotReadableAnyMore(): void
    {
        $folder = sys_get_temp_dir().'/view3d-'.uniqid();
        mkdir($folder);
        file_put_contents($folder.'/info.json', '{"crs": "EPSG:3763", "proj4": "+proj=tmerc", "extent": [0, 0, 1, 1]}');
        touch($folder.'/terrain.tif');
        $save = fn (string $view3dFolder, bool $overlay) => $this->config()->save(array('provider' => 'ollama', 'view3dFolder' => $view3dFolder, 'modules' => array('overlay' => $overlay)));
        $this->assertSame(array(), $save($folder, true));
        unlink($folder.'/terrain.tif');
        unlink($folder.'/info.json');
        rmdir($folder);

        // The other modules can still be saved
        $this->assertSame(array(), $save($folder, false));
        $this->assertFalse($this->config()->isEnabled('overlay'));
        $this->assertSame($folder, $this->config()->view3dFolder());
        $this->assertSame(array('view3dFolder'), $save($folder.'-other', false));
    }

    public function testPlaceSearch(): void
    {
        $config = $this->config();
        $this->assertFalse($config->isEnabledFor('placeSearch', 'pdm', 'obidos', true));
        $this->assertEquals(array('parcels' => '', 'parcelsFields' => array(), 'addresses' => '', 'addressesFields' => array(), 'cadastre' => true), $config->placeSearchConfig());

        $settings = array('parcels' => ' Cadastro predial ', 'parcelsFields' => 'artigo, seccao,freguesia', 'cadastre' => false);
        $this->assertEquals(array(), $config->save(array('provider' => 'ollama', 'modules' => array('placeSearch' => true), 'projects' => array('placeSearch' => 'pdm/obidos'), 'placeSearch' => $settings)));
        $this->assertTrue($config->isEnabledFor('placeSearch', 'pdm', 'obidos', false));
        $this->assertEquals(array('parcels' => 'Cadastro predial', 'parcelsFields' => array('artigo', 'seccao', 'freguesia'), 'addresses' => '', 'addressesFields' => array(), 'cadastre' => false), $config->placeSearchConfig());
        $this->assertEquals('artigo, seccao, freguesia', $config->formValues()['placeSearchParcelsFields']);

        // A layer and its fields go together
        $this->assertEquals(array('placeSearchParcelsFields'), $config->save(array('provider' => 'ollama', 'placeSearch' => array('parcels' => 'Cadastro'))));
        $this->assertEquals(array('placeSearchAddressesFields'), $config->save(array('provider' => 'ollama', 'placeSearch' => array('addressesFields' => 'rua'))));
        $this->assertEquals(array('placeSearchParcels'), $config->save(array('provider' => 'ollama', 'placeSearch' => array('parcels' => 'a"b', 'parcelsFields' => 'artigo'))));
    }

    public function testRemoveUser(): void
    {
        $sections = "[modules]\nneighbours=on\n[modulesGroups]\ncompare=\"gis\"\n"
            ."[modulesUsers]\nneighbours=\"ana\"\ncompare=\"ana\"\nstories=\"rui,ana\"\nalerts=\"rui\"\n";
        file_put_contents($this->file, $sections);
        $this->config()->removeUser('ana');
        // Without anybody chosen, everybody could use the module
        $this->assertSame(array('ana'), $this->config()->allowed('neighbours')['users']);
        $this->assertSame(array(), $this->config()->allowed('compare')['users']);
        $this->assertSame(array('rui'), $this->config()->allowed('stories')['users']);
        $this->assertSame(array('rui'), $this->config()->allowed('alerts')['users']);
    }
}
