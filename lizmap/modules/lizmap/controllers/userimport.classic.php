<?php

/**
 * Files imported in the data catalog and saved in the user profile. Saving
 * needs the lizmap.tools.import.save right on the repository of the map and
 * is limited by a quota per user.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

use Lizmap\Import\UserImports;

class userimportCtrl extends jController
{
    /**
     * List the files saved by the current user, with the quota.
     *
     * @return jResponseJson
     */
    public function index()
    {
        return $this->safely('doIndex');
    }

    protected function doIndex()
    {
        $rep = $this->getResponse('json');
        $repository = $this->checkMap($rep);
        if ($repository === null) {
            return $rep;
        }
        $files = array();
        foreach ($this->userFiles() as $file) {
            $files[] = array('id' => (int) $file->id, 'title' => $file->ititle, 'size' => (int) $file->isize);
        }
        $rep->data = array(
            'canSave' => $this->canSave($repository),
            'quota' => UserImports::quota(),
            'files' => $files,
        );

        return $rep;
    }

    /**
     * Get the GeoJSON of a file of the current user.
     *
     * @return jResponseJson
     */
    public function get()
    {
        return $this->safely('doGet');
    }

    protected function doGet()
    {
        $rep = $this->getResponse('json');
        if ($this->checkMap($rep) === null) {
            return $rep;
        }
        $record = $this->dao()->get($this->intParam('id'));
        if (!$record || $record->login !== $this->login()) {
            return $this->error($rep, 404, 'Unknown file');
        }
        $rep->data = array(
            'id' => (int) $record->id,
            'title' => $record->title,
            'geojson' => json_decode($record->geojson, true),
        );

        return $rep;
    }

    /**
     * Save a file in the profile of the current user.
     *
     * Parameters: repository, project, title and geojson (FeatureCollection in EPSG:4326).
     *
     * @return jResponseJson
     */
    public function save()
    {
        return $this->safely('doSave');
    }

    protected function doSave()
    {
        $rep = $this->getResponse('json');
        $repository = $this->checkMap($rep);
        if ($repository === null) {
            return $rep;
        }
        if (!$this->request->isPostMethod()) {
            return $this->error($rep, 405, 'POST required');
        }
        if (\Lizmap\App\SameOrigin::isCrossSiteRequest($this->request)) {
            return $this->error($rep, 403, 'Cross-site request refused');
        }
        if (!$this->canSave($repository)) {
            return $this->error($rep, 403, 'Saving imported files is not allowed');
        }
        $title = trim(strip_tags((string) $this->param('title', '')));
        if ($title === '' || mb_strlen($title) > 200) {
            return $this->error($rep, 400, 'Invalid title');
        }
        $quota = UserImports::quota();
        $json = (string) $this->param('geojson', '');
        if (strlen($json) > $quota['size']) {
            return $this->error($rep, 413, 'Quota exceeded');
        }
        $geojson = UserImports::normalizeGeoJson($json);
        if ($geojson === null) {
            return $this->error($rep, 400, 'Invalid GeoJSON');
        }
        // One save at a time by user: the quota is checked and the file saved together
        $lockDir = jApp::tempPath('userimport/');
        jFile::createDir($lockDir);
        $lock = fopen($lockDir.'user-'.hash('sha256', $this->login()).'.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            return $this->error($rep, 503, 'Server busy, try again');
        }

        try {
            return $this->saveFile($rep, $title, $geojson, $quota);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * Save a file of the current user, if the quota allows it.
     *
     * @param jResponseJson $rep
     * @param string        $title   the title
     * @param string        $geojson the GeoJSON
     * @param array         $quota   the quota
     *
     * @return jResponseJson
     */
    protected function saveFile($rep, $title, $geojson, $quota)
    {
        $usedSize = 0;
        $usedCount = 0;
        foreach ($this->userFiles() as $file) {
            $usedSize += (int) $file->isize;
            ++$usedCount;
        }
        if (!UserImports::fitsQuota($quota, $usedSize, $usedCount, strlen($geojson))) {
            return $this->error($rep, 413, 'Quota exceeded');
        }

        $record = jDao::createRecord('lizmap~userimport', UserImports::PROFILE);
        $record->login = $this->login();
        $record->title = $title;
        $record->geojson = $geojson;
        $record->size = strlen($geojson);
        $this->dao()->insert($record);
        $rep->data = array('id' => (int) $record->id, 'title' => $record->title, 'size' => (int) $record->size);

        return $rep;
    }

    /**
     * Delete a file of the current user.
     *
     * @return jResponseJson
     */
    public function delete()
    {
        return $this->safely('doDelete');
    }

    protected function doDelete()
    {
        $rep = $this->getResponse('json');
        if ($this->checkMap($rep) === null) {
            return $rep;
        }
        if (!$this->request->isPostMethod()) {
            return $this->error($rep, 405, 'POST required');
        }
        if (\Lizmap\App\SameOrigin::isCrossSiteRequest($this->request)) {
            return $this->error($rep, 403, 'Cross-site request refused');
        }
        $dao = $this->dao();
        $record = $dao->get($this->intParam('id'));
        if (!$record || $record->login !== $this->login()) {
            return $this->error($rep, 404, 'Unknown file');
        }
        $dao->delete($record->id);
        $rep->data = array('deleted' => (int) $record->id);

        return $rep;
    }

    /**
     * List the external services saved by the current user.
     *
     * @return jResponseJson
     */
    public function services()
    {
        return $this->safely('doServices');
    }

    protected function doServices()
    {
        $rep = $this->getResponse('json');
        if ($this->checkMap($rep) === null) {
            return $rep;
        }
        $services = array();
        foreach ($this->serviceDao()->findByUser($this->login()) as $record) {
            $services[] = array('id' => (int) $record->id, 'type' => $record->type, 'url' => $record->url, 'title' => $record->title);
        }
        $rep->data = $services;

        return $rep;
    }

    /**
     * Save an external service, replacing the one of the same type and URL.
     *
     * Parameters: repository, project, type, url and title.
     *
     * @return jResponseJson
     */
    public function saveService()
    {
        return $this->safely('doSaveService');
    }

    protected function doSaveService()
    {
        $rep = $this->getResponse('json');
        if ($this->checkMap($rep) === null) {
            return $rep;
        }
        if (!$this->request->isPostMethod()) {
            return $this->error($rep, 405, 'POST required');
        }
        if (\Lizmap\App\SameOrigin::isCrossSiteRequest($this->request)) {
            return $this->error($rep, 403, 'Cross-site request refused');
        }
        $service = UserImports::normalizeService($this->param('type'), $this->param('url'), $this->param('title'));
        if ($service === null) {
            return $this->error($rep, 400, 'Invalid service');
        }
        $dao = $this->serviceDao();
        $record = $dao->getByUserService($this->login(), $service['type'], $service['url']);
        if ($record) {
            $record->title = $service['title'];
            $dao->update($record);
        } else {
            $conditions = jDao::createConditions();
            $conditions->addCondition('login', '=', $this->login());
            if ($dao->countBy($conditions) >= UserImports::MAX_SERVICES) {
                return $this->error($rep, 413, 'Too many saved services');
            }
            $record = jDao::createRecord('lizmap~userservice', UserImports::PROFILE);
            $record->login = $this->login();
            $record->type = $service['type'];
            $record->url = $service['url'];
            $record->title = $service['title'];
            $dao->insert($record);
        }
        $rep->data = array('id' => (int) $record->id) + $service;

        return $rep;
    }

    /**
     * Delete an external service of the current user.
     *
     * @return jResponseJson
     */
    public function deleteService()
    {
        return $this->safely('doDeleteService');
    }

    protected function doDeleteService()
    {
        $rep = $this->getResponse('json');
        if ($this->checkMap($rep) === null) {
            return $rep;
        }
        if (!$this->request->isPostMethod()) {
            return $this->error($rep, 405, 'POST required');
        }
        if (\Lizmap\App\SameOrigin::isCrossSiteRequest($this->request)) {
            return $this->error($rep, 403, 'Cross-site request refused');
        }
        $dao = $this->serviceDao();
        $record = $dao->get($this->intParam('id'));
        if (!$record || $record->login !== $this->login()) {
            return $this->error($rep, 404, 'Unknown service');
        }
        $dao->delete($record->id);
        $rep->data = array('deleted' => (int) $record->id);

        return $rep;
    }

    protected function serviceDao()
    {
        return jDao::get('lizmap~userservice', UserImports::PROFILE);
    }

    /**
     * Files of the current user, without their content.
     *
     * @return iterable
     */
    protected function userFiles()
    {
        $db = jDb::getConnection(UserImports::PROFILE);

        return $db->query('SELECT id, ititle, isize FROM lizmap_user_import WHERE usr_login = '
            .$db->quote($this->login()).' ORDER BY ititle');
    }

    /**
     * Run an action, logging database errors.
     *
     * @param string $method the action implementation
     *
     * @return jResponseJson
     */
    protected function safely($method)
    {
        try {
            return $this->{$method}();
        } catch (\Throwable $e) {
            jLog::log('User imports: '.$e->getMessage(), 'lizmapadmin');
            jLog::logEx($e, 'error');

            return $this->error($this->getResponse('json'), 500, 'Server error, see the lizmap admin log');
        }
    }

    /**
     * Can the current user save files in their profile from the map.
     *
     * @param string $repository
     */
    protected function canSave($repository): bool
    {
        return (new \Lizmap\App\ModulesConfig())->isEnabledFor('userFiles', $repository, (string) $this->param('project'), jAuth::isConnected());
    }

    /**
     * Check the user is connected and can access the map.
     *
     * @param jResponseJson $rep
     *
     * @return null|string the repository key, or null with an error set in the response
     */
    protected function checkMap($rep)
    {
        if (!(new \Lizmap\App\ModulesConfig())->isEnabledFor('catalog', null, null, jAuth::isConnected())) {
            $this->error($rep, 404, 'The data catalog is not enabled');

            return null;
        }
        if (!jAuth::isConnected()) {
            $this->error($rep, 401, 'User is not connected');

            return null;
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
            $this->error($rep, 404, 'Unknown project');

            return null;
        }
        UserImports::ensureInstalled();

        return $repository;
    }

    protected function dao()
    {
        return jDao::get('lizmap~userimport', UserImports::PROFILE);
    }

    protected function login()
    {
        return jAuth::getUserSession()->login;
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
