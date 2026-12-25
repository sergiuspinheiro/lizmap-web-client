<?php

/**
 * Error of the isochrones service.
 *
 * The message is for the logs, the reason tells the user what happened.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      https://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\Routing;

class IsochroneException extends \Exception
{
    /** @var string */
    protected $reason;

    /**
     * @param string $reason  noroad, limit, busy, key, unreachable or error
     * @param string $message the message for the logs
     */
    public function __construct($reason, $message)
    {
        parent::__construct($message);
        $this->reason = $reason;
    }

    /**
     * @return string noroad, limit, busy, key, unreachable or error
     */
    public function getReason()
    {
        return $this->reason;
    }
}
