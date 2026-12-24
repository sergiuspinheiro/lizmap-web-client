<?php

/**
 * Standard reason phrases of the HTTP status codes, for the responses of the
 * JSON services: the reason phrase never carries a message, which could
 * hold a line break or an internal detail.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\App;

class HttpStatus
{
    public const PHRASES = array(
        200 => 'OK',
        400 => 'Bad Request',
        401 => 'Unauthorized',
        403 => 'Forbidden',
        404 => 'Not Found',
        405 => 'Method Not Allowed',
        409 => 'Conflict',
        413 => 'Content Too Large',
        415 => 'Unsupported Media Type',
        422 => 'Unprocessable Content',
        429 => 'Too Many Requests',
        500 => 'Internal Server Error',
        501 => 'Not Implemented',
        502 => 'Bad Gateway',
        503 => 'Service Unavailable',
        504 => 'Gateway Timeout',
    );

    /**
     * @param int $code the HTTP status code
     *
     * @return string the reason phrase
     */
    public static function phrase($code)
    {
        $code = (int) $code;

        return self::PHRASES[$code] ?? ($code >= 500 ? 'Server Error' : ($code >= 400 ? 'Client Error' : 'OK'));
    }
}
