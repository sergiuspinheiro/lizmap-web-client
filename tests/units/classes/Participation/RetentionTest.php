<?php

use Lizmap\Participation\Retention;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 *
 * @coversNothing
 */
class RetentionTest extends TestCase
{
    public function testMonths(): void
    {
        $this->assertSame(12, Retention::months('12'));
        // Without a deadline
        foreach (array('', null, '0', '-6', '7', 'x', array(12)) as $value) {
            $this->assertNull(Retention::months($value));
        }
    }

    public function testLastDay(): void
    {
        $this->assertSame('2027-06-30', Retention::lastDay('2026-06-30', 12));
        $this->assertSame('2027-02-28', Retention::lastDay('2026-08-31', '6'));
        $this->assertNull(Retention::lastDay('2026-06-30', null));
        $this->assertNull(Retention::lastDay(null, 12));
    }

    public function testIsOver(): void
    {
        $this->assertFalse(Retention::isOver('2026-06-30', 12, '2027-06-30'));
        $this->assertTrue(Retention::isOver('2026-06-30', 12, '2027-07-01'));
        $this->assertFalse(Retention::isOver('2000-01-01', null, '2027-07-01'));
    }

    public function testError(): void
    {
        $this->assertNull(Retention::error(null, '', '', '2027-01-01'));
        $this->assertNull(Retention::error('2000-01-01', '', '', '2027-01-01'));
        $this->assertNull(Retention::error('2026-12-31', '', 12, '2027-01-01'));
        $this->assertSame('nolastday', Retention::error(null, '', 12, '2027-01-01'));
        $this->assertSame('past', Retention::error('2025-01-01', 24, 12, '2027-01-01'));
    }
}
