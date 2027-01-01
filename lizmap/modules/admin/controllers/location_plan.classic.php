<?php

/**
 * Lizmap administration: the sheets of the location plans of a map, and the
 * register of the documents issued.
 *
 * @author    3liz
 * @copyright 2027 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

use Lizmap\App\HttpStatus;
use Lizmap\App\ModuleProjects;
use Lizmap\LocationPlan\PlanStore;
use Lizmap\LocationPlan\SheetChoice;

class location_planCtrl extends jController
{
    public $pluginParams = array(
        '*' => array('jacl2.right' => 'lizmap.admin.services.update'),
    );

    /**
     * The print layouts of a map.
     *
     * Parameters: map (repository/project) and sheets, the ones chosen.
     *
     * @return jResponseJson
     */
    public function sheets()
    {
        /** @var jResponseJson $rep */
        $rep = $this->getResponse('json');
        $map = (string) $this->param('map');
        $rep->data = null;
        if (isset(ModuleProjects::titles()[$map])) {
            list($repository, $projectKey) = explode('/', $map, 2);

            try {
                $rep->data = SheetChoice::layouts(lizmap::getProject($repository.'~'.$projectKey), (string) $this->param('sheets'));
            } catch (Exception $e) {
                jLog::logEx($e, 'error');
            }
        }
        if ($rep->data === null) {
            $rep->setHttpStatus(404, HttpStatus::phrase(404));
            $rep->data = array('error' => 'The map cannot be read');
        }

        return $rep;
    }

    /**
     * Download the register of a year: the documents issued, without the applicants.
     *
     * Parameters: year.
     *
     * @return jResponseBinary|jResponseRedirect
     */
    public function register()
    {
        $year = (string) $this->param('year');
        $path = (new PlanStore(jApp::tempPath('locationplans/'), jApp::varPath('location-plans/')))->registerPath($year);
        if ($path === null) {
            /** @var jResponseRedirect $rep */
            $rep = $this->getResponse('redirect');
            $rep->action = 'admin~modules:guide';
            $rep->params = array('name' => 'locationPlan');

            return $rep;
        }

        /** @var jResponseBinary $rep */
        $rep = $this->getResponse('binary');
        $rep->mimeType = 'text/csv';
        $rep->outputFileName = 'plantas-'.$year.'.csv';
        $rep->doDownload = true;
        $rep->fileName = $path;
        $rep->addHttpHeader('Cache-Control', 'no-store');

        return $rep;
    }
}
