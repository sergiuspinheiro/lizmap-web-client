<?php

/**
 * Geographic data catalog: lists the maps and layers the current user
 * can access, so that they can be added to the map being viewed.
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
use Lizmap\Ai\FeatureFilter;
use Lizmap\Ai\FeatureLocator;
use Lizmap\Ai\FeatureSample;
use Lizmap\Ai\LayerStatistics;
use Lizmap\Ai\RequestCounter;
use Lizmap\Documents\DocumentContext;
use Lizmap\Documents\DocumentStore;
use Lizmap\App\ModulesConfig;
use Lizmap\Request\FeatureStream;
use Lizmap\Request\WFSRequest;

class catalogCtrl extends jController
{
    /** @var int Maximum number of requests of a user to external services by hour */
    protected const MAX_PROXY_REQUESTS_PER_HOUR = 2000;

    /** Maximum number of requests to the external services by day, all the anonymous users together */
    protected const MAX_PROXY_REQUESTS_PER_DAY = 50000;

    /** @var int Maximum number of searches of features of a user by hour */
    protected const MAX_LOCATE_PER_HOUR = 300;

    /** Maximum number of searches of features by day, all the anonymous users together */
    protected const MAX_LOCATE_PER_DAY = 3000;

    /**
     * List the repositories and projects the user can access.
     *
     * @return jResponseJson
     */
    public function index()
    {
        /** @var jResponseJson $rep */
        $rep = $this->getResponse('json');
        if (!(new ModulesConfig())->isEnabledFor('catalog', null, null, jAuth::isConnected())) {
            return $this->error($rep, 404, 'The data catalog is not enabled');
        }

        $repositories = array();
        foreach (lizmap::getRepositoryList() as $repoKey) {
            if (!jAcl2::check('lizmap.repositories.view', $repoKey)) {
                continue;
            }
            $lrep = lizmap::getRepository($repoKey);
            if (!$lrep || !$lrep->hasValidPath()) {
                continue;
            }

            $projects = array();
            foreach ($lrep->getProjectsMainData() as $meta) {
                // Same rules as the projects list on the landing page
                if ($meta->needsUpdateError() || !$meta->getAcl() || $meta->getHidden()) {
                    continue;
                }
                $projects[] = array(
                    'id' => $meta->getId(),
                    'title' => $meta->getTitle(),
                    'abstract' => $meta->getAbstract(),
                    'keywords' => $meta->getKeywordList(),
                    'proj' => $meta->getProj(),
                    'bbox' => $meta->getBbox(),
                    'url' => jUrl::get('view~map:index', array('repository' => $repoKey, 'project' => $meta->getId())),
                    'layersUrl' => jUrl::get('lizmap~catalog:layers', array('repository' => $repoKey, 'project' => $meta->getId())),
                );
            }
            if (count($projects) == 0) {
                continue;
            }
            $repositories[] = array(
                'id' => $repoKey,
                'title' => $lrep->getLabel(),
                'projects' => $projects,
            );
        }

        $rep->data = array('repositories' => $repositories, 'services' => $this->sharedServices());

        return $rep;
    }

    /**
     * List the layers of a project the user can access.
     *
     * Layers hidden to the user groups (group visibility) are removed
     * by the project updated configuration.
     *
     * @return jResponseJson
     */
    public function layers()
    {
        /** @var jResponseJson $rep */
        $rep = $this->getResponse('json');
        if (!(new ModulesConfig())->isEnabledFor('catalog', null, null, jAuth::isConnected())) {
            return $this->error($rep, 404, 'The data catalog is not enabled');
        }

        $repository = $this->param('repository');
        $projectKey = $this->param('project');
        $project = null;
        if ($repository && $projectKey) {
            try {
                $project = lizmap::getProject($repository.'~'.$projectKey);
            } catch (\Exception $e) {
                $project = null;
            }
        }
        if (!$project || !$project->checkAcl()) {
            $rep->setHttpStatus(404, 'Not Found');
            $rep->data = array('error' => 'Unknown project');

            return $rep;
        }

        $layers = $this->projectLayers($project);

        $rep->data = array(
            'repository' => $repository,
            'project' => $projectKey,
            'title' => $project->getTitle(),
            'wmsUrl' => jUrl::getFull('lizmap~service:index', array('repository' => $repository, 'project' => $projectKey)),
            'mapUrl' => jUrl::get('view~map:index', array('repository' => $repository, 'project' => $projectKey)),
            // The layers of some projects are never sent to the assistant
            'assistant' => $this->canUseAssistant(),
            'layers' => $layers,
        );

        return $rep;
    }

    /**
     * The layers of a project the user can access.
     *
     * Layers hidden to the user groups (group visibility) are removed
     * by the project updated configuration.
     *
     * @param \Lizmap\Project\Project $project the project
     *
     * @return list<array> the layers
     */
    protected function projectLayers($project)
    {
        $config = $project->getUpdatedConfig();
        $attributeLayers = property_exists($config, 'attributeLayers') ? (array) $config->attributeLayers : array();
        $layers = array();
        foreach ($config->layers as $layer) {
            $isGroupAsLayer = property_exists($layer, 'groupAsLayer')
                && filter_var($layer->groupAsLayer, FILTER_VALIDATE_BOOLEAN);
            if ($layer->type != 'layer' && !$isGroupAsLayer) {
                continue;
            }
            if (in_array(strtolower($layer->name), array('overview', 'hidden'))) {
                continue;
            }
            $layers[] = array(
                'name' => $layer->name,
                'wmsName' => (property_exists($layer, 'shortname') && $layer->shortname) ? $layer->shortname : $layer->name,
                'title' => $layer->title,
                'abstract' => property_exists($layer, 'abstract') ? $layer->abstract : '',
                'geometryType' => property_exists($layer, 'geometryType') ? $layer->geometryType : '',
                'extent' => property_exists($layer, 'extent') ? $layer->extent : null,
                'crs' => property_exists($layer, 'crs') ? $layer->crs : '',
                'baseLayer' => property_exists($layer, 'baseLayer') && filter_var($layer->baseLayer, FILTER_VALIDATE_BOOLEAN),
                'imageFormat' => property_exists($layer, 'imageFormat') ? $layer->imageFormat : 'image/png',
                'styles' => property_exists($layer, 'styles') ? array_values((array) $layer->styles) : array(),
                'popup' => property_exists($layer, 'popup') && filter_var($layer->popup, FILTER_VALIDATE_BOOLEAN),
                'attributeTable' => array_key_exists($layer->name, $attributeLayers),
                // WFS type name, as given by QGIS Server
                'typeName' => str_replace(' ', '_', (property_exists($layer, 'shortname') && $layer->shortname) ? $layer->shortname : $layer->name),
            );
        }

        return $layers;
    }

    /**
     * Read the capabilities or the features of an external service for the browser,
     * when the service does not allow requests from this site (CORS).
     *
     * Connected users can read any public service, anonymous users only the
     * hosts of the shared external services offered to them.
     *
     * Parameter: url, the URL to read.
     *
     * @return jResponseBinary|jResponseJson
     */
    public function external()
    {
        /** @var jResponseJson $error */
        $error = $this->getResponse('json');
        if (!(new ModulesConfig())->isEnabledFor('catalog', null, null, jAuth::isConnected())) {
            return $this->error($error, 404, 'The data catalog is not enabled');
        }
        $url = trim((string) $this->param('url', ''));
        if ($url === '') {
            return $this->error($error, 400, 'The URL is missing');
        }

        if (!jAuth::isConnected()) {
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            $hosts = array_map(static function ($service) {
                return strtolower((string) parse_url($service['url'], PHP_URL_HOST));
            }, $this->sharedServices());
            if ($host === '' || !in_array($host, $hosts, true)) {
                return $this->error($error, 403, 'Only connected users can read this service');
            }
        }

        // The server is not an open proxy: a number of requests by user (or address) and hour
        $limit = RequestCounter::countCurrentUser('proxycounters', self::MAX_PROXY_REQUESTS_PER_HOUR, self::MAX_PROXY_REQUESTS_PER_DAY);
        if ($limit !== null) {
            return $this->error($error, 429, 'Too many requests to external services, try again later');
        }

        $services = lizmap::getServices();
        $proxy = new \Lizmap\Request\ExternalServiceProxy((string) $services->wmsServerURL);

        try {
            list($code, $contentType, $body) = $proxy->read($url);
        } catch (\InvalidArgumentException $e) {
            return $this->error($error, 403, $e->getMessage());
        } catch (\Throwable $e) {
            jLog::log('External service '.$url.': '.$e->getMessage(), 'lizmapadmin');

            return $this->error($error, 502, 'The service could not be read');
        }

        /** @var jResponseBinary $rep */
        $rep = $this->getResponse('binary');
        $rep->doDownload = false;
        $rep->content = $body;
        // The answer is only read by the scripts of the map, never displayed:
        // JSON stays JSON, everything else is text, so that nothing runs in this site
        $rep->mimeType = stripos($contentType, 'json') !== false ? 'application/json' : 'text/plain; charset=utf-8';
        $rep->addHttpHeader('X-Content-Type-Options', 'nosniff');
        $rep->addHttpHeader('Content-Security-Policy', "default-src 'none'; sandbox");
        $rep->addHttpHeader('X-Lizmap-Content-Type', preg_replace('/[^\w\/+.;=\- ]/', '', $contentType));
        $rep->setHttpStatus($code, $code >= 400 ? 'Service error' : 'OK');

        return $rep;
    }

    /**
     * Status of the AI assistant for the current user.
     *
     * Optional parameters: repository and project, the map.
     *
     * @return jResponseJson
     */
    public function assistant()
    {
        /** @var jResponseJson $rep */
        $rep = $this->getResponse('json');
        $assistant = $this->getAssistant();
        $rep->data = array(
            'enabled' => $assistant->isAllowed(jAuth::isConnected()) && $this->canUseAssistant(),
            'analysis' => $assistant->canAnalyse(),
        );

        return $rep;
    }

    /**
     * Search the catalog layers with a question in natural language.
     *
     * Parameter: q, the question (POST). Optional: repository and project, the map.
     * Only the layers of the projects given to the assistant are searched.
     *
     * @return jResponseJson
     */
    public function search()
    {
        /** @var jResponseJson $rep */
        $rep = $this->getResponse('json');
        $assistant = $this->getAssistant();
        if ($error = $this->checkAssistant($assistant)) {
            return $this->error($rep, $error[0], $error[1]);
        }
        // A local model without GPU can take minutes to answer
        set_time_limit(330);
        $question = trim((string) $this->param('q', ''));
        if ($question === '' || mb_strlen($question) > 500) {
            return $this->error($rep, 400, 'The question must have 1 to 500 characters');
        }

        $start = microtime(true);
        $index = $this->cachedCatalogIndex();
        $indexTime = microtime(true) - $start;

        // The answer can take minutes: release the PHP session lock, so that
        // the other requests of the user (map, tiles, popups) are not blocked
        session_write_close();

        try {
            $data = $assistant->search($question, $index, jLocale::getCurrentLocale());
            if ($data['keywords']) {
                $data['answer'] = jLocale::get('view~dictionnary.catalog.ai.keywords');
            }
            $rep->data = $data;
            jLog::log(sprintf(
                'AI assistant search: %d layers read in %.1f s, answer of %s in %.1f s (%s)',
                count($index),
                $indexTime,
                $assistant->provider(),
                microtime(true) - $start - $indexTime,
                $assistant->lastAnswerInfo(),
            ), 'lizmapadmin');
        } catch (AssistantException $e) {
            jLog::log('AI assistant search failed: '.$e->getMessage().' ('.$assistant->lastAnswerInfo().')', 'lizmapadmin');

            return $this->assistantError($rep, $e);
        }

        return $rep;
    }

    /**
     * Analyse a layer of the catalog with the AI assistant.
     *
     * Parameters (POST): repository, project, layer (layer name) and optional q (question).
     * Aggregated statistics of the attributes are sent only for the layers with an attribute
     * table, which the user can already see, and when sendStatistics is on.
     *
     * @return jResponseJson
     */
    public function analyse()
    {
        /** @var jResponseJson $rep */
        $rep = $this->getResponse('json');
        $assistant = $this->getAssistant();
        if ($error = $this->checkAssistant($assistant)) {
            return $this->error($rep, $error[0], $error[1]);
        }
        // A local model without GPU can take minutes to answer
        set_time_limit(330);
        $question = trim((string) $this->param('q', ''));
        if (mb_strlen($question) > 500) {
            return $this->error($rep, 400, 'The question must have at most 500 characters');
        }

        list($project, $layer) = $this->requestedLayer();
        if (!$layer) {
            return $this->error($rep, 404, 'Unknown layer');
        }
        $repository = $this->param('repository');
        $projectKey = $this->param('project');

        $lrep = lizmap::getRepository($repository);
        $entry = Assistant::layerIndexEntry(
            $repository,
            $lrep ? $lrep->getLabel() : $repository,
            $projectKey,
            $project->getTitle(),
            $layer,
        );

        // Reference documents linked to the layer (regulations, notes...)
        $documentStore = new DocumentStore(jApp::varPath('documents/'));
        $hasDocuments = (new ModulesConfig())->isEnabledFor('documents', $repository, $projectKey, jAuth::isConnected())
            && count($documentStore->linksOf($repository, $projectKey, $layer['name'])) > 0;

        $statistics = null;
        $sample = null;
        if ($assistant->canSendFeatures()) {
            // The features themselves (e.g. to a local model): read once for both,
            // less of them when documents are sent too
            list($statistics, $sample) = $this->layerFeatures($project, $layer, $assistant, $question, $assistant->analysisBudget($hasDocuments)['features']);
        } elseif ($assistant->canAnalyse() && $layer['attributeTable']) {
            $statistics = $this->layerStatistics($project, $layer, $assistant->maxFeatures());
        }

        $documents = array('text' => '', 'sources' => array());
        if ($hasDocuments) {
            // The values of the features, to find the documents linked to some values only
            $rows = $sample['records'] ?? array();
            foreach ($statistics['fields'] ?? array() as $field) {
                foreach ($field['top'] ?? array() as $top) {
                    $rows[] = array($field['name'] => $top['value']);
                }
            }
            $documents = (new DocumentContext($documentStore))->forLayer(
                $repository,
                $projectKey,
                $layer['name'],
                $question,
                $rows,
                $assistant->analysisBudget(true)['documents'],
            );
        }

        // The answer can take minutes: release the PHP session lock, so that
        // the other requests of the user (map, tiles, popups) are not blocked
        session_write_close();

        try {
            $rep->data = $assistant->analyse($entry, $statistics, $question, jLocale::getCurrentLocale(), $sample, $documents['text']);
            $rep->data['documents'] = $documents['sources'];
            // Articles cited without a document sent: invented, or asked by the data
            $rep->data['unsupported'] = $hasDocuments ? Assistant::unsupportedArticles($rep->data, $documents['sources']) : array();
            $rep->data['statistics'] = $statistics;
            $rep->data['features'] = $sample ? array('rows' => $sample['rows'], 'read' => $sample['read']) : null;
            // The feature asked about: found on the map, so that the user can zoom to it
            $rep->data['location'] = null;
            if ($rep->data['feature'] !== '' && $layer['geometryType'] !== 'none') {
                $rep->data['location'] = $this->locateFeatures($project, $layer, $rep->data['feature']);
            }
        } catch (AssistantException $e) {
            return $this->assistantError($rep, $e);
        }

        return $rep;
    }

    /**
     * Filter a layer of a map with a question in natural language.
     *
     * Parameters (POST): repository, project, layer (layer name) and q (question).
     * The assistant only chooses fields, operators and values: they are checked, then
     * the expression is built here and tried on the layer, with the rights of the user.
     *
     * @return jResponseJson
     */
    public function filter()
    {
        /** @var jResponseJson $rep */
        $rep = $this->getResponse('json');
        $assistant = $this->getAssistant();
        // The assistant can be hidden in some maps
        if (!(new ModulesConfig())->isEnabledFor('aiAssistant', $this->param('repository'), $this->param('project'), jAuth::isConnected())) {
            return $this->error($rep, 404, 'The AI assistant is not enabled');
        }
        $question = trim((string) $this->param('q', ''));
        if ($question === '' || mb_strlen($question) > 500) {
            return $this->error($rep, 400, 'The question must have 1 to 500 characters');
        }
        list($project, $layer) = $this->requestedLayer();
        $fields = $layer ? $this->filterFields($project, $layer) : array();
        if (count($fields) === 0) {
            return $this->error($rep, 404, 'Unknown layer');
        }
        if ($error = $this->checkAssistant($assistant)) {
            return $this->error($rep, $error[0], $error[1]);
        }
        // A local model without GPU can take minutes to answer
        set_time_limit(330);
        // The other requests of the user must not wait for the answer
        session_write_close();

        // Read in any case, to correct the case and the accents of the values given by the
        // assistant, but sent to it only when it is allowed
        $local = $assistant->provider() === 'ollama';
        $statistics = $this->readStatistics($project, $layer, $assistant->maxFeatures(), new LayerStatistics(
            $local ? 6 : 15,
            60,
            $assistant->canSendFeatures() ? 1 : 3,
        ));

        try {
            $answer = $assistant->filterConditions(
                $layer['title'],
                $fields,
                $statistics && $assistant->canAnalyse() ? $statistics->toArray() : null,
                $question,
                jLocale::getCurrentLocale(),
                date('Y-m-d'),
            );
            $qgisLayer = $project->getLayer($project->findLayerByName($layer['name'])->id);
            $filter = new FeatureFilter($fields, $statistics ? $statistics->textValues() : array(), $qgisLayer->getProvider() === 'postgres');
            $rep->data = array('filter' => $filter->build($answer), 'note' => $answer['note'], 'count' => null);
            if ($rep->data['filter'] !== null) {
                $rep->data['count'] = $this->countFeatures($project, $layer, $rep->data['filter']['expression']);
                if ($rep->data['count'] === null) {
                    throw new AssistantException('The filter given by the AI assistant is refused by the layer', 422);
                }
            }
        } catch (AssistantException $e) {
            return $this->assistantError($rep, $e);
        }

        return $rep;
    }

    /**
     * The fields of a layer published in WFS, to filter it.
     *
     * @param \Lizmap\Project\Project $project the project
     * @param array                   $layer   the layer, from projectLayers()
     *
     * @return list<array{name: string, alias: string, type: string}> the fields, none if the user cannot read the layer
     */
    protected function filterFields($project, $layer)
    {
        $lizmapLayer = $project->findLayerByName($layer['name']);
        $qgisLayer = $lizmapLayer ? $project->getLayer($lizmapLayer->id) : null;
        if (!$qgisLayer instanceof qgisVectorLayer) {
            return array();
        }

        try {
            $response = (new WFSRequest($project, array(
                'SERVICE' => 'WFS',
                'VERSION' => '1.0.0',
                'REQUEST' => 'DescribeFeatureType',
                'TYPENAME' => $layer['typeName'],
                'OUTPUTFORMAT' => 'JSON',
            ), lizmap::getServices()))->process();
        } catch (Throwable $e) {
            jLog::logEx($e, 'error');

            return array();
        }
        $description = $response->getCode() < 400 ? json_decode($response->getBodyAsString(), true) : null;
        if (!is_array($description) || empty($description['types'])) {
            return array();
        }

        $aliases = $qgisLayer->getAliasFields();
        $fields = array();
        foreach ($qgisLayer->getWfsFields() as $name) {
            // QGIS Server writes the names of the fields without spaces
            $type = $description['types'][$name] ?? ($description['types'][str_replace(' ', '_', $name)] ?? null);
            if ($type === null || $type === '' || str_starts_with($type, 'gml:')) {
                continue;
            }
            $fields[] = array(
                'name' => $name,
                'alias' => (string) (($aliases[$name] ?? '') ?: $name),
                'type' => FeatureFilter::fieldType($type),
            );
        }

        return $fields;
    }

    /**
     * Count the features of a layer the user can see, with a filter.
     *
     * @param \Lizmap\Project\Project $project    the project
     * @param array                   $layer      the layer, from projectLayers()
     * @param string                  $expression the filter
     *
     * @return null|int the number of features, null if the filter is refused
     */
    protected function countFeatures($project, $layer, $expression)
    {
        try {
            $response = (new WFSRequest($project, WFSRequest::buildGetFeatureHitsParameters($layer['typeName'], array(
                'EXP_FILTER' => $expression,
            )), lizmap::getServices()))->process();
        } catch (Throwable $e) {
            jLog::logEx($e, 'error');

            return null;
        }
        if ($response->getCode() >= 400 || !preg_match('/numberOfFeatures"?\s*[=:]\s*"?(\d+)/', $response->getBodyAsString(), $matches)) {
            return null;
        }

        return (int) $matches[1];
    }

    /**
     * @return Assistant
     */
    protected function getAssistant()
    {
        return new Assistant((new ModulesConfig())->aiConfig());
    }

    /**
     * Is the current user one of the users allowed to use the assistant, in the
     * map of the parameters repository and project when they are given.
     */
    protected function canUseAssistant(): bool
    {
        $repository = (string) $this->param('repository');
        $project = (string) $this->param('project');
        $inMap = $repository !== '' || $project !== '';

        return (new ModulesConfig())->isEnabledFor('aiAssistant', $inMap ? $repository : null, $inMap ? $project : null, jAuth::isConnected());
    }

    /**
     * Check the user can use the assistant, and count the request.
     *
     * @param Assistant $assistant
     *
     * @return null|array{int, string} the HTTP error, or null
     */
    protected function checkAssistant($assistant)
    {
        if (!$assistant->isEnabled()) {
            return array(404, 'The AI assistant is not enabled');
        }
        if (!$assistant->isAllowed(jAuth::isConnected())) {
            return array(401, 'User is not connected');
        }
        if (!$this->canUseAssistant()) {
            return array(403, 'The AI assistant is not available to this user');
        }
        if (!$this->request->isPostMethod()) {
            return array(405, 'POST is required');
        }
        if (\Lizmap\App\SameOrigin::isCrossSiteRequest($this->request)) {
            return array(403, 'Cross-site request refused');
        }
        // Limit the costs: a number of requests by user and hour, and by day
        return RequestCounter::checkCurrentUser();
    }

    /**
     * Add to the catalog index the documents linked to the layers (regulations...),
     * with the titles of their articles, so that the search can find the layers by them.
     *
     * @param list<array> $index the layers
     *
     * @return list<array> the layers
     */
    protected function withDocuments(array $index)
    {
        $store = new DocumentStore(jApp::varPath('documents/'));
        $config = new ModulesConfig();
        $connected = jAuth::isConnected();
        $links = array_filter($store->links(), static function ($link) use ($config, $connected) {
            return $config->isEnabledFor('documents', $link['repository'], $link['project'], $connected);
        });
        if (count($links) === 0) {
            return $index;
        }
        $collections = $store->collections();
        $titles = array();
        foreach ($index as &$entry) {
            $documents = array();
            foreach ($links as $link) {
                if ($link['repository'] !== $entry['repositoryKey'] || $link['project'] !== $entry['project']
                    || ($link['layer'] !== '' && $link['layer'] !== $entry['name'])) {
                    continue;
                }
                $collection = $link['collection'];
                if (!isset($titles[$collection])) {
                    // The titles of the articles or sections, once each
                    $titles[$collection] = array();
                    foreach ($store->parts($collection) as $number => $part) {
                        if ($part['title'] !== '' && empty($part['revoked'])) {
                            $titles[$collection][$part['title']] = $number;
                        }
                    }
                }
                $parts = $titles[$collection];
                if ($link['parts']) {
                    $parts = array_intersect($parts, $link['parts']);
                }
                $documents[] = ($collections[$collection]['title'] ?? $collection)
                    .($link['value'] !== '' ? ' ('.$link['value'].')' : '')
                    .': '.implode(', ', array_keys($parts));
            }
            if ($documents) {
                $entry['documents'] = mb_substr(implode('; ', $documents), 0, 3000);
            }
        }
        unset($entry);

        return $index;
    }

    /**
     * The catalog index, cached for some minutes by user: reading every
     * project of the server is long.
     *
     * @return list<array>
     */
    protected function cachedCatalogIndex()
    {
        $login = jAuth::isConnected() ? jAuth::getUserSession()->login : '__anonymous';
        // The groups in the key: a change of the groups of the user is seen at once
        $groups = jAuth::isConnected() ? jAcl2DbUserGroup::getGroups() : array();
        sort($groups);
        // And the projects given to the assistant
        $config = new ModulesConfig();
        $projects = json_encode(array($config->projects('aiAssistant'), $config->hiddenIn('aiAssistant')));
        $key = 'lizmapAiIndex_'.sha1($login."\n".implode(',', $groups)."\n".$projects);

        try {
            $cached = jCache::get($key);
            if (is_string($cached)) {
                $index = json_decode($cached, true);
                if (is_array($index)) {
                    return $index;
                }
            }
        } catch (\Exception $e) {
            // No cache: read the projects
        }
        $index = $this->withDocuments($this->catalogIndex());

        try {
            jCache::set($key, json_encode($index), 300);
        } catch (\Exception $e) {
            jLog::logEx($e, 'error');
        }

        return $index;
    }

    /**
     * The layers of every project the user can access and given to the assistant.
     *
     * @return list<array>
     */
    protected function catalogIndex()
    {
        $config = new ModulesConfig();
        $index = array();
        foreach (lizmap::getRepositoryList() as $repoKey) {
            if (!jAcl2::check('lizmap.repositories.view', $repoKey)) {
                continue;
            }
            $lrep = lizmap::getRepository($repoKey);
            if (!$lrep || !$lrep->hasValidPath()) {
                continue;
            }
            foreach ($lrep->getProjectsMainData() as $meta) {
                if ($meta->needsUpdateError() || !$meta->getAcl() || $meta->getHidden()) {
                    continue;
                }
                if (!$config->isEnabledFor('aiAssistant', $repoKey, $meta->getId(), jAuth::isConnected())) {
                    continue;
                }
                try {
                    $project = lizmap::getProject($repoKey.'~'.$meta->getId());
                } catch (\Exception $e) {
                    continue;
                }
                if (!$project || !$project->checkAcl()) {
                    continue;
                }
                foreach ($this->projectLayers($project) as $layer) {
                    $index[] = Assistant::layerIndexEntry(
                        $repoKey,
                        $lrep->getLabel(),
                        $meta->getId(),
                        $meta->getTitle(),
                        $layer,
                        (array) $meta->getKeywordList(),
                    );
                    if (count($index) >= Assistant::MAX_INDEX_LAYERS) {
                        return $index;
                    }
                }
            }
        }

        return $index;
    }

    /**
     * Find the features of a layer having a value, e.g. a name given by the assistant,
     * to zoom to them. Only their number and their extent in EPSG:4326 are given back.
     *
     * @return jResponseJson
     */
    public function locate()
    {
        /** @var jResponseJson $rep */
        $rep = $this->getResponse('json');
        $assistant = $this->getAssistant();
        if (!$assistant->isEnabled()) {
            return $this->error($rep, 404, 'The AI assistant is not enabled');
        }
        if (!$assistant->isAllowed(jAuth::isConnected())) {
            return $this->error($rep, 401, 'User is not connected');
        }
        if (!$this->canUseAssistant()) {
            return $this->error($rep, 403, 'The AI assistant is not available to this user');
        }
        if (!$this->request->isPostMethod()) {
            return $this->error($rep, 405, 'POST is required');
        }
        if (\Lizmap\App\SameOrigin::isCrossSiteRequest($this->request)) {
            return $this->error($rep, 403, 'Cross-site request refused');
        }
        $value = trim((string) $this->param('value', ''));
        if ($value === '' || mb_strlen($value) > 200) {
            return $this->error($rep, 400, 'The value must have 1 to 200 characters');
        }
        list($project, $layer) = $this->requestedLayer();
        if (!$layer || $layer['geometryType'] === 'none') {
            return $this->error($rep, 404, 'Unknown layer');
        }
        // Reading the features is long: a number of requests by user and hour
        if (RequestCounter::countCurrentUser('locatecounters', self::MAX_LOCATE_PER_HOUR, self::MAX_LOCATE_PER_DAY) !== null) {
            return $this->error($rep, 429, 'Too many requests, try again later');
        }
        session_write_close();

        $location = $this->locateFeatures($project, $layer, $value);
        if ($location === null) {
            return $this->error($rep, 404, 'The features of the layer cannot be read');
        }
        $rep->data = $location;

        return $rep;
    }

    /**
     * Read the features of a layer, for both the statistics and the sample sent to the assistant.
     *
     * @param \Lizmap\Project\Project $project   the project
     * @param array                   $layer     the layer, from projectLayers()
     * @param Assistant               $assistant the assistant
     * @param string                  $question  the user question, its features come first
     * @param int                     $maxLength maximum length of the sample table
     *
     * @return array{0: null|array, 1: null|array} the statistics and the sample, null if the layer cannot be read
     */
    protected function layerFeatures($project, $layer, $assistant, $question, $maxLength = 12000)
    {
        $maxFeatures = $assistant->maxFeatures();
        $params = array(
            'SERVICE' => 'WFS',
            'VERSION' => '1.0.0',
            'REQUEST' => 'GetFeature',
            'TYPENAME' => $layer['typeName'],
            'OUTPUTFORMAT' => 'GeoJSON',
            'MAXFEATURES' => (string) $maxFeatures,
        );
        if ($layer['geometryType'] === 'none') {
            $params['GEOMETRYNAME'] = 'none';
        } else {
            $params['SRSNAME'] = 'EPSG:4326';
        }

        try {
            $request = new WFSRequest($project, $params, lizmap::getServices());
            $result = $request->process();
            if (!FeatureStream::isGeoJsonResponse($result)) {
                return array(null, null);
            }
            $features = FeatureStream::fromResponse($result);
            $statistics = new LayerStatistics();
            $sample = new FeatureSample($question, $assistant->maxRows(), $maxLength);
            foreach ($features as $feature) {
                if ($sample->count() >= $maxFeatures) {
                    break;
                }
                $feature = json_decode(json_encode($feature), true);
                $statistics->add($feature['properties'] ?? array());
                $sample->add($feature);
            }

            return array($statistics->toArray(), $sample->toArray());
        } catch (\Throwable $e) {
            jLog::logEx($e, 'error');

            return array(null, null);
        }
    }

    /**
     * Find the features of a layer having a value.
     *
     * @param \Lizmap\Project\Project $project the project
     * @param array                   $layer   the layer, from projectLayers()
     * @param string                  $value   the value
     *
     * @return null|array the number of features and their extent in EPSG:4326, null if the layer cannot be read
     */
    protected function locateFeatures($project, $layer, $value)
    {
        $maxFeatures = 10000;
        $params = array(
            'SERVICE' => 'WFS',
            'VERSION' => '1.0.0',
            'REQUEST' => 'GetFeature',
            'TYPENAME' => $layer['typeName'],
            'OUTPUTFORMAT' => 'GeoJSON',
            'SRSNAME' => 'EPSG:4326',
            'MAXFEATURES' => (string) $maxFeatures,
        );

        try {
            $request = new WFSRequest($project, $params, lizmap::getServices());
            $result = $request->process();
            if (!FeatureStream::isGeoJsonResponse($result)) {
                return null;
            }
            $features = FeatureStream::fromResponse($result);
            $locator = new FeatureLocator($value);
            $locator->addFeatures($features, $maxFeatures);

            return $locator->toArray() + array('crs' => 'EPSG:4326');
        } catch (\Throwable $e) {
            jLog::logEx($e, 'error');

            return null;
        }
    }

    /**
     * The project and the layer given by the request parameters repository, project and layer,
     * if the user can access them.
     *
     * @return array{0: null|\Lizmap\Project\Project, 1: null|array} the project and the layer
     */
    protected function requestedLayer()
    {
        $repository = $this->param('repository');
        $projectKey = $this->param('project');
        $layerName = $this->param('layer');
        $project = null;
        if ($repository && $projectKey) {
            try {
                $project = lizmap::getProject($repository.'~'.$projectKey);
            } catch (\Exception $e) {
                $project = null;
            }
        }
        if (!$project || !$project->checkAcl()) {
            return array(null, null);
        }
        foreach ($this->projectLayers($project) as $item) {
            if ($item['name'] === $layerName) {
                return array($project, $item);
            }
        }

        return array($project, null);
    }

    /**
     * Aggregated statistics of the attributes of a layer, read with WFS
     * (the filters by login and by polygon of the project apply).
     *
     * @param \Lizmap\Project\Project $project
     * @param array                    $layer
     * @param int                      $maxFeatures
     *
     * @return null|array the statistics, or null if the features cannot be read
     */
    protected function layerStatistics($project, $layer, $maxFeatures)
    {
        $statistics = $this->readStatistics($project, $layer, $maxFeatures, new LayerStatistics());

        return $statistics ? $statistics->toArray() : null;
    }

    /**
     * Read the attributes of a layer with WFS.
     *
     * @param \Lizmap\Project\Project $project
     * @param array                   $layer
     * @param int                     $maxFeatures
     * @param LayerStatistics         $statistics  the statistics to fill
     *
     * @return null|LayerStatistics the statistics, or null if the features cannot be read
     */
    protected function readStatistics($project, $layer, $maxFeatures, $statistics)
    {
        $params = array(
            'SERVICE' => 'WFS',
            'VERSION' => '1.0.0',
            'REQUEST' => 'GetFeature',
            'TYPENAME' => $layer['typeName'],
            'OUTPUTFORMAT' => 'GeoJSON',
            'GEOMETRYNAME' => 'none',
            'MAXFEATURES' => (string) $maxFeatures,
        );

        try {
            $request = new WFSRequest($project, $params, lizmap::getServices());
            $result = $request->process();
            if (!FeatureStream::isGeoJsonResponse($result)) {
                return null;
            }
            $features = FeatureStream::fromResponse($result);
            $statistics->addFeatures($features, $maxFeatures);

            return $statistics;
        } catch (\Throwable $e) {
            jLog::logEx($e, 'error');

            return null;
        }
    }

    /**
     * @param jResponseJson       $rep
     * @param AssistantException $e
     *
     * @return jResponseJson
     */
    protected function assistantError($rep, $e)
    {
        jLog::log('AI assistant: '.$e->getMessage(), 'lizmapadmin');
        $code = $e->getCode() >= 400 ? $e->getCode() : 502;
        // The detail (addresses, answer of the provider) only for the administrators
        $this->error($rep, $code, Assistant::publicMessage($e->getMessage(), jAcl2::check('lizmap.admin.services.view')));
        // A reason the user interface can explain in simple words
        $rep->data['reason'] = Assistant::errorReason($e->getMessage(), $e->getCode());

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
        $rep->setHttpStatus($code, \Lizmap\App\HttpStatus::phrase($code));
        $rep->data = array('error' => $message);

        return $rep;
    }

    /**
     * External services offered to the current user by the administrator.
     *
     * @return list<array> the services
     */
    protected function sharedServices()
    {
        try {
            $login = jAuth::isConnected() ? jAuth::getUserSession()->login : null;
            $groups = $login !== null ? jAcl2DbUserGroup::getGroups() : array();

            return (new \Lizmap\Import\SharedServices())->forUser($login, $groups);
        } catch (\Throwable $e) {
            jLog::log('Shared external services: '.$e->getMessage(), 'lizmapadmin');

            return array();
        }
    }
}
