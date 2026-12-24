<?php

/**
 * Service of the page of the alerts by email.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

use Lizmap\Ai\RequestCounter;
use Lizmap\Alerts\AlertSender;
use Lizmap\Alerts\AlertStore;
use Lizmap\Alerts\Subscription;
use Lizmap\App\HttpStatus;
use Lizmap\App\SameOrigin;

class alertCtrl extends jController
{
    /** Maximum number of subscriptions asked from an address by hour: each one sends an email */
    protected const MAX_BY_HOUR = 10;

    /** Maximum number of subscriptions asked by day, all the visitors together */
    protected const MAX_BY_DAY = 500;

    /**
     * Ask for a subscription: an email is sent to confirm it.
     *
     * Parameters (POST): email, lon, lat, radius, sources and consent=1.
     *
     * @return jResponseJson the same answer when the address has too many
     *                       subscriptions, to tell nothing about it
     */
    public function subscribe()
    {
        /** @var jResponseJson $rep */
        $rep = $this->getResponse('json');

        try {
            if (!AlertStore::isEnabled()) {
                return $this->error($rep, 404, 'The page is not enabled');
            }
            AlertStore::ensureInstalled();
            if (!AlertStore::isOpen()) {
                return $this->error($rep, 404, 'The subscriptions are not open');
            }
            if (!$this->request->isPostMethod()) {
                return $this->error($rep, 405, 'POST is required');
            }
            if (SameOrigin::isCrossSiteRequest($this->request)) {
                return $this->error($rep, 403, 'Cross-site request refused');
            }
            $values = Subscription::normalize(
                $this->request->params,
                array_map(static fn ($source) => (int) $source->id, AlertStore::availableSources()),
            );
            if ($values === null || $this->param('consent') !== '1') {
                return $this->error($rep, 400, 'Invalid values');
            }
            $limit = (new RequestCounter(jApp::tempPath('alertcounters/')))->count(
                RequestCounter::userKey(null, (string) $this->request->getIP()),
                self::MAX_BY_HOUR,
                self::MAX_BY_DAY,
            );
            if ($limit !== null) {
                return $this->error($rep, 429, 'Too many requests, try again later');
            }
            $subscription = AlertStore::subscribe($values);
            if ($subscription && !AlertSender::sendConfirmation($subscription)) {
                AlertStore::unsubscribe($subscription->token);

                return $this->error($rep, 500, 'The email was not sent');
            }
            $rep->data = array('sent' => true);

            return $rep;
        } catch (Throwable $e) {
            jLog::logEx($e, 'error');

            return $this->error($rep, 500, 'Server error');
        }
    }

    /**
     * @param jResponseJson $rep
     * @param int           $code
     * @param string        $message
     *
     * @return jResponseJson
     */
    protected function error($rep, $code, $message)
    {
        $rep->setHttpStatus($code, HttpStatus::phrase($code));
        $rep->data = array('error' => $message);

        return $rep;
    }
}
