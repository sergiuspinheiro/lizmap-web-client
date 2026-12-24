<?php

use Lizmap\Stories\Story;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 *
 * @coversNothing
 */
class StoryTest extends TestCase
{
    protected const IMAGE = '0123456789abcdef0123456789abcdef';

    public function testNormalize(): void
    {
        $content = Story::normalize(array(
            'summary' => "  One\r\ntwo ",
            'other' => 'unknown',
            'steps' => array(
                array(
                    'title' => 'First <b>',
                    'link' => array('label' => 'Law', 'url' => 'https://example.org/a?b=1&c=2#d'),
                    'image' => array('id' => self::IMAGE, 'alt' => 'A picture', 'other' => 1),
                    'map' => array('repository' => 'repo', 'project' => 'my project', 'view' => '-9.5,39,-8,39.5|A%20b,C|default,|1,0.5|', 'legend' => 1),
                ),
                array(),
            ),
        ));
        $this->assertEquals(array('summary', 'credits', 'steps'), array_keys($content));
        $this->assertEquals("One\ntwo", $content['summary']);
        // Kept as it is: the page escapes it
        $this->assertEquals('First <b>', $content['steps'][0]['title']);
        $this->assertEquals(array('id' => self::IMAGE, 'alt' => 'A picture'), $content['steps'][0]['image']);
        $this->assertTrue($content['steps'][0]['map']['legend']);
        $this->assertNull($content['steps'][1]['map']);
        $this->assertEquals(array('repo/my project'), Story::maps($content));
        $this->assertEquals(array(self::IMAGE), Story::images($content));
        // A saved content does not change when it is saved again
        $this->assertEquals($content, Story::normalize(json_decode(json_encode($content), true)));
    }

    public static function invalidContents(): array
    {
        $map = array('repository' => 'repo', 'project' => 'project', 'view' => '');

        return array(
            'not a content' => array(null),
            'text as steps' => array(array('steps' => 'a')),
            'too many steps' => array(array('steps' => array_fill(0, Story::MAX_STEPS + 1, array()))),
            'text too long' => array(array('steps' => array(array('title' => str_repeat('a', 201))))),
            'array as text' => array(array('steps' => array(array('text' => array('a'))))),
            'script link' => array(array('steps' => array(array('link' => array('url' => 'javascript:alert(1)'))))),
            'quoted link' => array(array('steps' => array(array('link' => array('url' => 'https://a.org/"onclick="x'))))),
            'image path' => array(array('steps' => array(array('image' => array('id' => '../../secret'))))),
            'map without project' => array(array('steps' => array(array('map' => array('repository' => 'repo'))))),
            'view with a tag' => array(array('steps' => array(array('map' => array('view' => '1,2,3,4|<script>') + $map)))),
            'view without extent' => array(array('steps' => array(array('map' => array('view' => 'permalink=1') + $map)))),
        );
    }

    #[DataProvider('invalidContents')]
    public function testInvalid($content): void
    {
        $this->expectException(InvalidArgumentException::class);
        Story::normalize($content);
    }

    public function testTitle(): void
    {
        $this->assertEquals('A story', Story::title(' A story '));
        $this->expectException(InvalidArgumentException::class);
        Story::title(' ');
    }

    public function testParagraphs(): void
    {
        $this->assertEquals(array('One', 'Two', 'Three'), Story::paragraphs("One\n\n Two\nThree\n"));
        $this->assertEquals(array(), Story::paragraphs(''));
    }

    public function testImageType(): void
    {
        $gif = base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $this->assertEquals('image/png', Story::imageType($png));
        $this->assertNull(Story::imageType($gif));
        $this->assertNull(Story::imageType('<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>'));
        $this->assertNull(Story::imageType(''));
        $this->assertNull(Story::imageType($png.str_repeat(' ', Story::MAX_IMAGE_SIZE)));
    }
}
