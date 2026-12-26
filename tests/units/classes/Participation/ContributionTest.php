<?php

use Lizmap\Participation\Contribution;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 *
 * @coversNothing
 */
class ContributionTest extends TestCase
{
    protected const CATEGORIES = array('Housing', 'Mobility');

    protected const VALUES = array(
        'lon' => '-9.19188234', 'lat' => '39.3609511', 'category' => 'Housing', 'text' => " A tree\r\nhere ",
    );

    protected static function record(array $values = array()): object
    {
        return (object) ($values + array(
            'id' => '4', 'lon' => '-9.1', 'lat' => '39.3', 'category' => 'Housing', 'text' => '=SUM(1)', 'publishedText' => null,
            'answer' => null, 'status' => 'pending', 'token' => 'secret', 'created' => '2026-12-24 10:11:12', 'moderator' => null, 'moderated' => null,
        ));
    }

    public function testNormalize(): void
    {
        $this->assertSame(
            array('lon' => -9.191882, 'lat' => 39.360951, 'category' => 'Housing', 'text' => "A tree\nhere"),
            Contribution::normalize(self::VALUES, self::CATEGORIES),
        );
        $this->assertNotNull(Contribution::normalize(array('category' => '') + self::VALUES, array()));
        $this->assertNotNull(Contribution::normalize(array('text' => str_repeat('é', 2000)) + self::VALUES, self::CATEGORIES));
    }

    public static function invalidValues(): array
    {
        return array(
            'no place' => array(array('lat' => null)),
            'out of the world' => array(array('lon' => '181')),
            'no category' => array(array('category' => '')),
            'other category' => array(array('category' => 'Other')),
            'category as an array' => array(array('category' => array('Housing'))),
            'no text' => array(array('text' => " \n ")),
            'text as an array' => array(array('text' => array('a'))),
            'too long' => array(array('text' => str_repeat('é', 2001))),
        );
    }

    #[DataProvider('invalidValues')]
    public function testInvalid(array $values): void
    {
        $this->assertNull(Contribution::normalize($values + self::VALUES, self::CATEGORIES));
    }

    public function testText(): void
    {
        $this->assertSame("a\n\nb", Contribution::text("\0a\r\n\r\n\r\n\r\nb\u{202E}"));
        $this->assertSame('', Contribution::text("\xFF"));
    }

    public function testCategories(): void
    {
        $this->assertSame(self::CATEGORIES, Contribution::categories("Housing \r\n\r\nMobility\nHousing"));
        $this->assertSame(array(), Contribution::categories(null));
        $this->assertCount(Contribution::MAX_CATEGORIES, Contribution::categories(implode("\n", range(1, 50))));
    }

    public static function periods(): array
    {
        return array(
            array('draft', 0, null, null),
            array('open', 1, null, null),
            array('open', 1, '2026-12-24', '2026-12-24'),
            array('before', 1, '2026-12-25', null),
            array('after', 1, null, '2026-12-23'),
        );
    }

    #[DataProvider('periods')]
    public function testPeriod(string $expected, int $published, ?string $opens, ?string $closes): void
    {
        $participation = (object) array('published' => $published, 'opens' => $opens, 'closes' => $closes);
        $this->assertSame($expected, Contribution::period($participation, '2026-12-24'));
    }

    public function testPublished(): void
    {
        // The text before the moderation is not given
        $this->assertSame(
            array('id' => 4, 'date' => '2026-12-24', 'category' => 'Housing', 'text' => 'Tree', 'edited' => true, 'answer' => 'Yes'),
            Contribution::published(self::record(array('text' => 'Tree, call 123', 'publishedText' => 'Tree', 'answer' => 'Yes', 'moderator' => 'admin'))),
        );
        $this->assertFalse(Contribution::published(self::record())['edited']);
    }

    public function testExport(): void
    {
        $this->assertSame('', Contribution::exported(self::record())['published_text']);
        $this->assertSame('=SUM(1)', Contribution::exported(self::record(array('status' => 'approved')))['published_text']);

        $geojson = Contribution::geojson(array(self::record()), array(Contribution::class, 'exported'));
        $this->assertSame(array(-9.1, 39.3), $geojson['features'][0]['geometry']['coordinates']);
        $this->assertArrayNotHasKey('token', $geojson['features'][0]['properties']);

        $csv = Contribution::csv(array(self::record(), self::record(array('text' => "a;\"b\"\nc"))));
        $this->assertStringStartsWith("\xEF\xBB\xBFid;created;category;text;", $csv);
        $this->assertStringContainsString(";'=SUM(1);", $csv);
        $this->assertStringContainsString("\"a;\"\"b\"\"\nc\"", $csv);
        $this->assertStringContainsString(';-9.1;39.3', $csv);
        $this->assertStringNotContainsString('secret', $csv);
    }
}
