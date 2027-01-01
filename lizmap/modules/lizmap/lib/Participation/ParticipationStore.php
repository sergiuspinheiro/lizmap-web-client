<?php

/**
 * The participations and their contributions, saved in the database.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\Participation;

use Lizmap\App\DataCleaner;
use Lizmap\App\ModuleProjects;
use Lizmap\App\ModulesConfig;
use Lizmap\Project\Project;

class ParticipationStore
{
    /** Right to create participations and to moderate the contributions */
    public const RIGHT = 'lizmap.admin.participation.manage';

    /** Database profile of the users tables */
    public const PROFILE = 'jauth';

    /** Maximum number of contributions of a participation */
    public const MAX_CONTRIBUTIONS = 20000;

    /** Number of contributions on a page of the moderation */
    public const PAGE = 20;

    /**
     * Is the module enabled for the current user.
     */
    public static function isEnabled(): bool
    {
        return (new ModulesConfig())->isEnabledFor('participation', null, null, \jAuth::isConnected());
    }

    /**
     * Can the current user manage the participations and moderate.
     */
    public static function canManage(): bool
    {
        return \jAuth::isConnected() && \jAcl2::check(self::RIGHT);
    }

    /**
     * Is there something to show to the current user, for the links to the page.
     */
    public static function isVisible(): bool
    {
        try {
            if (!self::isEnabled()) {
                return false;
            }
            self::ensureInstalled();

            return self::canManage() || count(self::visible()) > 0;
        } catch (\Throwable $e) {
            \jLog::log('Participation: '.$e->getMessage(), 'lizmapadmin');

            return false;
        }
    }

    /**
     * @param object $participation
     *
     * @return null|Project the map, if the current user can see it
     */
    public static function project($participation)
    {
        return ModuleProjects::get('participation', $participation->repository, $participation->project);
    }

    /**
     * @return object[] all the participations, the last one first
     */
    public static function all(): array
    {
        return iterator_to_array(self::dao()->findAllByDate(), false);
    }

    /**
     * The participations published, on maps the current user can see.
     *
     * @return object[]
     */
    public static function visible(): array
    {
        return array_values(array_filter(self::all(), static function ($participation) {
            return (int) $participation->published && self::project($participation) !== null;
        }));
    }

    /**
     * @param int $id
     *
     * @return null|object
     */
    public static function get($id)
    {
        return self::dao()->get((int) $id) ?: null;
    }

    /**
     * Create or change a participation.
     *
     * @param null|object $participation null for a new one
     * @param array       $values        title, intro, categories, privacy, opens, closes, retention, privateRetention,
     *                                   published and map (repository/project)
     *
     * @return null|int the identifier, null when the values are not valid
     */
    public static function save($participation, array $values): ?int
    {
        $record = $participation ?: \jDao::createRecord('lizmap~participation', self::PROFILE);
        $map = explode('/', (string) $values['map']);
        // Another manager can choose a map this one cannot see: it is kept
        $sameMap = $participation && $values['map'] === $record->repository.'/'.$record->project;
        if (!$sameMap && (count($map) !== 2 || !ModuleProjects::get('participation', $map[0], $map[1]))) {
            return null;
        }
        $record->title = mb_substr(trim(preg_replace('/\s+/u', ' ', Contribution::text($values['title']))), 0, 200);
        $record->intro = mb_substr(Contribution::text($values['intro']), 0, 5000);
        $record->privacy = mb_substr(Contribution::text($values['privacy']), 0, 5000);
        $record->categories = implode("\n", Contribution::categories($values['categories']));
        $record->opens = self::day($values['opens']);
        $record->closes = self::day($values['closes']);
        $record->retention = Retention::months($values['retention']);
        $record->privateRetention = Retention::months($values['privateRetention']);
        if ($record->title === '' || ($record->opens && $record->closes && $record->closes < $record->opens)
            || self::retentionError($participation ? self::get($participation->id) : null, $values) !== null) {
            return null;
        }
        // The visitors must be told what is done with the personal data
        $record->published = $values['published'] && $record->privacy !== '' ? 1 : 0;
        if (!$sameMap) {
            list($record->repository, $record->project) = $map;
        }
        if ($participation) {
            self::dao()->update($record);
        } else {
            $record->created = date('Y-m-d H:i:s');
            self::dao()->insert($record);
        }

        return (int) $record->id;
    }

    /**
     * What prevents to save the time the contributions are kept.
     *
     * @param null|object $participation the participation saved, null for a new one
     * @param array       $values        closes, retention and privateRetention
     *
     * @return null|string nolastday or past
     */
    public static function retentionError($participation, array $values): ?string
    {
        $closes = self::day($values['closes']);
        $retention = Retention::months($values['retention']);
        $privateRetention = Retention::months($values['privateRetention']);
        // The other fields can be changed after the contributions were deleted
        if ($participation && $participation->closes === $closes && Retention::months($participation->retention) === $retention
            && Retention::months($participation->privateRetention) === $privateRetention) {
            return null;
        }

        return Retention::error($closes, $retention, $privateRetention, date('Y-m-d'));
    }

    /**
     * Delete the contributions, or only what is not public, when the time chosen is over.
     *
     * @param string $today as Y-m-d
     *
     * @return int the number of contributions deleted or without their original text any more
     */
    public static function clean($today): int
    {
        $db = \jDb::getConnection(self::PROFILE);
        if (!DataCleaner::hasTable($db, 'lizmap_participation')) {
            return 0;
        }
        self::ensureInstalled();
        $count = 0;
        foreach (self::all() as $participation) {
            $where = ' WHERE participation = '.(int) $participation->id;
            $table = $db->prefixTable('lizmap_contribution');
            $deleted = 0;
            if (Retention::isOver($participation->closes, $participation->retention, $today)) {
                $deleted = (int) $db->exec('DELETE FROM '.$table.$where);
            } elseif (Retention::isOver($participation->closes, $participation->privateRetention, $today)) {
                $approved = $db->quote(Contribution::APPROVED);
                $deleted = (int) $db->exec('DELETE FROM '.$table.$where.' AND status <> '.$approved)
                    // Still different from the published text: the page goes on telling that it was edited
                    + (int) $db->exec('UPDATE '.$table.' SET text = \'\''.$where.' AND status = '.$approved
                        .' AND published_text IS NOT NULL AND text <> \'\'');
            }
            if ($deleted) {
                \jLog::log('Participation '.$participation->id.', end of the time chosen: '.$deleted.' contributions cleaned', 'lizmapadmin');
            }
            $count += $deleted;
        }

        return $count;
    }

    /**
     * @param mixed $value
     *
     * @return null|string the day as Y-m-d
     */
    protected static function day($value): ?string
    {
        $day = \DateTime::createFromFormat('!Y-m-d', (string) $value);

        return $day && $day->format('Y-m-d') === $value ? $value : null;
    }

    /**
     * Delete a participation with its contributions.
     *
     * @param int $id
     */
    public static function delete($id): void
    {
        self::contributionDao()->deleteByParticipation((int) $id);
        self::dao()->delete((int) $id);
    }

    /**
     * Save a contribution, to be moderated.
     *
     * @param int   $participation
     * @param array $values        the values, from Contribution::normalize()
     *
     * @return null|string the token giving access to the contribution, null when there are too many
     */
    public static function contribute($participation, array $values): ?string
    {
        $dao = self::contributionDao();
        if ($dao->countByParticipation((int) $participation) >= self::MAX_CONTRIBUTIONS) {
            return null;
        }
        $record = \jDao::createRecord('lizmap~contribution', self::PROFILE);
        $record->participation = (int) $participation;
        $record->lon = $values['lon'];
        $record->lat = $values['lat'];
        $record->category = $values['category'];
        $record->text = $values['text'];
        $record->status = Contribution::PENDING;
        $record->token = bin2hex(random_bytes(24));
        $record->created = date('Y-m-d H:i:s');
        $dao->insert($record);

        return $record->token;
    }

    /**
     * @param mixed $token
     *
     * @return null|object the contribution of an author
     */
    public static function byToken($token)
    {
        return is_string($token) && preg_match('/^[0-9a-f]{48}$/D', $token)
            ? (self::contributionDao()->getByToken($token) ?: null) : null;
    }

    /**
     * Decide about a contribution.
     *
     * @param int    $id
     * @param string $status approved, rejected or pending
     * @param string $text   the text to publish
     * @param string $answer
     *
     * @return bool false when nothing was changed: unknown contribution or invalid values
     */
    public static function moderate($id, $status, $text, $answer): bool
    {
        $record = self::contributionDao()->get((int) $id);
        $text = Contribution::text($text);
        $answer = Contribution::text($answer);
        if (!$record || !in_array($status, Contribution::STATUSES, true) || $text === ''
            || mb_strlen($text) > Contribution::MAX_TEXT || mb_strlen($answer) > Contribution::MAX_TEXT) {
            return false;
        }
        $record->status = $status;
        $record->publishedText = $text === $record->text ? null : $text;
        $record->answer = $answer;
        $record->moderator = \jAuth::getUserSession()->login;
        $record->moderated = date('Y-m-d H:i:s');
        self::contributionDao()->update($record);

        return true;
    }

    protected static function dao()
    {
        return \jDao::get('lizmap~participation', self::PROFILE);
    }

    public static function contributionDao()
    {
        return \jDao::get('lizmap~contribution', self::PROFILE);
    }

    /**
     * Create the tables and the right, once, when the module is used.
     */
    public static function ensureInstalled(): void
    {
        $flag = \jApp::tempPath('lizmap_participation2.created');
        if (file_exists($flag)) {
            return;
        }
        $db = \jDb::getConnection(self::PROFILE);
        $file = \jApp::getModulePath('lizmap').'/install/sql/lizmapparticipation.'.$db->dbms.'.sql';
        if (file_exists($file)) {
            $db->tools()->execSQLScript($file);
        }
        self::addColumns($db);

        $rights = \jDao::get('jacl2db~jacl2subject', 'jacl2_profile');
        if (!$rights->get(self::RIGHT)) {
            \jAcl2DbManager::createRight(self::RIGHT, 'admin~jacl2.'.self::RIGHT, 'lizmap.admin.grp');
            if (\jAcl2DbUserGroup::getGroup('admins')) {
                \jAcl2DbManager::addRight('admins', self::RIGHT);
            }
        }
        file_put_contents($flag, '1');
    }

    /**
     * Add the columns of this version to the table of a previous one.
     *
     * @param \jDbConnection $db
     */
    protected static function addColumns($db): void
    {
        $table = $db->prefixTable('lizmap_participation');
        foreach (array('retention', 'private_retention') as $column) {
            if ($db->dbms !== 'sqlite') {
                $db->exec('ALTER TABLE '.$table.' ADD COLUMN IF NOT EXISTS '.$column.' integer');
            } elseif (!in_array($column, array_column($db->query('PRAGMA table_info('.$table.')')->fetchAll(), 'name'), true)) {
                $db->exec('ALTER TABLE '.$table.' ADD COLUMN '.$column.' integer');
            }
        }
    }
}
