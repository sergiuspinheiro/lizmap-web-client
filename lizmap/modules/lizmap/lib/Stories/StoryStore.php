<?php

/**
 * Story maps saved in the database, with their images, and who can use them.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\Stories;

use Lizmap\App\ModulesConfig;

class StoryStore
{
    /** Right to write the stories */
    public const RIGHT = 'lizmap.admin.stories.manage';

    /** Database profile of the users tables */
    public const PROFILE = 'jauth';

    /** Maximum number of images of a story, the ones not used any more included */
    public const MAX_IMAGES = 200;

    /** Time before an image not used by its story is deleted, in seconds */
    protected const UNUSED_IMAGE_DELAY = 86400;

    /**
     * Are the stories available to the current user.
     */
    public static function isEnabled(): bool
    {
        return (new ModulesConfig())->isEnabledFor('stories', null, null, \jAuth::isConnected());
    }

    /**
     * Can the current user write the stories.
     */
    public static function canEdit(): bool
    {
        return \jAuth::isConnected() && \jAcl2::check(self::RIGHT);
    }

    /**
     * Are there stories to show to the current user, for the link of the home page.
     */
    public static function hasStories(): bool
    {
        try {
            if (!self::isEnabled()) {
                return false;
            }
            self::ensureInstalled();

            return self::canEdit() || self::dao()->countPublished() > 0;
        } catch (\Throwable $e) {
            \jLog::log('Stories: '.$e->getMessage(), 'lizmapadmin');

            return false;
        }
    }

    /**
     * The stories the current user can see.
     *
     * @return array[] id, title, summary, published and updated
     */
    public static function all(): array
    {
        $records = self::canEdit() ? self::dao()->findAllByTitle() : self::dao()->findPublished();
        $stories = array();
        foreach ($records as $record) {
            $content = self::content($record);
            $stories[] = array(
                'id' => (int) $record->id,
                'title' => $record->title,
                'summary' => $content['summary'],
                'published' => (bool) $record->published,
                'updated' => $record->updated,
            );
        }

        return $stories;
    }

    /**
     * A story, if the current user can see it.
     *
     * @param int $id
     *
     * @return null|object the record
     */
    public static function get($id)
    {
        $record = $id > 0 ? self::dao()->get($id) : null;

        return $record && ($record->published || self::canEdit()) ? $record : null;
    }

    /**
     * @param object $record the record of a story
     *
     * @return array its content
     */
    public static function content($record): array
    {
        return json_decode($record->content, true) + array('summary' => '', 'credits' => '', 'steps' => array());
    }

    /**
     * @param string $title
     *
     * @return int the identifier of the new story
     */
    public static function create($title): int
    {
        $record = \jDao::createRecord('lizmap~story', self::PROFILE);
        $record->title = Story::title($title);
        $record->author = \jAuth::getUserSession()->login;
        $record->published = 0;
        $record->content = json_encode(Story::normalize(array('steps' => array(array()))));
        $record->version = 1;
        $record->updated = date('Y-m-d H:i:s');
        self::dao()->insert($record);

        return (int) $record->id;
    }

    /**
     * Save a story, unless somebody else saved it since it was read.
     *
     * @param int    $id
     * @param int    $version   the version read by the editor
     * @param string $title
     * @param bool   $published
     * @param array  $content   a normalized content
     *
     * @return bool false when the story has another version
     */
    public static function save($id, $version, $title, $published, array $content): bool
    {
        $json = json_encode($content);
        $saved = self::dao()->saveVersion($id, $version, $version + 1, $title, $published ? 1 : 0, $json, date('Y-m-d H:i:s'));
        if (!$saved) {
            return false;
        }
        // An empty list is not accepted by the DAO
        $used = Story::images($content) ?: array('');
        self::imageDao()->deleteUnused($id, $used, date('Y-m-d H:i:s', time() - self::UNUSED_IMAGE_DELAY));

        return true;
    }

    /**
     * @param int $id
     */
    public static function delete($id): void
    {
        self::imageDao()->deleteByStory($id);
        self::dao()->delete($id);
    }

    /**
     * @param int    $story
     * @param string $binary the content of the file
     * @param string $mime
     *
     * @return null|string the identifier of the image, null when the story has too many images
     */
    public static function addImage($story, $binary, $mime): ?string
    {
        if (self::imageDao()->countByStory($story) >= self::MAX_IMAGES) {
            return null;
        }
        $record = \jDao::createRecord('lizmap~storyimage', self::PROFILE);
        $record->id = bin2hex(random_bytes(16));
        $record->story = $story;
        $record->mime = $mime;
        $record->content = base64_encode($binary);
        $record->created = date('Y-m-d H:i:s');
        self::imageDao()->insert($record);

        return $record->id;
    }

    /**
     * An image, if the current user can see its story.
     *
     * @param string $id
     *
     * @return null|array{mime: string, content: string}
     */
    public static function getImage($id): ?array
    {
        $record = Story::isImageId($id) ? self::imageDao()->get($id) : null;
        if (!$record || !self::get($record->story)) {
            return null;
        }

        return array('mime' => $record->mime, 'content' => base64_decode($record->content));
    }

    /**
     * The title of a map, if the current user can see it in a story.
     *
     * @param string $repository
     * @param string $project
     */
    public static function mapTitle($repository, $project): ?string
    {
        if (!(new ModulesConfig())->isEnabledFor('stories', $repository, $project, \jAuth::isConnected())) {
            return null;
        }

        try {
            $map = \lizmap::getProject($repository.'~'.$project);
        } catch (\Exception $e) {
            return null;
        }
        if (!$map || !$map->checkAcl() || $map->needsUpdateError() || $map->getBooleanOption('hideProject')) {
            return null;
        }

        return strip_tags($map->getTitle());
    }

    /**
     * The maps the current user can use in a story.
     *
     * @return array[] repository, project, title and group
     */
    public static function maps(): array
    {
        $modules = new ModulesConfig();
        $maps = array();
        foreach (\lizmap::getRepositoryList() as $key) {
            if (!\jAcl2::check('lizmap.repositories.view', $key)) {
                continue;
            }
            $repository = \lizmap::getRepository($key);
            foreach ($repository->getProjectsMainData() as $project) {
                if (!$project->getAcl() || $project->getHidden() || $project->needsUpdateError()
                    || !$modules->isEnabledFor('stories', $key, $project->getId(), true)) {
                    continue;
                }
                $maps[] = array(
                    'repository' => $key,
                    'project' => $project->getId(),
                    'title' => strip_tags((string) $project->getTitle()),
                    'group' => $repository->getLabel(),
                );
            }
        }

        return $maps;
    }

    protected static function dao()
    {
        return \jDao::get('lizmap~story', self::PROFILE);
    }

    protected static function imageDao()
    {
        return \jDao::get('lizmap~storyimage', self::PROFILE);
    }

    /**
     * Create the tables and the right, once, when the module is used.
     */
    public static function ensureInstalled(): void
    {
        $flag = \jApp::tempPath('lizmap_story.created');
        if (file_exists($flag)) {
            return;
        }
        $db = \jDb::getConnection(self::PROFILE);
        $file = \jApp::getModulePath('lizmap').'/install/sql/lizmapstory.'.$db->dbms.'.sql';
        if (file_exists($file)) {
            $db->tools()->execSQLScript($file);
        }

        $rights = \jDao::get('jacl2db~jacl2subject', 'jacl2_profile');
        if (!$rights->get(self::RIGHT)) {
            \jAcl2DbManager::createRight(self::RIGHT, 'admin~jacl2.'.self::RIGHT, 'lizmap.admin.grp');
            if (\jAcl2DbUserGroup::getGroup('admins')) {
                \jAcl2DbManager::addRight('admins', self::RIGHT);
            }
        }
        file_put_contents($flag, '1');
    }
}
