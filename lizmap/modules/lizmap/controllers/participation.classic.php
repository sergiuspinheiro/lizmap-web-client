<?php

/**
 * Service of the participations: receive the contributions and give the published ones.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

use Lizmap\Ai\RequestCounter;
use Lizmap\App\HttpStatus;
use Lizmap\App\SameOrigin;
use Lizmap\Participation\Contribution;
use Lizmap\Participation\ParticipationStore;

class participationCtrl extends jController
{
    /** Maximum number of contributions from an address by hour: many people can share the one of a school or a library */
    protected const MAX_BY_HOUR = 20;

    /** Maximum number of contributions by day, all the visitors together */
    protected const MAX_BY_DAY = 1000;

    /**
     * Receive a contribution, published only after the moderation.
     *
     * Parameters (POST): id (of the participation), lon, lat, category, text and read=1.
     *
     * @return jResponseJson the address where the author follows the contribution
     */
    public function contribute()
    {
        return $this->safely(function ($rep, $participation) {
            if (!$this->request->isPostMethod()) {
                return $this->error($rep, 405, 'POST is required');
            }
            if (SameOrigin::isCrossSiteRequest($this->request)) {
                return $this->error($rep, 403, 'Cross-site request refused');
            }
            if (Contribution::period($participation, date('Y-m-d')) !== 'open') {
                return $this->error($rep, 403, 'The participation is not open');
            }
            $values = Contribution::normalize($this->request->params, Contribution::categories($participation->categories));
            if ($values === null || $this->param('read') !== '1') {
                return $this->error($rep, 400, 'Invalid values');
            }
            $limit = (new RequestCounter(jApp::tempPath('participationcounters/')))->count(
                RequestCounter::userKey(null, (string) $this->request->getIP()),
                self::MAX_BY_HOUR,
                self::MAX_BY_DAY,
            );
            $token = $limit === null ? ParticipationStore::contribute($participation->id, $values) : null;
            if ($token === null) {
                return $this->error($rep, 429, 'Too many contributions, try again later');
            }
            $rep->data = array('url' => jUrl::getFull('view~participation:follow', array('token' => $token)));

            return $rep;
        });
    }

    /**
     * The contributions published, in GeoJSON. Parameter: id (of the participation).
     *
     * @return jResponseJson
     */
    public function published()
    {
        return $this->safely(static function ($rep, $participation) {
            $rep->data = Contribution::geojson(
                ParticipationStore::contributionDao()->findByStatus((int) $participation->id, Contribution::APPROVED),
                array(Contribution::class, 'published'),
            );

            return $rep;
        });
    }

    /**
     * Run an action on a participation the current user can see.
     *
     * @param callable $action receives the response and the participation
     *
     * @return jResponseJson
     */
    protected function safely(callable $action)
    {
        /** @var jResponseJson $rep */
        $rep = $this->getResponse('json');

        try {
            $participation = null;
            if (ParticipationStore::isEnabled()) {
                ParticipationStore::ensureInstalled();
                $participation = ParticipationStore::get($this->intParam('id'));
            }
            if (!$participation || !ParticipationStore::project($participation)
                || (!(int) $participation->published && !ParticipationStore::canManage())) {
                return $this->error($rep, 404, 'Unknown participation');
            }

            return $action($rep, $participation);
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
