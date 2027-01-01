<?php

/**
 * Overlay analysis: the features of the layers of a map intersecting an area
 * drawn by the user, with the area and the share of the area they cover, and
 * their analysis by the AI assistant with the documents linked to them.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

use Lizmap\Ai\Assistant;
use Lizmap\Ai\AssistantException;
use Lizmap\Ai\AssistantJobs;
use Lizmap\Ai\FeatureSample;
use Lizmap\Ai\RequestCounter;
use Lizmap\App\ModulesConfig;
use Lizmap\Documents\DocumentContext;
use Lizmap\Documents\DocumentStore;
use Lizmap\Import\OgrConverter;
use Lizmap\Request\OverlayRequest;
use Lizmap\Routing\IsochroneException;
use Lizmap\Routing\IsochroneService;

class overlayCtrl extends jController
{
    /** Maximum number of layers of an analysis */
    protected const MAX_LAYERS = 60;

    /** Maximum number of features by layer */
    protected const MAX_FEATURES = 500;

    /** Maximum buffer, in meters */
    protected const MAX_BUFFER = 5000;

    /** Maximum number of analyses of a user by hour */
    protected const MAX_ANALYSES_PER_HOUR = 120;

    /** Maximum number of analyses by day, all the anonymous users together */
    protected const MAX_ANALYSES_PER_DAY = 3000;

    /** Maximum number of features of a list of neighbours */
    protected const MAX_NEIGHBOURS = 2000;

    /** Maximum number of areas reached computed for a user (or address) by hour */
    protected const MAX_ISOCHRONES_PER_HOUR = 60;

    /** Maximum number of computations of the areas reached by day, all the anonymous users together */
    protected const MAX_ISOCHRONES_PER_DAY = 500;

    /** Maximum number of exports by user (or address) and hour */
    protected const MAX_EXPORTS_PER_HOUR = 60;

    /** Maximum number of exports by day, all the anonymous users together */
    protected const MAX_EXPORTS_PER_DAY = 1000;

    /** Maximum size of the results sent to be exported, in bytes */
    protected const MAX_EXPORT_SIZE = 30000000;

    /**
     * The features of the layers intersecting the area.
     *
     * Parameters (POST): repository, project, geometries (JSON list of GeoJSON
     * geometries in EPSG:4326), buffer (meters), layers (JSON list of layer names).
     *
     * @return jResponseJson
     */
    public function analyse()
    {
        /** @var jResponseJson $rep */
        $rep = $this->getResponse('json');
        $overlay = $this->overlay();
        if (isset($overlay['error'])) {
            return $this->error($rep, $overlay['error'][0], $overlay['error'][1]);
        }
        $rep->data = $overlay;

        return $rep;
    }

    /**
     * The features of a layer near a place: the neighbours of a parcel.
     *
     * Parameters (POST): repository, project, geometries (JSON list of GeoJSON
     * geometries in EPSG:4326), distance (meters), layer (layer name) and
     * whole (1 to measure from the whole parcel under the geometries).
     *
     * @return jResponseJson
     */
    public function neighbours()
    {
        /** @var jResponseJson $rep */
        $rep = $this->getResponse('json');
        $project = $this->requestProject();
        if (is_array($project)) {
            return $this->error($rep, $project['error'][0], $project['error'][1]);
        }
        if (!(new ModulesConfig())->isEnabledFor('neighbours', $project->getRepositoryKey(), $project->getKey(), jAuth::isConnected())) {
            return $this->error($rep, 404, 'The list of neighbours is not enabled');
        }
        $distance = $this->param('distance', '');
        if (!is_numeric($distance) || $distance < 0 || $distance > self::MAX_BUFFER) {
            return $this->error($rep, 400, 'The distance must be between 0 and '.self::MAX_BUFFER.' m');
        }
        $layer = $project->findLayerByName((string) $this->param('layer'));
        if (!$layer) {
            return $this->error($rep, 400, 'Unknown layer');
        }
        $geometries = $this->requestGeometries();
        if (isset($geometries['error'])) {
            return $this->error($rep, $geometries['error'][0], $geometries['error'][1]);
        }

        // Release the PHP session lock during the query
        session_write_close();
        $request = new OverlayRequest($project, array(
            'SERVICE' => 'WFS',
            'VERSION' => '1.0.0',
            'REQUEST' => 'GetFeature',
            'TYPENAME' => str_replace(' ', '_', empty($layer->shortname) ? $layer->name : $layer->shortname),
            'OUTPUTFORMAT' => 'GeoJSON',
        ), lizmap::getServices());

        try {
            $result = $request->neighbours($geometries, (float) $distance, $this->param('whole') === '1', self::MAX_NEIGHBOURS);
        } catch (\Exception $e) {
            jLog::logEx($e, 'error');
            $result = array('status' => 'error');
        }
        if ($result['status'] === 'ok') {
            // The list can have the names of the owners: who read it, and when
            jEvent::notify('LizLogItem', array(
                'key' => 'neighbours',
                'content' => 'layer='.$layer->name.', distance='.(float) $distance.' m, results='.count($result['features'] ?? array()),
                'repository' => $project->getRepositoryKey(),
                'project' => $project->getKey(),
            ));
        }
        $rep->data = $result + array(
            'map' => $project->getTitle(),
            'title' => $layer->title ?? $layer->name,
            'distance' => (float) $distance,
        );

        return $rep;
    }

    /**
     * The areas reached from a place, computed by the routing service.
     *
     * Parameters (POST): repository, project, lon and lat (EPSG:4326), mode (walk,
     * bicycle or car) and minutes (up to 4 numbers separated by commas).
     *
     * @return jResponseJson
     */
    public function isochrones()
    {
        /** @var jResponseJson $rep */
        $rep = $this->getResponse('json');
        $project = $this->requestProject();
        if (is_array($project)) {
            return $this->error($rep, $project['error'][0], $project['error'][1]);
        }
        $config = new ModulesConfig();
        $service = new IsochroneService($config->isochronesConfig());
        if (!$config->isEnabledFor('isochrones', $project->getRepositoryKey(), $project->getKey(), jAuth::isConnected()) || !$service->isConfigured()) {
            return $this->error($rep, 404, 'The areas reached are not enabled');
        }
        $lon = $this->param('lon');
        $lat = $this->param('lat');
        if (!is_numeric($lon) || !is_numeric($lat) || abs((float) $lon) > 180 || abs((float) $lat) > 90) {
            return $this->error($rep, 400, 'Invalid place');
        }
        $mode = (string) $this->param('mode');
        if (!array_key_exists($mode, IsochroneService::MODES)) {
            return $this->error($rep, 400, 'Unknown mode');
        }
        $minutes = IsochroneService::parseMinutes($this->param('minutes'));
        if ($minutes === null) {
            return $this->error($rep, 400, 'Give 1 to '.IsochroneService::MAX_AREAS.' numbers of minutes, up to '.IsochroneService::MAX_MINUTES);
        }
        if (RequestCounter::countCurrentUser('isochronecounters', self::MAX_ISOCHRONES_PER_HOUR, self::MAX_ISOCHRONES_PER_DAY) !== null) {
            $this->error($rep, 429, 'Too many requests, try again later');
            $rep->data['reason'] = 'busy';

            return $rep;
        }

        // Release the PHP session lock during the computation
        session_write_close();

        try {
            $rep->data = array(
                'areas' => $service->areas((float) $lon, (float) $lat, $mode, $minutes),
                'attribution' => $service->attribution(),
            );
        } catch (IsochroneException $e) {
            // The detail (address of the service) is only in the log
            jLog::log('Areas reached: '.$e->getMessage(), 'lizmapadmin');
            $this->error($rep, $e->getReason() === 'noroad' || $e->getReason() === 'limit' ? 422 : 502, 'The areas cannot be computed');
            $rep->data['reason'] = $e->getReason();
        }

        return $rep;
    }

    /**
     * The analysis of the area by the AI assistant.
     *
     * Parameters (POST): the ones of analyse(), and q (question).
     *
     * @return jResponseJson
     */
    public function assistant()
    {
        /** @var jResponseJson $rep */
        $rep = $this->getResponse('json');
        $config = new ModulesConfig();
        $assistant = new Assistant($config->aiConfig());
        if (!$assistant->isEnabled()) {
            return $this->error($rep, 404, 'The AI assistant is not enabled');
        }
        if (!$assistant->isAllowed(jAuth::isConnected())) {
            return $this->error($rep, 401, 'User is not connected');
        }
        if (!$config->isEnabledFor('aiAssistant', (string) $this->param('repository'), (string) $this->param('project'), jAuth::isConnected())) {
            return $this->error($rep, 403, 'The AI assistant is not available to this user');
        }
        if (!$assistant->canSendFeatures()) {
            return $this->error($rep, 403, 'The features cannot be sent to the AI assistant');
        }
        $question = trim((string) $this->param('q', ''));
        if (mb_strlen($question) > 500) {
            return $this->error($rep, 400, 'The question must have at most 500 characters');
        }
        if (!$this->request->isPostMethod()) {
            return $this->error($rep, 405, 'POST is required');
        }
        if (\Lizmap\App\SameOrigin::isCrossSiteRequest($this->request)) {
            return $this->error($rep, 403, 'Cross-site request refused');
        }
        // Refused before counting the request: the user can try again in a moment
        $jobs = new AssistantJobs(jApp::tempPath('aijobs/'));
        $owner = session_id();
        if ($error = $this->queueError($jobs->refusal($owner, $config->simultaneousRequests()))) {
            return $this->error($rep, $error[0], $error[1]);
        }
        if ($error = RequestCounter::checkCurrentUser()) {
            return $this->error($rep, $error[0], $error[1]);
        }
        // A local model without GPU can take minutes to answer
        set_time_limit(330);

        $overlay = $this->overlay();
        if (isset($overlay['error'])) {
            return $this->error($rep, $overlay['error'][0], $overlay['error'][1]);
        }
        $repository = (string) $this->param('repository');
        $projectKey = (string) $this->param('project');

        // The documents linked to the intersected layers, for the values of their features
        $store = new DocumentStore(jApp::varPath('documents/'));
        $withDocuments = $config->isEnabledFor('documents', $repository, $projectKey, jAuth::isConnected());
        $linked = array();
        foreach ($overlay['layers'] as $layer) {
            if ($withDocuments && $layer['features'] && $store->linksOf($repository, $projectKey, $layer['name'])) {
                $linked[] = $layer;
            }
        }
        $budget = $assistant->areaBudget();
        $intersected = array_values(array_filter($overlay['layers'], static function ($layer) {
            return count($layer['features']) > 0;
        }));

        $layers = array();
        foreach ($overlay['layers'] as $layer) {
            if ($layer['status'] !== 'ok') {
                continue;
            }
            $sample = new FeatureSample($question, $assistant->maxRows(), (int) max(600, $budget['features'] / max(1, count($intersected))));
            foreach ($layer['features'] as $feature) {
                $sample->add(array('properties' => self::featureRow($layer, $feature)));
            }
            $table = $sample->toArray();
            $layers[] = array(
                'title' => $layer['title'],
                'table' => $table['table'],
                'rows' => $table['rows'],
                'count' => count($layer['features']),
                'truncated' => $layer['truncated'],
            );
        }

        $documents = array('text' => '', 'sources' => array());
        if ($linked) {
            $context = new DocumentContext($store);
            $length = (int) ($budget['documents'] / count($linked));
            $texts = array();
            foreach ($linked as $layer) {
                $rows = array_map(static function ($feature) {
                    return $feature['properties'];
                }, $layer['features']);
                $result = $context->forLayer($repository, $projectKey, $layer['name'], $question, $rows, $length);
                if ($result['text'] !== '') {
                    $texts[] = $result['text'];
                    $documents['sources'] = array_merge($documents['sources'], $result['sources']);
                }
            }
            $documents['text'] = implode("\n\n", $texts);
        }

        // A place in the queue of the assistant, taken under a lock
        list($id, $refusal) = $jobs->createIfAllowed($owner, $config->simultaneousRequests());
        if ($error = $this->queueError($refusal)) {
            return $this->error($rep, $error[0], $error[1]);
        }
        // The answer can take minutes: release the PHP session lock
        session_write_close();
        $language = jLocale::getCurrentLocale();
        // The detail of the errors only for the administrators
        $detailed = jAcl2::check('lizmap.admin.services.view');
        $run = static function () use ($assistant, $overlay, $layers, $question, $language, $documents, $detailed) {
            $start = microtime(true);

            try {
                $data = $assistant->analyseArea(
                    array('area' => $overlay['area']['area'], 'buffer' => $overlay['buffer'], 'map' => $overlay['map']),
                    $layers,
                    $question,
                    $language,
                    $documents['text'],
                );
                $data['documents'] = $documents['sources'];
                // Articles cited without a document sent: invented, or asked by the data
                $data['unsupported'] = $documents['sources'] ? Assistant::unsupportedArticles($data, $documents['sources']) : array();
                jLog::log(sprintf(
                    'AI assistant overlay analysis: %d layers, %d characters of features and %d of documents, answer in %.1f s (%s)',
                    count($layers),
                    array_sum(array_map(static function ($layer) {
                        return mb_strlen($layer['table']);
                    }, $layers)),
                    mb_strlen($documents['text']),
                    microtime(true) - $start,
                    $assistant->lastAnswerInfo(),
                ), 'lizmapadmin');

                return $data;
            } catch (AssistantException $e) {
                jLog::log(sprintf('AI assistant overlay analysis failed after %.1f s: %s', microtime(true) - $start, $e->getMessage()), 'lizmapadmin');

                return array(
                    'error' => Assistant::publicMessage($e->getMessage(), $detailed),
                    'code' => $e->getCode() >= 400 ? $e->getCode() : 502,
                    'reason' => Assistant::errorReason($e->getMessage(), $e->getCode()),
                );
            }
        };

        // In the background: a proxy or the web server would cut a long request
        if ($this->param('async') && $owner !== '') {
            $work = static function () use ($jobs, $id, $run, $detailed) {
                try {
                    $jobs->finish($id, $run());
                } catch (\Throwable $e) {
                    jLog::logEx($e, 'error');
                    $jobs->finish($id, array('error' => Assistant::publicMessage($e->getMessage(), $detailed), 'code' => 500, 'reason' => 'error'));
                }
            };
            if (AssistantJobs::canRunInBackground()) {
                // PHP-FPM: send the response with the job id, then compute the answer
                register_shutdown_function(static function () use ($work) {
                    ignore_user_abort(true);
                    set_time_limit(330);
                    fastcgi_finish_request();
                    $work();
                });
                $rep->data = array('job' => $id);

                return $rep;
            }
            // Apache mod_php: send the response and close the connection, then compute the answer
            AssistantJobs::sendAndClose(json_encode(array('job' => $id)));
            $work();

            exit(0);
        }

        $data = $run();
        // The place in the queue is free again
        $jobs->finish($id, isset($data['error']) ? array('error' => $data['error'], 'code' => $data['code'], 'reason' => $data['reason']) : array());
        if (isset($data['error'])) {
            $this->error($rep, $data['code'], $data['error']);
            $rep->data['reason'] = $data['reason'];
        } else {
            $rep->data = $data;
        }

        return $rep;
    }

    /**
     * The state of an analysis computed in the background, and its answer when ready.
     *
     * Parameter: id (the job id given by assistant()).
     *
     * @return jResponseJson
     */
    public function job()
    {
        /** @var jResponseJson $rep */
        $rep = $this->getResponse('json');
        $owner = session_id();
        session_write_close();
        $job = $owner !== '' ? (new AssistantJobs(jApp::tempPath('aijobs/')))->read((string) $this->param('id'), $owner) : null;
        if ($job === null) {
            return $this->error($rep, 404, 'Unknown analysis');
        }
        if ($job['state'] === 'running') {
            // Not answered after the time limit: the background process has stopped
            if ($job['started'] < time() - AssistantJobs::RUNNING_TIMEOUT) {
                $this->error($rep, 504, 'The AI service took too long to answer (timeout)');
                $rep->data['reason'] = 'timeout';

                return $rep;
            }
            $rep->data = array('state' => 'running', 'elapsed' => time() - $job['started']);

            return $rep;
        }
        $data = $job['data'];
        if ($job['state'] === 'error') {
            $this->error($rep, $data['code'] ?? 502, $data['error'] ?? 'Error');
            $rep->data['reason'] = $data['reason'] ?? 'error';

            return $rep;
        }
        $rep->data = array('state' => 'done') + $data;

        return $rep;
    }

    /**
     * A feature as a row for the assistant: its attributes, with their aliases, and the measures.
     *
     * @param array $layer   the layer, from overlay()
     * @param array $feature the feature
     *
     * @return array<string, mixed>
     */
    protected static function featureRow(array $layer, array $feature)
    {
        $row = array();
        foreach ($layer['fields'] as $field) {
            $row[$field['alias']] = $feature['properties'][$field['name']] ?? null;
        }
        if ($feature['area'] !== null) {
            $row['area_m2'] = $feature['area'];
            $row['percent'] = $feature['percent'];
        } elseif ($feature['length'] !== null) {
            $row['length_m'] = $feature['length'];
        }

        return $row;
    }

    /**
     * The results of an analysis as a file: GeoPackage, zipped shapefiles,
     * KML or Excel workbook, with a layer (or sheet) by theme.
     *
     * Parameters (POST): repository, project, format (gpkg, shp, kml or xlsx)
     * and layers (JSON list of {name, features}: the features as GeoJSON in EPSG:4326,
     * computed by analyse()). The file is in the CRS of the map, KML in EPSG:4326.
     *
     * @return jResponseBinary|jResponseJson
     */
    public function export()
    {
        /** @var jResponseJson $rep */
        $rep = $this->getResponse('json');
        $project = $this->requestProject();
        if (is_array($project)) {
            return $this->error($rep, $project['error'][0], $project['error'][1]);
        }
        $format = (string) $this->param('format', '');
        if (!isset(OgrConverter::EXPORT_FORMATS[$format])) {
            return $this->error($rep, 400, 'Unsupported format');
        }
        $data = (string) $this->param('layers', '');
        if (strlen($data) > self::MAX_EXPORT_SIZE) {
            return $this->error($rep, 413, 'The results are too big to be exported');
        }
        $list = json_decode($data, true);
        if (!is_array($list) || count($list) === 0 || count($list) > self::MAX_LAYERS + 1) {
            return $this->error($rep, 400, 'Nothing to export');
        }
        // The layer names: letters, digits and _, unique
        $layers = array();
        foreach ($list as $layer) {
            if (!is_array($layer) || !is_array($layer['features'] ?? null)) {
                return $this->error($rep, 400, 'Invalid layer');
            }
            $name = (string) ($layer['name'] ?? '');
            $ascii = function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT', $name) : $name;
            $base = substr(trim(preg_replace('/[^A-Za-z0-9_]+/', '_', (string) $ascii), '_'), 0, 28) ?: 'layer';
            $unique = $base;
            for ($i = 2; isset($layers[$unique]); ++$i) {
                $unique = $base.'_'.$i;
            }
            $layers[$unique] = array('features' => array_values(array_filter($layer['features'], 'is_array')));
        }

        $limit = RequestCounter::countCurrentUser('exportcounters', self::MAX_EXPORTS_PER_HOUR, self::MAX_EXPORTS_PER_DAY);
        if ($limit !== null) {
            return $this->error($rep, 429, 'Too many exports, try again later');
        }
        $converter = new OgrConverter();
        if (!$converter->isAvailable()) {
            return $this->error($rep, 501, 'GDAL/OGR is not installed on the server');
        }

        try {
            $content = $converter->fromGeoJson(
                $layers,
                $format,
                (string) $project->getProj(),
                jApp::tempPath('overlayexport/').uniqid('export_', true),
            );
        } catch (\RuntimeException $e) {
            jLog::log('Overlay analysis export: '.$e->getMessage(), 'lizmapadmin');

            return $this->error($rep, 422, 'The export failed');
        }

        /** @var jResponseBinary $binary */
        $binary = $this->getResponse('binary');
        $binary->mimeType = OgrConverter::EXPORT_FORMATS[$format]['mime'];
        $binary->outputFileName = 'analise_sobreposicoes.'.OgrConverter::EXPORT_FORMATS[$format]['extension'];
        $binary->doDownload = true;
        $binary->content = $content;

        return $binary;
    }

    /**
     * The project of a request of the analysis, after the checks: module
     * enabled, POST method, same origin and access to the project.
     *
     * @return array|\Lizmap\Project\Project the project, or error: [HTTP code, message]
     */
    protected function requestProject()
    {
        if (!(new ModulesConfig())->isEnabledFor('overlay', (string) $this->param('repository'), (string) $this->param('project'), jAuth::isConnected())) {
            return array('error' => array(404, 'The overlay analysis is not enabled'));
        }
        if (!$this->request->isPostMethod()) {
            return array('error' => array(405, 'POST is required'));
        }
        if (\Lizmap\App\SameOrigin::isCrossSiteRequest($this->request)) {
            return array('error' => array(403, 'Cross-site request refused'));
        }
        $repository = (string) $this->param('repository');
        $projectKey = (string) $this->param('project');
        $project = null;
        if ($repository !== '' && $projectKey !== '') {
            try {
                $project = lizmap::getProject($repository.'~'.$projectKey);
            } catch (\Exception $e) {
                $project = null;
            }
        }
        if (!$project || !$project->checkAcl()) {
            return array('error' => array(404, 'Unknown project'));
        }

        return $project;
    }

    /**
     * The geometries of a request, after the count of the analyses of the user.
     *
     * @return array the GeoJSON geometries, or error: [HTTP code, message]
     */
    protected function requestGeometries()
    {
        $geometries = json_decode((string) $this->param('geometries', '[]'), true);
        if (!is_array($geometries) || count($geometries) === 0 || count($geometries) > 50) {
            return array('error' => array(400, 'Draw the area first'));
        }
        foreach ($geometries as $geometry) {
            if (!is_array($geometry) || !is_string($geometry['type'] ?? null) || !is_array($geometry['coordinates'] ?? null)) {
                return array('error' => array(400, 'Invalid geometry'));
            }
        }
        if (OverlayRequest::countPositions($geometries) > OverlayRequest::MAX_POSITIONS) {
            return array('error' => array(400, 'The area has too many vertices'));
        }
        // A number of analyses by user (or address) and hour: they are long for the database
        $limit = RequestCounter::countCurrentUser('overlaycounters', self::MAX_ANALYSES_PER_HOUR, self::MAX_ANALYSES_PER_DAY);
        if ($limit !== null) {
            return array('error' => array(429, 'Too many analyses, try again later'));
        }

        return $geometries;
    }

    /**
     * The overlay of the requested area and layers.
     *
     * @return array the area and the layers, or error: [HTTP code, message]
     */
    protected function overlay()
    {
        $project = $this->requestProject();
        if (is_array($project)) {
            return $project;
        }

        $geometries = $this->requestGeometries();
        if (isset($geometries['error'])) {
            return $geometries;
        }
        $buffer = (float) $this->param('buffer', 0);
        if ($buffer < 0 || $buffer > self::MAX_BUFFER) {
            return array('error' => array(400, 'The buffer must be between 0 and '.self::MAX_BUFFER.' m'));
        }
        $names = json_decode((string) $this->param('layers', '[]'), true);
        if (!is_array($names) || count($names) === 0 || count($names) > self::MAX_LAYERS) {
            return array('error' => array(400, 'Choose 1 to '.self::MAX_LAYERS.' layers'));
        }

        // The layers, in the requested order
        $config = $project->getUpdatedConfig();
        $layers = array();
        foreach (array_unique(array_map('strval', $names)) as $name) {
            if (!property_exists($config->layers, $name)) {
                continue;
            }
            $layerConfig = $config->layers->{$name};
            $layers[] = array(
                'name' => $name,
                'title' => $layerConfig->title ?? $name,
                'typeName' => str_replace(' ', '_', (property_exists($layerConfig, 'shortname') && $layerConfig->shortname) ? $layerConfig->shortname : $name),
            );
        }

        // The area, computed by PostGIS with the connection of a PostgreSQL layer
        $area = null;
        foreach ($layers as $layer) {
            $layerConfig = $project->findLayerByName($layer['name']);
            $qgisLayer = $layerConfig ? $project->getLayer($layerConfig->id) : null;
            if ($qgisLayer instanceof qgisVectorLayer && $qgisLayer->getProvider() === 'postgres') {
                try {
                    $area = OverlayRequest::area($qgisLayer->getDatasourceConnection(), $geometries, $buffer);
                } catch (\Exception $e) {
                    jLog::logEx($e, 'error');

                    return array('error' => array(400, 'Invalid geometry'));
                }

                break;
            }
        }
        if ($area === null) {
            return array('error' => array(400, 'None of the chosen layers is a PostgreSQL layer'));
        }

        // The analysis is long for a big area: release the PHP session lock
        session_write_close();
        $results = array();
        foreach ($layers as $layer) {
            $request = new OverlayRequest($project, array(
                'SERVICE' => 'WFS',
                'VERSION' => '1.0.0',
                'REQUEST' => 'GetFeature',
                'TYPENAME' => $layer['typeName'],
                'OUTPUTFORMAT' => 'GeoJSON',
            ), lizmap::getServices());

            try {
                $result = $request->intersect($area, self::MAX_FEATURES);
            } catch (\Exception $e) {
                jLog::logEx($e, 'error');
                $result = array('status' => 'error');
            }
            $results[] = array(
                'name' => $layer['name'],
                'title' => $layer['title'],
                'status' => $result['status'],
                'fields' => $result['fields'] ?? array(),
                'features' => $result['features'] ?? array(),
                'truncated' => $result['truncated'] ?? false,
            );
        }

        return array(
            'map' => $project->getTitle(),
            'buffer' => $buffer,
            'area' => array(
                'geometry' => json_decode($area['geometry'], true),
                'area' => round($area['area'], 2),
                'extent' => $area['extent'],
            ),
            'layers' => $results,
        );
    }

    /**
     * The HTTP error of a request refused by the queue of the assistant.
     *
     * @param null|string $refusal AssistantJobs::BUSY, AssistantJobs::OWNER_RUNNING or null
     *
     * @return null|array{int, string} the HTTP error, or null
     */
    protected function queueError($refusal)
    {
        if ($refusal === AssistantJobs::OWNER_RUNNING) {
            return array(429, 'An analysis is already running, wait for its answer');
        }
        if ($refusal === AssistantJobs::BUSY) {
            return array(503, 'The AI assistant is busy, try again in a moment');
        }

        return null;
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
        $rep->setHttpStatus($code, \Lizmap\App\HttpStatus::phrase($code));
        $rep->data = array('error' => $message);

        return $rep;
    }
}
