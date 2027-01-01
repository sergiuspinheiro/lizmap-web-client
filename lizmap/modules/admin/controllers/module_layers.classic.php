<?php

/**
 * Lizmap administration: the layers and the fields of a map, to choose them for
 * a module, and a search to try the choice before it is saved.
 *
 * @author    3liz
 * @copyright 2027 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

use Lizmap\App\HttpStatus;
use Lizmap\App\LayerChoice;
use Lizmap\App\ModuleProjects;
use Lizmap\App\ModulesConfig;
use Lizmap\Project\Project;
use Lizmap\Request\PlaceSearchRequest;

class module_layersCtrl extends jController
{
    public $pluginParams = array(
        '*' => array('jacl2.right' => 'lizmap.admin.services.update'),
    );

    /**
     * The layers of a map.
     *
     * Parameters: map (repository/project) and kind (parcels, addresses or planParcels).
     *
     * @return jResponseJson
     */
    public function index()
    {
        return $this->answer(function (Project $project, $kind) {
            return LayerChoice::layers($project, $kind);
        }, true);
    }

    /**
     * The fields of a layer.
     *
     * Parameters: map, kind (parcels or addresses) and layer.
     *
     * @return jResponseJson
     */
    public function fields()
    {
        return $this->answer(function (Project $project, $kind) {
            return LayerChoice::fields($project, $kind, (string) $this->param('layer'));
        });
    }

    /**
     * Search in a layer with the fields chosen, saved or not.
     *
     * Parameters: map, kind (parcels or addresses), layer, fields (separated by commas) and query.
     *
     * @return jResponseJson labels, more, and the time in milliseconds
     */
    public function search()
    {
        return $this->answer(function (Project $project, $kind) {
            $request = PlaceSearchRequest::ofLayer($project, (string) $this->param('layer'));
            if (!$request) {
                return null;
            }
            $query = mb_substr(mb_scrub(trim((string) $this->param('query'))), 0, 200);
            $start = microtime(true);
            $result = $request->search(ModulesConfig::splitList($this->param('fields')), $query, $kind);

            return $result['status'] !== 'ok' ? null : array(
                'labels' => array_column($result['features'], 'label'),
                'more' => $result['more'],
                'searched' => PlaceSearchRequest::words($query, $kind) !== array(),
                'time' => (int) round((microtime(true) - $start) * 1000),
            );
        });
    }

    /**
     * @param callable $make     gives the answer, or null when the layer cannot be read, from the project and the kind
     * @param bool     $withPlan is the kind planParcels accepted
     *
     * @return jResponseJson
     */
    protected function answer(callable $make, $withPlan = false)
    {
        /** @var jResponseJson $rep */
        $rep = $this->getResponse('json');
        $kind = (string) $this->param('kind');
        $kinds = array(PlaceSearchRequest::PARCELS, PlaceSearchRequest::ADDRESSES);
        if ($withPlan) {
            $kinds[] = LayerChoice::PLAN_PARCELS;
        }
        $map = (string) $this->param('map');
        $data = null;
        // Only the maps the administrator can open: the values of their layers are shown
        if (in_array($kind, $kinds, true) && isset(ModuleProjects::titles()[$map])) {
            session_write_close();
            list($repository, $projectKey) = explode('/', $map, 2);

            try {
                $data = $make(lizmap::getProject($repository.'~'.$projectKey), $kind);
            } catch (Throwable $e) {
                jLog::logEx($e, 'error');
            }
        }
        if ($data === null) {
            $rep->setHttpStatus(404, HttpStatus::phrase(404));
            $data = array('error' => 'The map or the layer cannot be read');
        }
        $rep->data = $data;

        return $rep;
    }
}
