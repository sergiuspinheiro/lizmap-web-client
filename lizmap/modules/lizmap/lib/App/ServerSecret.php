<?php

/**
 * A random secret of the server, created once, to derive identifiers which
 * must not reveal what they are made from (e.g. a login).
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\App;

class ServerSecret
{
    /** Name of the file, in var/config */
    public const FILE = 'lizmapSecret.ini.php';

    /**
     * @param null|string $path the file, by default var/config/lizmapSecret.ini.php
     *
     * @return string the secret, 64 hexadecimal characters
     */
    public static function get($path = null)
    {
        $path = $path ?? \jApp::varConfigPath(self::FILE);
        if (is_file($path)) {
            $data = parse_ini_file($path, false, INI_SCANNER_RAW);
            if (is_array($data) && preg_match('/^[0-9a-f]{64}$/', (string) ($data['secret'] ?? ''))) {
                return $data['secret'];
            }
        }
        $secret = bin2hex(random_bytes(32));
        $content = ";<?php die(''); ?>\n;for security reasons, don't remove or modify the first line\nsecret=".$secret."\n";
        // Created once: another request creating it at the same time keeps its own
        $temp = $path.'.'.bin2hex(random_bytes(4)).'.tmp';
        if (@file_put_contents($temp, $content) !== false) {
            @chmod($temp, 0640);
            if (!@link($temp, $path)) {
                // Already created by another request
                @unlink($temp);

                return self::get($path);
            }
            @unlink($temp);
        }

        return $secret;
    }

    /**
     * An identifier derived from a value, which does not reveal the value.
     *
     * @param string      $purpose what the identifier is for
     * @param string      $value   the value, e.g. a login
     * @param null|string $path    the file of the secret
     *
     * @return string
     */
    public static function identifier($purpose, $value, $path = null)
    {
        return hash_hmac('sha256', $purpose."\n".$value, self::get($path));
    }
}
