<?php

/**
 * Counts the requests to the AI assistant, to limit the costs: a number of
 * requests by user and hour, whatever the session (a new session or a
 * browser without cookies does not start the count again), and a number of
 * requests by day for all the users together.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\Ai;

use Lizmap\App\ModulesConfig;
use Lizmap\Request\ClientAddress;

class RequestCounter
{
    /** The limit by user is reached */
    public const USER_LIMIT = 'user';

    /** The limit by day is reached */
    public const DAY_LIMIT = 'day';

    /** @var string the directory of the counters */
    protected $dir;

    /** @var callable gives the current time */
    protected $clock;

    /**
     * @param string        $dir   the directory of the counters
     * @param null|callable $clock gives the current time, for the tests
     */
    public function __construct($dir, $clock = null)
    {
        $this->dir = rtrim($dir, '/').'/';
        $this->clock = $clock ?? 'time';
    }

    /**
     * Count a request of the current user with the limits of the administration.
     *
     * @return null|array{int, string} the HTTP error, or null if the request is counted
     */
    public static function checkCurrentUser()
    {
        $config = new ModulesConfig();

        try {
            $limit = (new self(\jApp::tempPath('aicounters/')))->count(
                self::userKey(self::currentLogin(), ClientAddress::current()),
                $config->requestsPerHour(),
                $config->requestsPerDay(),
            );
        } catch (\RuntimeException $e) {
            \jLog::logEx($e, 'error');

            return array(503, 'The AI assistant is not available');
        }
        if ($limit === self::DAY_LIMIT) {
            \jLog::log('AI assistant: the limit of requests by day is reached', 'lizmapadmin');

            return array(429, 'The AI assistant is paused until tomorrow: the limit of requests by day is reached');
        }
        if ($limit === self::USER_LIMIT) {
            return array(429, 'Too many requests to the AI assistant, try again later');
        }

        return null;
    }

    /**
     * Count a request of the current user. The limit by day is only for the
     * anonymous users, so that they cannot block the connected ones.
     *
     * @param string $name    the name of the counters, a folder of the temporary folder
     * @param int    $perHour maximum number of requests of a user by hour
     * @param int    $perDay  maximum number of requests by day, all the anonymous users together
     *
     * @return null|string null if the request is counted, else the limit reached: USER_LIMIT or DAY_LIMIT
     */
    public static function countCurrentUser($name, $perHour, $perDay)
    {
        $login = self::currentLogin();
        $counter = new self(\jApp::tempPath($name.($login === null ? '/anonymous/' : '/')));
        $limit = $counter->count(self::userKey($login, ClientAddress::current()), $perHour, $login === null ? $perDay : PHP_INT_MAX);
        if ($limit === self::DAY_LIMIT) {
            \jLog::log('The limit of requests by day of the anonymous users is reached: '.$name, 'lizmapadmin');
        }

        return $limit;
    }

    /**
     * Count a request to a page open to everybody, by address even when the
     * visitor is connected, with a limit by day for all of them.
     *
     * @param string $name    the name of the counters, a folder of the temporary folder
     * @param int    $perHour maximum number of requests from an address by hour
     * @param int    $perDay  maximum number of requests by day
     *
     * @return null|string null if the request is counted, else the limit reached: USER_LIMIT or DAY_LIMIT
     */
    public static function countVisitor($name, $perHour, $perDay)
    {
        $limit = (new self(\jApp::tempPath($name.'/')))->count(self::userKey(null, ClientAddress::current()), $perHour, $perDay);
        if ($limit === self::DAY_LIMIT) {
            \jLog::log('The limit of requests by day is reached: '.$name, 'lizmapadmin');
        }

        return $limit;
    }

    /**
     * @return null|string the login of the current user, null for an anonymous one
     */
    protected static function currentLogin()
    {
        return \jAuth::isConnected() ? \jAuth::getUserSession()->login : null;
    }

    /**
     * The key of a user: the login, else the address of the anonymous user.
     *
     * @param null|string $login the login, null for an anonymous user
     * @param string      $ip    the address of the user
     *
     * @return string
     */
    public static function userKey($login, $ip)
    {
        return $login !== null && $login !== '' ? 'login:'.$login : 'ip:'.$ip;
    }

    /**
     * Count a request, if the limits allow it.
     *
     * @param string $user    the key of the user, from userKey()
     * @param int    $perHour maximum number of requests of a user by hour
     * @param int    $perDay  maximum number of requests by day, all the users together
     *
     * @return null|string null if the request is counted, else the limit reached: USER_LIMIT or DAY_LIMIT
     */
    public function count($user, $perHour, $perDay)
    {
        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0770, true);
        }
        $handle = @fopen($this->dir.'lock', 'c');
        if ($handle === false) {
            throw new \RuntimeException('The counters of the AI assistant requests cannot be written');
        }
        flock($handle, LOCK_EX);

        try {
            $now = (int) call_user_func($this->clock);
            $day = gmdate('Y-m-d', $now);
            $dayFile = $this->dir.'day.json';
            $dayCount = $this->read($dayFile);
            if (($dayCount['day'] ?? '') !== $day) {
                $dayCount = array('day' => $day, 'count' => 0);
            }
            if ($dayCount['count'] >= $perDay) {
                return self::DAY_LIMIT;
            }

            $userFile = $this->dir.'user-'.hash('sha256', (string) $user).'.json';
            $times = array_values(array_filter(
                $this->read($userFile)['times'] ?? array(),
                static function ($time) use ($now) {
                    return is_int($time) && $time > $now - 3600;
                }
            ));
            if (count($times) >= $perHour) {
                return self::USER_LIMIT;
            }

            $times[] = $now;
            ++$dayCount['count'];
            $this->write($userFile, array('times' => $times));
            $this->write($dayFile, $dayCount);
            $this->cleanup($now);

            return null;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * @param string $file a JSON file
     *
     * @return array the content, empty if none
     */
    protected function read($file)
    {
        if (!is_file($file)) {
            return array();
        }
        $data = json_decode((string) file_get_contents($file), true);

        return is_array($data) ? $data : array();
    }

    /**
     * @param string $file a JSON file
     * @param array  $data the content
     */
    protected function write($file, array $data)
    {
        file_put_contents($file.'.tmp', json_encode($data));
        rename($file.'.tmp', $file);
    }

    /**
     * Delete the counters of the users without request for an hour, now and then.
     *
     * @param int $now the current time
     */
    protected function cleanup($now)
    {
        if (mt_rand(0, 99) !== 0) {
            return;
        }
        foreach (glob($this->dir.'user-*.json') ?: array() as $file) {
            if (filemtime($file) < $now - 3600) {
                @unlink($file);
            }
        }
    }
}
