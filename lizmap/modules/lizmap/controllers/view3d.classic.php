<?php

/**
 * The elevation data of the 3D view of a map.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

use Lizmap\App\HttpStatus;
use Lizmap\App\ModulesConfig;
use Lizmap\View3d\ElevationData;

class view3dCtrl extends jController
{
    /** Maximum size of a part of a file, in bytes: a whole model has several gigabytes */
    protected const MAX_PART = 33554432;

    /**
     * A part of a file, given by the Range header.
     *
     * Parameters: repository, project and file (terrain, surface or points).
     *
     * @return jResponseBinary|jResponseText
     */
    public function file()
    {
        $data = $this->data();
        $path = $data ? $data->path((string) $this->param('file')) : null;
        if ($path === null) {
            return $this->error(404, 'Unknown file');
        }
        $size = (int) filesize($path);
        $range = ElevationData::range($_SERVER['HTTP_RANGE'] ?? '', $size);
        if ($range === null || $range[1] - $range[0] >= self::MAX_PART) {
            $rep = $this->error(416, 'A part of the file is needed');
            $rep->addHttpHeader('Content-Range', 'bytes */'.$size);

            return $rep;
        }
        list($first, $last) = $range;

        /** @var jResponseBinary $rep */
        $rep = $this->getResponse('binary');
        $rep->doDownload = false;
        $rep->mimeType = 'application/octet-stream';
        $rep->setHttpStatus(206, 'Partial Content');
        $rep->addHttpHeader('Accept-Ranges', 'bytes');
        $rep->addHttpHeader('Content-Range', 'bytes '.$first.'-'.$last.'/'.$size);
        $rep->addHttpHeader('Content-Length', (string) ($last - $first + 1));
        $this->cache($rep, $path);
        $rep->setContentCallback(static function () use ($path, $first, $last): void {
            $input = fopen($path, 'rb');
            $output = fopen('php://output', 'wb');
            if ($input && $output) {
                stream_copy_to_stream($input, $output, $last - $first + 1, $first);
            }
        });

        return $rep;
    }

    /**
     * The buildings of a square, in GeoJSON with the coordinate system of the data.
     *
     * Parameters: repository, project, x and y (column and row of the square).
     *
     * @return jResponseBinary|jResponseText
     */
    public function buildings()
    {
        $data = $this->data();
        if (!$data) {
            return $this->error(404, 'The 3D view is not enabled');
        }

        /** @var jResponseBinary $rep */
        $rep = $this->getResponse('binary');
        $rep->doDownload = false;
        $rep->mimeType = 'application/json';
        $path = $data->buildingsPath($this->param('x'), $this->param('y'));
        if ($path === null) {
            $rep->content = '{"type":"FeatureCollection","features":[]}';
        } else {
            $rep->fileName = $path;
            $this->cache($rep, $path);
        }

        return $rep;
    }

    /**
     * The data, if the current user can use the 3D view in the project.
     */
    protected function data(): ?ElevationData
    {
        $repository = (string) $this->param('repository');
        $projectKey = (string) $this->param('project');
        $config = new ModulesConfig();
        if ($repository === '' || $projectKey === ''
            || !$config->isEnabledFor('view3d', $repository, $projectKey, jAuth::isConnected())) {
            return null;
        }

        try {
            $project = lizmap::getProject($repository.'~'.$projectKey);
        } catch (Exception $e) {
            return null;
        }
        if (!$project || !$project->checkAcl()) {
            return null;
        }
        // The parts are read at the same time: do not keep them waiting for the session
        session_write_close();
        $data = new ElevationData($config->view3dFolder());

        return $data->info() === null ? null : $data;
    }

    /**
     * Keep the data in the browser only: they can be reserved to some users.
     *
     * @param jResponseBinary $rep
     * @param string          $path
     */
    protected function cache($rep, $path): void
    {
        $rep->addHttpHeader('Cache-Control', 'private, max-age=86400');
        $rep->addHttpHeader('ETag', '"'.sha1($path.filemtime($path)).'"');
    }

    /**
     * @param int    $code
     * @param string $message
     *
     * @return jResponseText
     */
    protected function error($code, $message)
    {
        /** @var jResponseText $rep */
        $rep = $this->getResponse('text');
        $rep->setHttpStatus($code, HttpStatus::phrase($code));
        $rep->content = $message;

        return $rep;
    }
}
