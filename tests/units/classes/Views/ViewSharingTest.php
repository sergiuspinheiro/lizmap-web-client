<?php

use Lizmap\Views\ViewSharing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 *
 * @coversNothing
 */
class ViewSharingTest extends TestCase
{
    public static function recipients()
    {
        $mine = array('planning' => 'Planning', 'users' => 'Users');

        return array(
            'group of the owner' => array('group', 'planning', $mine, array(), true),
            'another group' => array('group', 'admins', $mine, array(), false),
            'colleague' => array('user', 'bob', $mine, array('planning' => 'Planning', 'x' => 'X'), true),
            'user of another group' => array('user', 'eve', $mine, array('x' => 'X'), false),
            'unknown login' => array('user', 'nobody', $mine, array(), false),
            'itself' => array('user', 'alice', $mine, $mine, false),
            'no login' => array('user', '', $mine, $mine, false),
            'unknown type' => array('other', 'bob', $mine, $mine, false),
        );
    }

    #[DataProvider('recipients')]
    public function testCanShareWith($type, $target, $groups, $recipientGroups, $expected): void
    {
        $this->assertSame($expected, ViewSharing::canShareWith('alice', $type, $target, $groups, $recipientGroups));
    }

    public function testSharedConfig(): void
    {
        $config = array(
            'order' => array('root' => array('a')),
            'map' => '1,2,3,4',
            'imports' => array(12, 13),
            'external' => array(
                array('type' => 'wms', 'url' => 'https://example.org/wms?map=x'),
                array('type' => 'wms', 'url' => 'https://me:secret@example.org/wms'),
                'not a layer',
            ),
        );
        $shared = ViewSharing::sharedConfig($config);
        $this->assertEquals(4, $shared['removed']);
        $this->assertSame(array(), $shared['config']['imports']);
        $this->assertSame(array($config['external'][0]), $shared['config']['external']);
        $this->assertSame($config['order'], $shared['config']['order']);
        $this->assertSame('1,2,3,4', $shared['config']['map']);

        // A view saved before
        $this->assertEquals(0, ViewSharing::sharedConfig(array())['removed']);
    }

    public function testHasSecret(): void
    {
        foreach (array('api_key=1', 'apiKey=1', 'KEY=1', 'map=x&access_token=1', 'map=x&amp;token=1', 'PassWord=1', 'Ocp-Apim-Subscription-Key=1') as $query) {
            $this->assertTrue(ViewSharing::hasSecret('https://example.org/wms?'.$query), $query);
        }
        foreach (array('', 'map=/keys/x.qgs', 'token=', 'keyword=rua', 'layers=monkey', 'pass_through=') as $query) {
            $this->assertFalse(ViewSharing::hasSecret('https://example.org/wms?'.$query), $query);
        }
        $this->assertTrue(ViewSharing::hasSecret('https://me:secret@example.org/wms'));
    }
}
