<?php

use Lizmap\Alerts\Subscription;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 *
 * @coversNothing
 */
class SubscriptionTest extends TestCase
{
    protected const VALUES = array(
        'email' => ' Someone@Example.org ', 'lon' => '-9.1918823', 'lat' => '39.3609511', 'radius' => '500', 'sources' => '3,1,8',
    );

    public function testNormalize(): void
    {
        $this->assertSame(array(
            'email' => 'someone@example.org',
            'lon' => -9.19188,
            'lat' => 39.36095,
            'radius' => 500,
            // Only the ones available
            'sources' => array(1, 3),
        ), Subscription::normalize(self::VALUES, array(1, 2, 3)));
    }

    public static function invalidValues(): array
    {
        return array(
            'no email' => array(array('email' => '')),
            'header injection' => array(array('email' => "a@example.org\r\nBcc: b@example.org")),
            'two emails' => array(array('email' => 'a@example.org, b@example.org')),
            'no place' => array(array('lon' => null)),
            'out of the world' => array(array('lat' => '91')),
            'other distance' => array(array('radius' => '100000')),
            'unknown theme' => array(array('sources' => '9')),
        );
    }

    #[DataProvider('invalidValues')]
    public function testInvalid(array $values): void
    {
        $this->assertNull(Subscription::normalize($values + self::VALUES, array(1, 2, 3)));
    }

    public function testIsToken(): void
    {
        $this->assertTrue(Subscription::isToken(bin2hex(random_bytes(24))));
        $this->assertFalse(Subscription::isToken(''));
        $this->assertFalse(Subscription::isToken(array('a')));
        $this->assertFalse(Subscription::isToken(str_repeat('z', 48)));
    }

    public function testCompare(): void
    {
        $this->assertSame(
            array('new' => array('10', 'b@@2'), 'removed' => array('1')),
            Subscription::compare(array('2', '10', 'b@@2'), array('1', '2')),
        );
    }

    public function testAddPending(): void
    {
        $item = array('source' => 'Works', 'text' => 'One');
        $json = Subscription::addPending(null, array($item));
        $json = Subscription::addPending($json, array_fill(0, Subscription::MAX_FEATURES + 4, $item));
        $data = json_decode($json, true);
        $this->assertEquals(Subscription::MAX_FEATURES + 5, $data['count']);
        $this->assertCount(Subscription::MAX_FEATURES, $data['items']);
    }

    public function testDescribe(): void
    {
        $attributes = array(
            array('label' => 'Name', 'value' => "<b>New</b>\n road"),
            array('label' => 'Note', 'value' => str_repeat('é', 300)),
            array('label' => 'c', 'value' => '3'),
            array('label' => 'd', 'value' => '4'),
            array('label' => 'e', 'value' => '5'),
        );
        $text = Subscription::describe($attributes);
        $this->assertStringStartsWith('Name: New road; Note: éé', $text);
        $this->assertStringEndsWith('é…; c: 3; d: 4', $text);
        $this->assertEquals('', Subscription::describe(array()));
    }

    public function testHash(): void
    {
        $this->assertEquals('', Subscription::hash(null));
        $this->assertEquals('#-9.002000,38.998000,-8.998000,39.002000', Subscription::hash(array(-9.0, 39.0, -9.0, 39.0)));
        $this->assertEquals('#-0.200000,-0.200000,1.200000,1.200000', Subscription::hash(array(0, 0, 1, 1)));
    }

    public function testIsEnding(): void
    {
        $now = strtotime('2027-01-01 10:00:00');
        $subscription = static fn ($confirmed, $expires) => (object) array('confirmed' => $confirmed, 'expires' => $expires);
        $this->assertTrue(Subscription::isEnding($subscription(1, '2027-01-20 00:00:00'), $now));
        $this->assertFalse(Subscription::isEnding($subscription(1, '2027-03-01 00:00:00'), $now));
        $this->assertFalse(Subscription::isEnding($subscription(0, '2027-01-02 00:00:00'), $now));
    }
}
