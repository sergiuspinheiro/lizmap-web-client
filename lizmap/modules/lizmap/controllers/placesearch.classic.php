<?php

/**
 * Search of the parcels and of the addresses in the layers of a map, for the
 * search box of the map.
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
use Lizmap\Project\Project;
use Lizmap\Request\NationalCadastre;
use Lizmap\Request\PlaceSearchRequest;
use Lizmap\Request\Proxy;

class placesearchCtrl extends jController
{
    /** Maximum length of the text searched */
    protected const MAX_LENGTH = 200;

    /** Maximum number of searches by user (or address) and hour: the search starts while the user types */
    protected const MAX_BY_HOUR = 1200;

    /** Maximum number of searches by day, all the anonymous users together */
    protected const MAX_BY_DAY = 50000;

    /** Time the answers of the national cadastre are kept, in seconds */
    protected const CADASTRE_LIFETIME = 86400;

    /**
     * The places found, in the format of the lizmap_search service, so that
     * the other pages with a search can use it.
     *
     * Parameters: repository, project and query.
     *
     * @return jResponseJson
     */
    public function get()
    {
        /** @var jResponseJson $rep */
        $rep = $this->getResponse('json');
        $repository = (string) $this->param('repository');
        $projectKey = (string) $this->param('project');
        $modules = new ModulesConfig();
        if (!$modules->isEnabledFor('placeSearch', $repository, $projectKey, jAuth::isConnected())) {
            return $this->error($rep, 404, 'The search of places is not enabled');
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
            return $this->error($rep, 404, 'Unknown project');
        }
        $query = trim((string) $this->param('query'));
        if ($query === '' || !mb_check_encoding($query, 'UTF-8') || mb_strlen($query) > self::MAX_LENGTH) {
            return $this->error($rep, 400, 'Invalid query');
        }
        if (RequestCounter::countCurrentUser('placesearchcounters', self::MAX_BY_HOUR, self::MAX_BY_DAY) !== null) {
            return $this->error($rep, 429, 'Too many searches, try again later');
        }
        session_write_close();

        $config = $modules->placeSearchConfig($repository.'/'.$projectKey);
        $data = array(
            'parcels' => $this->search($project, $config['parcels'], $config['parcelsFields'], $query, PlaceSearchRequest::PARCELS),
            'cadastre' => $config['cadastre'] ? $this->cadastre($query) : null,
            'addresses' => $this->search($project, $config['addresses'], $config['addressesFields'], $query, PlaceSearchRequest::ADDRESSES),
        );
        $rep->data = (object) array_filter($data);

        return $rep;
    }

    /**
     * Search in a layer of the project.
     *
     * @param Project      $project
     * @param string       $name    the name of the layer
     * @param list<string> $fields  the names of the fields
     * @param string       $query
     * @param string       $kind
     *
     * @return null|array the group of results, null when the project has not this layer or nothing is found
     */
    protected function search($project, $name, array $fields, $query, $kind)
    {
        $request = PlaceSearchRequest::ofLayer($project, $name);
        if (!$request) {
            return null;
        }

        try {
            $result = $request->search($fields, $query, $kind);
        } catch (Throwable $e) {
            jLog::logEx($e, 'error');

            return $this->group($kind, array(), false, true);
        }
        if ($result['status'] === 'unsupported') {
            jLog::log('Search of places: the layer '.$name.' must be a PostgreSQL layer, with the fields searched published in WFS', 'lizmapadmin');

            return $this->group($kind, array(), false, true);
        }

        return empty($result['features']) ? null : $this->group($kind, $result['features'], $result['more']);
    }

    /**
     * Search a parcel of the national cadastre by its identifier.
     *
     * @param string $query
     *
     * @return null|array the group of results, null when nothing is found
     */
    protected function cadastre($query)
    {
        $identifier = NationalCadastre::identifier($query);
        if ($identifier === null) {
            return null;
        }
        $key = 'national-cadastre-'.$identifier;
        $features = jCache::get($key);
        if (!is_array($features)) {
            list($content, , $code) = Proxy::getRemoteData(NationalCadastre::url($identifier), array('method' => 'GET'));
            $features = (int) $code === 200 ? NationalCadastre::read($content, $identifier) : null;
            if ($features === null) {
                return $this->group('cadastre', array(), false, true);
            }
            jCache::set($key, $features, self::CADASTRE_LIFETIME);
        }

        return $features ? $this->group('cadastre', $features) : null;
    }

    /**
     * @param string $kind   parcels, cadastre or addresses
     * @param bool   $more   are there more features
     * @param bool   $failed the search failed: "nothing found" would be wrong
     */
    protected function group($kind, array $features, $more = false, $failed = false): array
    {
        return array(
            'search_name' => jLocale::get('view~dictionnary.placesearch.'.$kind),
            'layer_name' => $kind,
            'srid' => 'EPSG:4326',
            'features' => $features,
            'more' => $more,
            'failed' => $failed,
        );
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
