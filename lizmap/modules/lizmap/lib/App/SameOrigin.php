<?php

/**
 * Protection of the JSON services against cross-site requests (CSRF): a
 * request changing data is refused when the browser says it comes from
 * another site, with the Sec-Fetch-Site or the Origin header.
 *
 * Browsers send one of them with every POST request, a page of another site
 * cannot remove them, and clients which are not browsers send none.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\App;

class SameOrigin
{
    /**
     * Does the request come from another site.
     *
     * @param null|string $origin    the Origin header
     * @param null|string $fetchSite the Sec-Fetch-Site header
     * @param string      $host      the host of the request (Host header), with its port if any
     *
     * @return bool
     */
    public static function isCrossSite($origin, $fetchSite, $host)
    {
        $fetchSite = strtolower(trim((string) $fetchSite));
        if ($fetchSite !== '') {
            // same-site is another host of the same domain: refused too
            return !in_array($fetchSite, array('same-origin', 'none'), true);
        }
        $origin = trim((string) $origin);
        if ($origin === '') {
            return false;
        }
        if ($origin === 'null') {
            return true;
        }
        $parts = parse_url($origin);
        if (!is_array($parts) || !isset($parts['host'])) {
            return true;
        }
        $originHost = strtolower($parts['host']);
        $requestHost = strtolower(trim((string) $host));
        // The port may be changed by a reverse proxy: the host names are compared
        $requestName = preg_replace('/:\d+$/', '', $requestHost);

        return $originHost !== $requestName && $originHost !== trim($requestName, '[]');
    }

    /**
     * Does the current request come from another site.
     *
     * @param \jRequest $request the request
     *
     * @return bool
     */
    public static function isCrossSiteRequest($request)
    {
        return self::isCrossSite(
            $request->header('Origin'),
            $request->header('Sec-Fetch-Site'),
            trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_HOST'] ?? ($_SERVER['HTTP_HOST'] ?? '')))[0]),
        );
    }
}
