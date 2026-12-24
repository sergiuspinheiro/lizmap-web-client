<?php

/**
 * What applies here: the polygon layers of a map covering a place.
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
use Lizmap\App\ModulesConfig;
use Lizmap\App\SameOrigin;
use Lizmap\Request\OverlayRequest;
use Lizmap\Request\SiteInfo;

class siteinfoCtrl extends jController
{
    /** Maximum number of layers checked, the others are given as not checked */
    protected const MAX_LAYERS = 60;

    /** Maximum number of features by layer */
    protected const MAX_FEATURES = 20;

    /** Maximum number of checks of a user (or address) by hour */
    protected const MAX_CHECKS_PER_HOUR = 300;

    /**
     * The layers of the project covering a place.
     *
     * Parameters (POST): repository, project, lon and lat (EPSG:4326).
     *
     * @return jResponseJson
     */
    public function index()
    {
        /** @var jResponseJson $rep */
        $rep = $this->getResponse('json');
        $repository = (string) $this->param('repository');
        $projectKey = (string) $this->param('project');
        if (!(new ModulesConfig())->isEnabledFor('siteInfo', $repository, $projectKey, jAuth::isConnected())) {
            return $this->error($rep, 404, 'The page is not enabled');
        }
        if (!$this->request->isPostMethod()) {
            return $this->error($rep, 405, 'POST is required');
        }
        if (SameOrigin::isCrossSiteRequest($this->request)) {
            return $this->error($rep, 403, 'Cross-site request refused');
        }
        $project = null;
        if ($repository !== '' && $projectKey !== '') {
            try {
                $project = lizmap::getProject($repository.'~'.$projectKey);
            } catch (Exception $e) {
                $project = null;
            }
        }
        if (!$project || !$project->checkAcl() || $project->getBooleanOption('hideProject')) {
            return $this->error($rep, 404, 'Unknown project');
        }
        $point = SiteInfo::point($this->param('lon'), $this->param('lat'));
        if ($point === null) {
            return $this->error($rep, 400, 'Invalid place');
        }
        $login = jAuth::isConnected() ? jAuth::getUserSession()->login : null;
        $limit = (new RequestCounter(jApp::tempPath('siteinfocounters/')))->count(
            RequestCounter::userKey($login, (string) $this->request->getIP()),
            self::MAX_CHECKS_PER_HOUR,
            PHP_INT_MAX,
        );
        if ($limit !== null) {
            return $this->error($rep, 429, 'Too many requests, try again later');
        }

        $layers = SiteInfo::layers($project->getUpdatedConfig()->layers);
        session_write_close();
        // A point: no need to ask PostGIS for its area and extent
        list($lon, $lat) = $point['coordinates'];
        $area = array('geometry' => json_encode($point), 'area' => 0.0, 'extent' => array($lon, $lat, $lon, $lat));
        $results = array();
        foreach ($layers as $index => $layer) {
            $result = array('status' => 'skipped');
            $keys = array();
            if ($index < self::MAX_LAYERS) {
                try {
                    $request = new OverlayRequest($project, array(
                        'SERVICE' => 'WFS',
                        'VERSION' => '1.0.0',
                        'REQUEST' => 'GetFeature',
                        'TYPENAME' => $layer['typeName'],
                        'OUTPUTFORMAT' => 'GeoJSON',
                    ), lizmap::getServices());
                    $result = $request->intersect($area, self::MAX_FEATURES);
                    if ($result['status'] === 'ok') {
                        $layerConfig = $project->findLayerByName($layer['name']);
                        $keys = $project->getLayer($layerConfig->id)->getDbFieldsInfo()->primaryKeys;
                    }
                } catch (Throwable $e) {
                    // A layer in error does not hide the result of the others
                    jLog::logEx($e, 'error');
                    $result = array('status' => 'error');
                }
            }
            $results[] = SiteInfo::result($layer, $result, $keys);
        }
        $rep->data = array('layers' => $results);

        return $rep;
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
