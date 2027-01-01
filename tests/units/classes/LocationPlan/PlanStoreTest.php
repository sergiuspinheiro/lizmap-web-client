<?php

use Lizmap\LocationPlan\PlanStore;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 *
 * @coversNothing
 */
class PlanStoreTest extends TestCase
{
    /** @var string */
    protected $dir;

    /** @var PlanStore */
    protected $store;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/lizmap-plans-'.bin2hex(random_bytes(6));
        $this->store = new PlanStore($this->dir.'/temp', $this->dir.'/register/');
    }

    protected function tearDown(): void
    {
        jFile::removeDir($this->dir);
    }

    public function testNumbers(): void
    {
        $year = date('Y');
        $first = $this->store->create('ana', array('map' => 'PDM'));
        $second = $this->store->create('ana', array());
        $this->assertEquals($year.'/00001', $first['number']);
        $this->assertEquals($year.'/00002', $second['number']);

        // The number goes on when the temporary folder is emptied
        jFile::removeDir($this->dir.'/temp');
        $this->assertEquals($year.'/00003', $this->store->create('ana', array())['number']);
    }

    public function testNumbersWithoutCounter(): void
    {
        $year = date('Y');
        foreach (array(1, 2) as $i) {
            $plan = $this->store->create('ana', array());
            $this->store->document($plan['id'], array('number' => $plan['number']), static fn () => '%PDF');
        }
        // The counter was not in the backup, or is older than the register
        unlink($this->dir.'/register/counter-'.$year);
        $this->assertEquals($year.'/00003', $this->store->create('ana', array())['number']);
        file_put_contents($this->dir.'/register/counter-'.$year, '1');
        $this->assertEquals($year.'/00003', $this->store->create('ana', array())['number']);
    }

    public function testRead(): void
    {
        $id = $this->store->create('ana', array('map' => 'PDM', 'number' => 'forged'))['id'];
        $plan = $this->store->read($id, 'ana');
        $this->assertEquals('PDM', $plan['map']);
        $this->assertEquals(date('Y').'/00001', $plan['number']);
        $this->assertStringNotContainsString('ana', (string) file_get_contents($this->dir.'/temp/'.$id.'/plan.json'));

        $this->assertNull($this->store->read($id, 'rui'));
        $this->assertNull($this->store->read($id, ''));
        $this->assertNull($this->store->read(str_repeat('0', 32), 'ana'));
        $this->assertNull($this->store->read('../temp/'.$id, 'ana'));
    }

    public function testDocument(): void
    {
        $created = $this->store->create('ana', array());
        $calls = 0;
        $make = static function () use (&$calls) {
            return '%PDF '.++$calls;
        };
        $entry = array('number' => $created['number'], 'project' => '=1+1', 'x' => -88250.5);
        $path = $this->store->document($created['id'], $entry, $make);
        // Asked again: same file, no other line in the register
        $this->assertEquals($path, $this->store->document($created['id'], $entry, $make));
        $this->assertStringEqualsFile($path, '%PDF 1');

        $lines = file($this->dir.'/register/register-'.date('Y').'.csv', FILE_IGNORE_NEW_LINES);
        $this->assertEquals(array(
            'number;project;x;sha256',
            // A formula is not run by a spreadsheet
            $created['number'].";'=1+1;-88250.5;".hash('sha256', '%PDF 1'),
        ), $lines);
    }

    public function testTestPlan(): void
    {
        mkdir($this->dir);
        $created = $this->store->create('ana', array('test' => true), 'TESTE');
        $this->assertSame('TESTE', $created['number']);
        $this->store->document($created['id'], null, static fn () => '%PDF');
        // No number is taken and nothing is registered
        $this->assertSame(array('writable' => true, 'years' => array()), $this->store->state());
        $this->assertNull($this->store->registerPath(date('Y')));
        $real = $this->store->create('ana', array());
        $this->assertSame(date('Y').'/00001', $real['number']);
        $this->store->document($real['id'], array('number' => $real['number']), static fn () => '%PDF');
        $this->assertSame(array((int) date('Y') => 1), $this->store->state()['years']);
        $this->assertSame($this->dir.'/register/register-'.date('Y').'.csv', $this->store->registerPath(date('Y')));
        $this->assertNull($this->store->registerPath('../2026'));
    }

    public function testOldPlansDeleted(): void
    {
        $old = $this->store->create('ana', array())['id'];
        $this->store->save($this->store->sheetPath($old, 0), '%PDF');
        $recent = $this->store->create('ana', array())['id'];
        touch($this->dir.'/temp/'.$old.'/plan.json', time() - PlanStore::LIFETIME - 10);
        $this->store->create('ana', array());
        $this->assertDirectoryDoesNotExist($this->dir.'/temp/'.$old);
        $this->assertNotNull($this->store->read($recent, 'ana'));
    }

    public function testRegisterNotWritable(): void
    {
        mkdir($this->dir);
        touch($this->dir.'/register');
        $this->expectException(RuntimeException::class);
        $this->store->create('ana', array());
    }

    public function testFind(): void
    {
        $number = '';
        foreach (array('%PDF a', '%PDF b') as $content) {
            $plan = $this->store->create('ana', array());
            $number = $plan['number'];
            $this->store->document($plan['id'], array('number' => $number, 'date' => '2027-01-01'), static fn () => $content);
        }
        $this->assertSame($number, $this->store->find('sha256', hash('sha256', '%PDF b'))['number']);
        $this->assertSame('2027-01-01', $this->store->find('number', $number)['date']);
        $this->assertNull($this->store->find('sha256', hash('sha256', '%PDF c')));
        $this->assertNull($this->store->find('number', ''));
        $this->assertNull($this->store->find('unknown', '1'));
    }
}
