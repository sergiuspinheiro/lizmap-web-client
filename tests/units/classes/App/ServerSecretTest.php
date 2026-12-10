<?php

use Lizmap\App\ServerSecret;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversNothing]
class ServerSecretTest extends TestCase
{
    public function testSecretCreatedOnce(): void
    {
        $file = sys_get_temp_dir().'/'.uniqid('secret_').'.ini.php';

        try {
            $secret = ServerSecret::get($file);
            $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $secret);
            $this->assertEquals($secret, ServerSecret::get($file));
            $this->assertStringStartsWith(';<?php die', file_get_contents($file));

            $id = ServerSecret::identifier('lizmap-import', 'admin', $file);
            $this->assertEquals($id, ServerSecret::identifier('lizmap-import', 'admin', $file));
            $this->assertNotEquals(sha1('lizmap-import-admin'), $id);
            $this->assertNotEquals($id, ServerSecret::identifier('lizmap-import', 'other', $file));
        } finally {
            @unlink($file);
        }
    }
}
