<?php

use Lizmap\App\ModulesConfig;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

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
        return new ModulesConfig($this->file, (object) array(
            'lizmapAi' => array('enabled' => 'on', 'provider' => 'ollama', 'model' => 'gemma3:4b'),
            'catalogImport' => array('quotaSize' => '30'),
        ));
    }

    public function testDefaults(): void
    {
        $config = $this->config();
        $this->assertTrue($config->isEnabled('catalog'));
        $this->assertTrue($config->isEnabled('layerCompare'));
        // From [lizmapAi] enabled
        $this->assertTrue($config->isEnabled('aiAssistant'));
        $this->assertEquals('30', $config->formValues()['quotaSize']);
        $this->assertEquals(ModulesConfig::DEFAULT_REQUESTS_PER_HOUR, $config->requestsPerHour());
        $this->assertFalse($config->hasApiKey());
    }

    public function testInvalidValues(): void
    {
        $errors = $this->config()->save(array(
            'provider' => 'evil',
            'url' => 'file:///etc/passwd',
            'apiKey' => "key\nother=1",
            'maxFeatures' => 'abc',
        ));
        $this->assertEquals(array('provider', 'url', 'apiKey', 'maxFeatures'), $errors);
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
            'quotaSize' => '50',
        );
        $this->assertEquals(array(), $this->config()->save($data));
        $config = $this->config();
        $this->assertFalse($config->isEnabled('layerCompare'));
        $this->assertTrue($config->hasApiKey());
        $this->assertEquals(30, $config->requestsPerHour());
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
        $config = new ModulesConfig($this->file, (object) array('lizmapAi' => array('provider' => 'claude')));
        $this->assertEquals('off', $config->formValues()['sendStatistics']);
    }
}
