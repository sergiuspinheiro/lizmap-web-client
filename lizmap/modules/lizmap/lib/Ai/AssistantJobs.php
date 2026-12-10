<?php

/**
 * Requests to the AI assistant answered in the background: the browser gets an
 * id at once, then asks for the answer until it is ready, so that a slow local
 * model is not cut by the timeout of a proxy or of the web server.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\Ai;

class AssistantJobs
{
    /** Time after which a job is deleted, in seconds */
    public const LIFETIME = 3600;

    /** Time after which a running job is considered stopped, in seconds */
    public const RUNNING_TIMEOUT = 360;

    /** Refusal of a new job: the server already computes the maximum number of answers */
    public const BUSY = 'busy';

    /** Refusal of a new job: the owner already waits for an answer */
    public const OWNER_RUNNING = 'running';

    /** @var string the directory of the jobs */
    protected $dir;

    /**
     * @param string $dir the directory of the jobs
     */
    public function __construct($dir)
    {
        $this->dir = rtrim($dir, '/').'/';
    }

    /**
     * Can the answer be computed after the response is sent (PHP-FPM).
     *
     * @return bool
     */
    public static function canRunInBackground()
    {
        return function_exists('fastcgi_finish_request');
    }

    /**
     * Send a JSON response and close the connection, the script going on
     * (without PHP-FPM, e.g. Apache mod_php).
     *
     * @param string $json the response body
     */
    public static function sendAndClose($json)
    {
        ignore_user_abort(true);
        set_time_limit(330);
        // A compressed response would be sent only at the end of the script
        if (function_exists('apache_setenv')) {
            @apache_setenv('no-gzip', '1');
        }
        @ini_set('zlib.output_compression', '0');
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Length: '.strlen($json));
            header('Connection: close');
            header('Cache-Control: no-store');
        }
        echo $json;
        flush();
        if (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        }
    }

    /**
     * Create a job.
     *
     * @param string $owner the owner of the job, e.g. the session id: only the owner reads it
     *
     * @return string the job id
     */
    public function create($owner)
    {
        $this->cleanup();
        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0775, true);
        }
        $id = bin2hex(random_bytes(16));
        $this->write($id, array('owner' => hash('sha256', (string) $owner), 'state' => 'running', 'started' => time()));

        return $id;
    }

    /**
     * Why a new job would be refused now: too many jobs running on the server,
     * or a job of the same owner running.
     *
     * @param string $owner the owner of the new job
     * @param int    $max   the maximum number of jobs running at the same time
     *
     * @return null|string BUSY, OWNER_RUNNING, or null when a job can start
     */
    public function refusal($owner, $max)
    {
        $running = 0;
        $hash = hash('sha256', (string) $owner);
        $limit = time() - self::RUNNING_TIMEOUT;
        foreach (glob($this->dir.'*.json') ?: array() as $file) {
            $job = json_decode((string) @file_get_contents($file), true);
            if (!is_array($job) || ($job['state'] ?? '') !== 'running' || ($job['started'] ?? 0) < $limit) {
                continue;
            }
            if (hash_equals((string) ($job['owner'] ?? ''), $hash)) {
                return self::OWNER_RUNNING;
            }
            ++$running;
        }

        return $running >= max(1, (int) $max) ? self::BUSY : null;
    }

    /**
     * Create a job if the limits allow it: the check and the creation are
     * done under a lock, so that two requests cannot both take the last place.
     *
     * @param string $owner the owner of the job, e.g. the session id
     * @param int    $max   the maximum number of jobs running at the same time
     *
     * @return array{0: null|string, 1: null|string} the job id, or null and the refusal (BUSY, OWNER_RUNNING)
     */
    public function createIfAllowed($owner, $max)
    {
        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0775, true);
        }
        $lock = @fopen($this->dir.'.lock', 'c');
        if ($lock) {
            flock($lock, LOCK_EX);
        }

        try {
            $refusal = $this->refusal($owner, $max);

            return $refusal === null ? array($this->create($owner), null) : array(null, $refusal);
        } finally {
            if ($lock) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    /**
     * Save the answer of a job.
     *
     * @param string $id   the job id
     * @param array  $data the answer, or an error: error, code, reason
     */
    public function finish($id, array $data)
    {
        $job = $this->load($id);
        if ($job === null) {
            return;
        }
        $job['state'] = isset($data['error']) ? 'error' : 'done';
        $job['data'] = $data;
        $this->write($id, $job);
    }

    /**
     * Read a job.
     *
     * @param string $id    the job id
     * @param string $owner the owner of the job
     *
     * @return null|array{state: string, data?: array, started: int} null if unknown or not owned
     */
    public function read($id, $owner)
    {
        $job = $this->load($id);
        if ($job === null || !hash_equals($job['owner'], hash('sha256', (string) $owner))) {
            return null;
        }
        unset($job['owner']);

        return $job;
    }

    /**
     * @param string $id the job id
     *
     * @return null|array the job
     */
    protected function load($id)
    {
        if (!preg_match('/^[0-9a-f]{32}$/', (string) $id) || !is_file($this->dir.$id.'.json')) {
            return null;
        }
        $job = json_decode((string) file_get_contents($this->dir.$id.'.json'), true);

        return is_array($job) && isset($job['owner']) ? $job : null;
    }

    protected function write($id, array $job)
    {
        $file = $this->dir.$id.'.json';
        file_put_contents($file.'.tmp', json_encode($job, JSON_UNESCAPED_UNICODE));
        rename($file.'.tmp', $file);
    }

    /**
     * Delete the old jobs.
     */
    protected function cleanup()
    {
        foreach (glob($this->dir.'*.json') ?: array() as $file) {
            if (filemtime($file) < time() - self::LIFETIME) {
                @unlink($file);
            }
        }
    }
}
