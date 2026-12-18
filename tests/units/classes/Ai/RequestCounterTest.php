<?php

use Lizmap\Ai\RequestCounter;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversNothing]
class RequestCounterTest extends TestCase
{
    protected $dir;

    protected $now = 1765390000;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/'.uniqid('aicounters_');
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') ?: array() as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);
    }

    protected function counter()
    {
        return new RequestCounter($this->dir, function () {
            return $this->now;
        });
    }

    public function testLimitByUserWhateverTheSession(): void
    {
        $alice = RequestCounter::userKey('alice', '1.2.3.4');
        for ($i = 0; $i < 3; ++$i) {
            // A new counter object, as a new request in a new session
            $this->assertNull($this->counter()->count($alice, 3, 100));
        }
        $this->assertEquals(RequestCounter::USER_LIMIT, $this->counter()->count($alice, 3, 100));
        // Another user is not limited
        $this->assertNull($this->counter()->count(RequestCounter::userKey('bob', '1.2.3.4'), 3, 100));
        // One hour later
        $this->now += 3601;
        $this->assertNull($this->counter()->count($alice, 3, 100));
    }

    public function testAnonymousUsersByAddress(): void
    {
        $this->assertEquals('ip:1.2.3.4', RequestCounter::userKey(null, '1.2.3.4'));
        $this->assertEquals('login:a', RequestCounter::userKey('a', '1.2.3.4'));
        $anonymous = RequestCounter::userKey(null, '1.2.3.4');
        $this->assertNull($this->counter()->count($anonymous, 1, 100));
        $this->assertEquals(RequestCounter::USER_LIMIT, $this->counter()->count($anonymous, 1, 100));
    }

    public function testLimitByDay(): void
    {
        $this->assertNull($this->counter()->count('login:a', 10, 2));
        $this->assertNull($this->counter()->count('login:b', 10, 2));
        $this->assertEquals(RequestCounter::DAY_LIMIT, $this->counter()->count('login:c', 10, 2));
        // The next day
        $this->now += 86400;
        $this->assertNull($this->counter()->count('login:c', 10, 2));
    }
}
