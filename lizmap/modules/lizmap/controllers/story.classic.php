<?php

/**
 * Service of the editor of story maps, and the images of the stories.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

use Lizmap\App\HttpStatus;
use Lizmap\App\SameOrigin;
use Lizmap\Stories\Story;
use Lizmap\Stories\StoryStore;

class storyCtrl extends jController
{
    /** @var int Maximum size of the content of a story, in bytes */
    protected const MAX_CONTENT_SIZE = 1000000;

    /**
     * Save a story.
     *
     * Parameters: id, version (the one read), title, published (0 or 1) and content (JSON).
     *
     * @return jResponseJson the new version
     */
    public function save()
    {
        return $this->safely('doSave');
    }

    protected function doSave($rep, $record)
    {
        $json = (string) $this->param('content', '');
        if (strlen($json) > self::MAX_CONTENT_SIZE) {
            return $this->error($rep, 413, 'Content too large');
        }
        $title = Story::title($this->param('title', ''));
        $content = Story::normalize(json_decode($json, true));

        // A co-author can keep a map they cannot see, but not add one
        $known = Story::maps(StoryStore::content($record));
        foreach (array_diff(Story::maps($content), $known) as $map) {
            list($repository, $project) = explode('/', $map, 2);
            if (StoryStore::mapTitle($repository, $project) === null) {
                return $this->error($rep, 403, 'Unknown map');
            }
        }

        $version = $this->intParam('version');
        if (!StoryStore::save((int) $record->id, $version, $title, $this->intParam('published') === 1, $content)) {
            return $this->error($rep, 409, 'The story was changed by somebody else');
        }
        $rep->data = array('version' => $version + 1);

        return $rep;
    }

    /**
     * Delete a story. Parameter: id.
     *
     * @return jResponseJson
     */
    public function delete()
    {
        return $this->safely('doDelete');
    }

    protected function doDelete($rep, $record)
    {
        StoryStore::delete((int) $record->id);
        $rep->data = array('deleted' => (int) $record->id);

        return $rep;
    }

    /**
     * Add an image to a story. Parameters: id (of the story) and image (in base64).
     *
     * @return jResponseJson the identifier and the URL of the image
     */
    public function addImage()
    {
        return $this->safely('doAddImage');
    }

    protected function doAddImage($rep, $record)
    {
        $binary = base64_decode((string) $this->param('image', ''), true);
        $mime = Story::imageType((string) $binary);
        if ($mime === null) {
            return $this->error($rep, 415, 'Invalid image');
        }
        $id = StoryStore::addImage((int) $record->id, $binary, $mime);
        if ($id === null) {
            return $this->error($rep, 413, 'Too many images');
        }
        $rep->data = array('id' => $id, 'url' => jUrl::get('lizmap~story:image', array('image' => $id)));

        return $rep;
    }

    /**
     * Get an image. Parameter: image.
     *
     * @return jResponseBinary|jResponseText
     */
    public function image()
    {
        $image = null;
        if (StoryStore::isEnabled()) {
            StoryStore::ensureInstalled();
            $image = StoryStore::getImage($this->param('image'));
        }
        if ($image === null) {
            /** @var jResponseText $rep */
            $rep = $this->getResponse('text');
            $rep->setHttpStatus(404, HttpStatus::phrase(404));
            $rep->content = 'Unknown image';

            return $rep;
        }

        /** @var jResponseBinary $rep */
        $rep = $this->getResponse('binary');
        $rep->doDownload = false;
        $rep->content = $image['content'];
        $rep->mimeType = $image['mime'];
        $rep->outputFileName = 'image.'.substr($image['mime'], strlen('image/'));
        $rep->addHttpHeader('X-Content-Type-Options', 'nosniff');
        // The image of an identifier never changes, but its story can be unpublished
        $rep->addHttpHeader('Cache-Control', 'private, max-age=3600');

        return $rep;
    }

    /**
     * Run an action changing a story: checks the request, the user and the story.
     *
     * @param string $method the action implementation
     *
     * @return jResponseJson
     */
    protected function safely($method)
    {
        /** @var jResponseJson $rep */
        $rep = $this->getResponse('json');

        try {
            if (!$this->request->isPostMethod()) {
                return $this->error($rep, 405, 'POST required');
            }
            if (SameOrigin::isCrossSiteRequest($this->request)) {
                return $this->error($rep, 403, 'Cross-site request refused');
            }
            if (!jAuth::isConnected()) {
                return $this->error($rep, 401, 'User is not connected');
            }
            if (!StoryStore::isEnabled() || !StoryStore::canEdit()) {
                return $this->error($rep, 403, 'Right required');
            }
            StoryStore::ensureInstalled();
            $record = StoryStore::get($this->intParam('id'));
            if (!$record) {
                return $this->error($rep, 404, 'Unknown story');
            }

            return $this->{$method}($rep, $record);
        } catch (InvalidArgumentException $e) {
            return $this->error($rep, 400, $e->getMessage());
        } catch (Throwable $e) {
            jLog::log('Stories: '.$e->getMessage(), 'lizmapadmin');
            jLog::logEx($e, 'error');

            return $this->error($rep, 500, 'Server error, see the lizmap admin log');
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
