<?php

use Lizmap\Ai\AssistantJobs;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 *
 * @coversNothing
 */
class AssistantJobsTest extends TestCase
{
    public function testJobs()
    {
        $dir = sys_get_temp_dir().'/lizmap-ai-jobs-'.bin2hex(random_bytes(4));
        $jobs = new AssistantJobs($dir);
        $id = $jobs->create('session-a');
        $this->assertEquals(32, strlen($id));
        $this->assertEquals('running', $jobs->read($id, 'session-a')['state']);
        // Another session cannot read it
        $this->assertNull($jobs->read($id, 'session-b'));
        $this->assertNull($jobs->read('../etc/passwd', 'session-a'));

        $jobs->finish($id, array('answer' => 'Espaço urbano'));
        $job = $jobs->read($id, 'session-a');
        $this->assertEquals('done', $job['state']);
        $this->assertEquals('Espaço urbano', $job['data']['answer']);
        $this->assertArrayNotHasKey('owner', $job);

        $other = $jobs->create('session-a');
        $jobs->finish($other, array('error' => 'timeout', 'code' => 504));
        $this->assertEquals('error', $jobs->read($other, 'session-a')['state']);

        array_map('unlink', glob($dir.'/*'));
        rmdir($dir);
    }

    public function testQueue()
    {
        $dir = sys_get_temp_dir().'/lizmap-ai-jobs-'.bin2hex(random_bytes(4));
        $jobs = new AssistantJobs($dir);
        $this->assertNull($jobs->refusal('session-a', 2));

        list($first, $refusal) = $jobs->createIfAllowed('session-a', 2);
        $this->assertEquals(32, strlen($first));
        $this->assertNull($refusal);
        // The same user waits for the answer of the first analysis
        $this->assertEquals(array(null, AssistantJobs::OWNER_RUNNING), $jobs->createIfAllowed('session-a', 2));

        list($second) = $jobs->createIfAllowed('session-b', 2);
        $this->assertNotNull($second);
        // The server computes 2 answers: a third user is refused
        $this->assertEquals(array(null, AssistantJobs::BUSY), $jobs->createIfAllowed('session-c', 2));

        // An answer frees a place
        $jobs->finish($first, array('answer' => 'ok'));
        list($third) = $jobs->createIfAllowed('session-c', 2);
        $this->assertNotNull($third);

        // A job running for too long has stopped: it takes no place
        $file = $dir.'/'.$second.'.json';
        $job = json_decode(file_get_contents($file), true);
        $job['started'] = time() - AssistantJobs::RUNNING_TIMEOUT - 1;
        file_put_contents($file, json_encode($job));
        $this->assertNull($jobs->refusal('session-b', 2));

        array_map('unlink', glob($dir.'/{,.}*.*', GLOB_BRACE) ?: array());
        @unlink($dir.'/.lock');
        rmdir($dir);
    }
}
