<?php

/**
 * Location plan with the constraints: the print layouts of the project at a
 * fixed scale, centered on a parcel, and the report of what applies to it, in
 * one numbered PDF.
 *
 * The browser asks for each step, so that the user sees the progress and no
 * request is long: start(), sheet() for each sheet, then document().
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
use Lizmap\LocationPlan\LayerReport;
use Lizmap\LocationPlan\PlanDocument;
use Lizmap\LocationPlan\PlanSheet;
use Lizmap\LocationPlan\PlanStore;
use Lizmap\Project\Project;
use Lizmap\Request\OverlayRequest;
use Lizmap\Request\PlaceSearchRequest;
use Lizmap\Request\SiteInfo;
use Lizmap\Request\WMSRequest;

class locationplanCtrl extends jController
{
    /** Maximum number of layers checked, the others are given as not checked */
    protected const MAX_LAYERS = 60;

    /** Maximum number of features by layer */
    protected const MAX_FEATURES = 50;

    /** Maximum number of documents of a user (or address) by hour */
    protected const MAX_DOCUMENTS_PER_HOUR = 30;

    /** Maximum number of documents by day, all the anonymous users together */
    protected const MAX_DOCUMENTS_PER_DAY = 500;

    /** Maximum length of the name of the applicant and of the purpose */
    protected const MAX_TEXT = 150;

    /**
     * Check what applies to a parcel and give a number to its document.
     *
     * Parameters (POST): repository, project, geometry (GeoJSON point or polygon
     * in EPSG:4326), applicant and purpose.
     *
     * For an administrator, test=1 gives a document marked as a test, without
     * number nor line in the register. The parcel is then optional, and the
     * parameters sheets, parcels, organisation and notice replace what is saved.
     *
     * @return jResponseJson
     */
    public function start()
    {
        /** @var jResponseJson $rep */
        $rep = $this->getResponse('json');
        $project = $this->requestProject();
        if (is_array($project)) {
            return $this->error($rep, $project['error'][0], $project['error'][1]);
        }
        $isTest = $this->isTest();
        $projectConfig = $project->getUpdatedConfig();
        $config = (new ModulesConfig())->locationPlanConfig($project->getRepositoryKey().'/'.$project->getKey());
        if ($isTest) {
            $config = array(
                'sheets' => (string) $this->param('sheets', $config['sheets']),
                'parcels' => (string) $this->param('parcels', $config['parcels']) ?: $config['parcels'],
                'organisation' => $this->text('organisation', 200),
                'notice' => $this->text('notice', 1500),
            ) + $config;
        }
        $sheets = PlanSheet::fromTemplates($projectConfig->printTemplates ?? array(), $config['sheets']);
        if (!$sheets) {
            return $this->error($rep, 404, 'The project has no layout for the location plans');
        }
        $geometry = json_decode((string) $this->param('geometry'), true);
        if ($isTest && $geometry === null) {
            $geometry = $this->testPlace($project, $config['parcels']);
            if (!$geometry) {
                return $this->error($rep, 400, 'The project has no feature to try the plan', 'place');
            }
        }
        if (!is_array($geometry) || !in_array($geometry['type'] ?? null, array('Point', 'Polygon', 'MultiPolygon'), true)
            || !is_array($geometry['coordinates'] ?? null)
            || OverlayRequest::countPositions(array($geometry)) > OverlayRequest::MAX_POSITIONS) {
            return $this->error($rep, 400, 'Invalid geometry', 'geometry');
        }
        $login = jAuth::isConnected() ? jAuth::getUserSession()->login : null;
        if (RequestCounter::countCurrentUser('locationplancounters', self::MAX_DOCUMENTS_PER_HOUR, self::MAX_DOCUMENTS_PER_DAY) !== null) {
            return $this->error($rep, 429, 'Too many documents, try again later', 'limit');
        }
        $owner = session_id();
        session_write_close();

        // The layer of the parcels locates the parcel, it is not a constraint
        $layers = array_values(array_filter(SiteInfo::layers($projectConfig->layers), static function ($layer) use ($config) {
            return $layer['name'] !== $config['parcels'];
        }));
        $connection = $this->connection($project, array_merge(array($config['parcels']), array_column($layers, 'name')));
        if (!$connection) {
            return $this->error($rep, 400, 'The project has no PostgreSQL layer to check');
        }

        try {
            if ($geometry['type'] === 'Point') {
                $geometry = $this->parcel($project, $config['parcels'], $geometry) ?? $geometry;
            }
            $area = OverlayRequest::area($connection, array($geometry), 0);
        } catch (Exception $e) {
            jLog::logEx($e, 'error');
            $area = null;
        }
        if ($area === null) {
            return $this->error($rep, 400, 'Invalid geometry', 'geometry');
        }

        try {
            $inCrs = OverlayRequest::areaInCrs($connection, $area['geometry'], (int) substr($config['crs'], 5));
        } catch (Exception $e) {
            jLog::logEx($e, 'error');

            return $this->error($rep, 500, 'The coordinate system of the location plans is not valid');
        }
        if (!array_product(array_map('is_finite', $inCrs['extent']))) {
            return $this->error($rep, 400, 'The place is outside of the coordinate system of the plans', 'geometry');
        }
        $planSheets = array();
        foreach ($sheets as $sheet) {
            $scale = $sheet->scale($inCrs['extent']);
            if ($scale === null) {
                return $this->error($rep, 422, 'The parcel is too large', 'large');
            }
            $planSheets[] = array(
                'layout' => $sheet->layout(),
                'title' => $sheet->title(),
                'scale' => $scale,
                'fixed' => $sheet->isLayoutScale($scale),
            );
        }

        $plan = array(
            'repository' => $project->getRepositoryKey(),
            'project' => $project->getKey(),
            'login' => (string) $login,
            'date' => date(jLocale::get('view~locationplan.date.format')),
            'organisation' => $config['organisation'] ?: (string) lizmap::getServices()->appName,
            'notice' => $config['notice'],
            'test' => $isTest,
            'verifyUrl' => $isTest ? '' : jUrl::getFull('view~locationplan:verify'),
            'choice' => $config['sheets'],
            'map' => strip_tags($project->getTitle()),
            'applicant' => $this->text('applicant'),
            'purpose' => $this->text('purpose'),
            'crs' => $config['crs'],
            'wkt' => $inCrs['wkt'],
            'extent' => $inCrs['extent'],
            'center' => array(($inCrs['extent'][0] + $inCrs['extent'][2]) / 2, ($inCrs['extent'][1] + $inCrs['extent'][3]) / 2),
            'area' => round($area['area'], 2),
            'sheets' => $planSheets,
            'layers' => $this->check($project, $layers, $area),
        );

        try {
            $created = $this->store()->create($owner, $plan, $isTest ? jLocale::get('view~locationplan.test') : null);
        } catch (RuntimeException $e) {
            jLog::logEx($e, 'error');

            return $this->error($rep, 500, 'The document cannot be saved');
        }
        $rep->data = $created + array(
            'geometry' => json_decode($area['geometry'], true),
            'sheets' => $planSheets,
            'layers' => array_map(static function ($layer) {
                return array('title' => $layer['title'], 'status' => $layer['status'], 'percent' => $layer['percent']);
            }, $plan['layers']),
        );

        return $rep;
    }

    /**
     * Print a sheet of a document.
     *
     * Parameters (POST): repository, project, id and sheet (index).
     *
     * @return jResponseJson
     */
    public function sheet()
    {
        /** @var jResponseJson $rep */
        $rep = $this->getResponse('json');
        $project = $this->requestProject();
        if (is_array($project)) {
            return $this->error($rep, $project['error'][0], $project['error'][1]);
        }
        $id = (string) $this->param('id');
        $store = $this->store();
        $plan = $this->plan($store, $project, $id);
        $index = (int) $this->param('sheet', -1);
        if (!$plan || !isset($plan['sheets'][$index])) {
            return $this->error($rep, 404, 'Unknown document', 'expired');
        }
        $path = $store->sheetPath($id, $index);
        if (is_file($path)) {
            $rep->data = array('printed' => true);

            return $rep;
        }
        // The layout must still be one of the layouts of the user
        $sheet = null;
        foreach (PlanSheet::fromTemplates($project->getUpdatedConfig()->printTemplates ?? array(), $plan['choice'] ?? '') as $candidate) {
            if ($candidate->layout() === $plan['sheets'][$index]['layout']) {
                $sheet = $candidate;
            }
        }
        if (!$sheet) {
            return $this->error($rep, 404, 'Unknown layout', 'sheet');
        }
        session_write_close();
        set_time_limit(300);

        $scale = $plan['sheets'][$index]['scale'];
        $separator = jLocale::get('view~locationplan.decimal.separator');
        $parameters = $sheet->printParameters($plan['extent'], $plan['wkt'], $scale, $plan['crs'], array(
            'titulo' => $plan['sheets'][$index]['title'],
            'numero' => !empty($plan['test']) ? $plan['number'] : jLocale::get('view~locationplan.label.number', $plan['number']),
            'data' => $plan['date'],
            'mapa' => $plan['map'],
            'entidade' => $plan['organisation'],
            'escala' => jLocale::get('view~locationplan.label.scale', $scale),
            'area' => $plan['area'] > 0
                ? jLocale::get('view~locationplan.label.area', number_format($plan['area'], 0, $separator, "\u{a0}")) : '',
            'requerente' => $plan['applicant'] !== '' ? jLocale::get('view~locationplan.label.applicant', $plan['applicant']) : '',
            'finalidade' => $plan['purpose'] !== '' ? jLocale::get('view~locationplan.label.purpose', $plan['purpose']) : '',
            'nota' => ($plan['notice'] ?? '') ?: jLocale::get('view~locationplan.warning'),
        ));
        $result = (new WMSRequest($project, $parameters, lizmap::getServices()))->process();
        $content = (string) $result->data;
        if ((int) $result->code !== 200 || strncmp($content, '%PDF', 4) !== 0) {
            jLog::log('Location plan: QGIS Server did not print the layout '.$sheet->layout().' (HTTP '.$result->code.'): '
                .mb_substr(strip_tags($content), 0, 500), 'lizmapadmin');

            return $this->error($rep, 502, 'The sheet cannot be printed', 'sheet');
        }

        try {
            $store->save($path, $content);
        } catch (RuntimeException $e) {
            jLog::logEx($e, 'error');

            return $this->error($rep, 500, 'The sheet cannot be saved');
        }
        $rep->data = array('printed' => true);

        return $rep;
    }

    /**
     * The document: the sheets and the report, in PDF.
     *
     * Parameters (POST): repository, project and id.
     *
     * @return jResponseBinary|jResponseJson
     */
    public function document()
    {
        /** @var jResponseJson $rep */
        $rep = $this->getResponse('json');
        $project = $this->requestProject();
        if (is_array($project)) {
            return $this->error($rep, $project['error'][0], $project['error'][1]);
        }
        $id = (string) $this->param('id');
        $store = $this->store();
        $plan = $this->plan($store, $project, $id);
        if (!$plan) {
            return $this->error($rep, 404, 'Unknown document', 'expired');
        }
        $files = array();
        foreach (array_keys($plan['sheets']) as $index) {
            $files[] = $store->sheetPath($id, $index);
        }
        if (array_filter($files, 'is_file') !== $files) {
            return $this->error($rep, 409, 'Some sheets are not printed');
        }
        session_write_close();
        set_time_limit(120);

        try {
            $path = $store->document($id, !empty($plan['test']) ? null : array(
                'number' => $plan['number'],
                'date' => date('c'),
                'repository' => $plan['repository'],
                'project' => $plan['project'],
                'user' => $plan['login'],
                'crs' => $plan['crs'],
                'x' => round($plan['center'][0], 2),
                'y' => round($plan['center'][1], 2),
                'area_m2' => $plan['area'],
                'sheets' => count($plan['sheets']),
            ), static function () use ($plan, $files) {
                return (new PlanDocument($plan, static function ($key, array $values) {
                    return jLocale::get('view~locationplan.'.$key, $values);
                }))->make($files);
            });
        } catch (Exception $e) {
            jLog::logEx($e, 'error');

            return $this->error($rep, 500, 'The document cannot be made');
        }

        /** @var jResponseBinary $binary */
        $binary = $this->getResponse('binary');
        $binary->mimeType = 'application/pdf';
        $binary->outputFileName = 'planta-localizacao-'.str_replace('/', '-', $plan['number']).'.pdf';
        $binary->doDownload = true;
        $binary->fileName = $path;
        $binary->addHttpHeader('Cache-Control', 'no-store');

        return $binary;
    }

    /**
     * What applies to the area, layer by layer.
     *
     * @param Project $project
     * @param array   $layers  the layers, from SiteInfo::layers()
     * @param array   $area    the area, from OverlayRequest::area()
     *
     * @return list<array> the results of LayerReport::make()
     */
    protected function check($project, array $layers, array $area): array
    {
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

                        /** @var qgisVectorLayer $qgisLayer */
                        $qgisLayer = $project->getLayer($layerConfig->id);
                        $keys = $qgisLayer->getDbFieldsInfo()->primaryKeys;
                    }
                } catch (Throwable $e) {
                    // A layer in error does not hide the result of the others
                    jLog::logEx($e, 'error');
                    $result = array('status' => 'error');
                }
            }
            $results[] = LayerReport::make($layer, $result, $keys, $area['area']);
        }

        return $results;
    }

    /**
     * The whole parcel under a point.
     *
     * @param Project $project
     * @param string  $name    the name of the layer of the parcels
     * @param array   $point   a GeoJSON point
     *
     * @return null|array the parcel in GeoJSON, null when there is none
     */
    protected function parcel($project, $name, array $point)
    {
        $layer = $name !== '' ? $project->findLayerByName($name) : null;
        if (!$layer) {
            return null;
        }
        $result = (new OverlayRequest($project, array(
            'SERVICE' => 'WFS',
            'VERSION' => '1.0.0',
            'REQUEST' => 'GetFeature',
            'TYPENAME' => str_replace(' ', '_', empty($layer->shortname) ? $layer->name : $layer->shortname),
            'OUTPUTFORMAT' => 'GeoJSON',
        ), lizmap::getServices()))->neighbours(array($point), 0, true, 1);

        return in_array($result['origin']['type'] ?? '', array('Polygon', 'MultiPolygon'), true) ? $result['origin'] : null;
    }

    /**
     * Is it a test asked by an administrator.
     */
    protected function isTest(): bool
    {
        return (string) $this->param('test') === '1' && jAcl2::check('lizmap.admin.services.update');
    }

    /**
     * A place to try the plan: the first parcel, or the first feature of a layer of the report.
     *
     * @param Project $project
     * @param string  $parcels the name of the layer of the parcels
     *
     * @return null|array GeoJSON point
     */
    protected function testPlace($project, $parcels)
    {
        foreach (array_merge(array($parcels), array_column(SiteInfo::layers($project->getUpdatedConfig()->layers), 'name')) as $name) {
            try {
                $request = PlaceSearchRequest::ofLayer($project, $name);
                $point = $request ? $request->firstPoint() : null;
            } catch (Exception $e) {
                jLog::logEx($e, 'error');
                $point = null;
            }
            if ($point) {
                return $point;
            }
        }

        return null;
    }

    /**
     * The connection of the first PostgreSQL layer: PostGIS computes the areas.
     *
     * @param Project      $project
     * @param list<string> $names   names of layers
     *
     * @return null|jDbConnection
     */
    protected function connection($project, array $names)
    {
        foreach (array_filter($names) as $name) {
            $layerConfig = $project->findLayerByName($name);
            $layer = $layerConfig ? $project->getLayer($layerConfig->id) : null;
            if ($layer instanceof qgisVectorLayer && $layer->getProvider() === 'postgres') {
                return $layer->getDatasourceConnection();
            }
        }

        return null;
    }

    /**
     * The plan of the request, if it belongs to the user and to the project.
     *
     * @param PlanStore $store
     * @param Project   $project
     * @param string    $id
     *
     * @return null|array
     */
    protected function plan($store, $project, $id)
    {
        $plan = $store->read($id, (string) session_id());

        return $plan && $plan['repository'] === $project->getRepositoryKey() && $plan['project'] === $project->getKey() ? $plan : null;
    }

    protected function store(): PlanStore
    {
        return PlanStore::ofSite();
    }

    /**
     * A short text typed by the user, on one line.
     *
     * @param string $name   the name of the parameter
     * @param int    $length its maximum length
     */
    protected function text($name, $length = self::MAX_TEXT): string
    {
        $text = (string) $this->param($name, '');
        if (!mb_check_encoding($text, 'UTF-8')) {
            return '';
        }

        return mb_substr(trim((string) preg_replace('/[\s\p{C}]+/u', ' ', $text)), 0, $length);
    }

    /**
     * The project of the request, after the checks: module enabled, POST
     * method, same origin and access to the project.
     *
     * @return array|Project the project, or error: [HTTP code, message]
     */
    protected function requestProject()
    {
        $repository = (string) $this->param('repository');
        $projectKey = (string) $this->param('project');
        // A test is done before the module is enabled or given to the map
        if (!$this->isTest() && !(new ModulesConfig())->isEnabledFor('locationPlan', $repository, $projectKey, jAuth::isConnected())) {
            return array('error' => array(404, 'The location plan is not enabled'));
        }
        if (!$this->request->isPostMethod()) {
            return array('error' => array(405, 'POST is required'));
        }
        if (SameOrigin::isCrossSiteRequest($this->request)) {
            return array('error' => array(403, 'Cross-site request refused'));
        }
        $project = null;
        if ($repository !== '' && $projectKey !== '') {
            try {
                $project = lizmap::getProject($repository.'~'.$projectKey);
            } catch (Exception $e) {
                $project = null;
            }
        }
        if (!$project || !$project->checkAcl()) {
            return array('error' => array(404, 'Unknown project'));
        }

        return $project;
    }

    /**
     * @param jResponseJson $rep
     * @param int           $code
     * @param string        $message
     * @param string        $reason  the reason, for the message shown to the user
     *
     * @return jResponseJson
     */
    protected function error($rep, $code, $message, $reason = '')
    {
        $rep->setHttpStatus($code, HttpStatus::phrase($code));
        $rep->data = array('error' => $message, 'reason' => $reason);

        return $rep;
    }
}
