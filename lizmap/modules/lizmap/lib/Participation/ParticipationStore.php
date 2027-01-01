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

use Lizmap\Alerts\AlertStore;
use Lizmap\App\ModuleProjects;
use Lizmap\App\ModulesConfig;
use Lizmap\App\ModuleTables;
use Lizmap\Project\Project;

class ParticipationStore
{
    /** Right to create participations and to moderate the contributions */
    public const RIGHT = 'lizmap.admin.participation.manage';

    /** Database profile of the users tables */
    public const PROFILE = 'jauth';

    /** Maximum number of contributions of a participation */
    public const MAX_CONTRIBUTIONS = 20000;

    /** Maximum number of addresses told about the new contributions */
    public const MAX_EMAILS = 5;

    /** Time between two emails about a participation, in seconds */
    protected const EMAIL_PERIOD = 3600;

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
     * @param array       $values        title, intro, categories, privacy, opens, closes, retention, privateRetention, notify,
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
            || self::retentionError($participation ? self::get($participation->id) : null, $values) !== null
            || self::emails($values['notify']) === null) {
            return null;
        }
        $record->notify = implode(', ', self::emails($values['notify']));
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
        if (!ModuleTables::exists($db, 'lizmap_participation')) {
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
     * The addresses told about the new contributions.
     *
     * @param mixed $value separated by commas, spaces or lines
     *
     * @return null|string[] null when one is not valid, or when there are too many
     */
    public static function emails($value): ?array
    {
        $emails = array_values(array_unique(preg_split('/[\s,;]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY) ?: array()));
        $valid = array_filter($emails, static fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL) !== false);

        return count($valid) === count($emails) && count($emails) <= self::MAX_EMAILS ? $emails : null;
    }

    /**
     * Tell the moderators that contributions are waiting, at most once by hour for
     * a participation. The email has nothing of the contributions.
     *
     * @param object $participation
     *
     * @return bool was an email sent
     */
    public static function notify($participation): bool
    {
        $emails = self::emails($participation->notify) ?: array();
        $last = $participation->notified;
        if (!$emails || !AlertStore::hasSender() || ($last && strtotime($last) > time() - self::EMAIL_PERIOD)) {
            return false;
        }
        $db = \jDb::getConnection(self::PROFILE);
        $waiting = ' FROM '.$db->prefixTable('lizmap_contribution').' WHERE participation = '.(int) $participation->id
            .' AND status = '.$db->quote(Contribution::PENDING);
        if (!(int) ($db->query('SELECT COUNT(*) AS c'.$waiting.($last ? ' AND created > '.$db->quote($last) : ''))->fetch()->c ?? 0)) {
            return false;
        }
        $count = (int) ($db->query('SELECT COUNT(*) AS c'.$waiting)->fetch()->c ?? 0);
        // Before the email: a mail server which does not answer does not slow down all the visitors
        $db->exec('UPDATE '.$db->prefixTable('lizmap_participation').' SET notified = '.$db->quote(date('Y-m-d H:i:s'))
            .' WHERE id = '.(int) $participation->id);

        try {
            $mail = new \jMailer();
            $mail->Subject = \lizmap::getServices()->appName.' - '.\jLocale::get('view~default.participation.mail.subject', array($count));
            $mail->Body = implode("\n\n", array(
                \jLocale::get('view~default.participation.mail.body', array($participation->title, $count)),
                \jUrl::getFull('view~participation:moderate', array('id' => $participation->id)),
                \jLocale::get('view~default.participation.mail.why'),
            ))."\n";
            foreach ($emails as $email) {
                $mail->addAddress($email);
            }
            $mail->addCustomHeader('Auto-Submitted', 'auto-generated');

            return $mail->send();
        } catch (\Throwable $e) {
            \jLog::log('Participation, email not sent: '.$e->getMessage(), 'lizmapadmin');

            return false;
        }
    }

    /**
     * Tell about the contributions received less than one hour after the last email.
     */
    public static function notifyAll(): void
    {
        try {
            if (!(new ModulesConfig())->isEnabled('participation')) {
                return;
            }
            self::ensureInstalled();
            foreach (self::all() as $participation) {
                self::notify($participation);
            }
        } catch (\Throwable $e) {
            \jLog::log('Participation: '.$e->getMessage(), 'lizmapadmin');
        }
    }

    /**
     * The contributions of a page of the moderation.
     *
     * @param int    $participation
     * @param string $status
     * @param string $search        a text, or the number of a contribution
     * @param string $category      all of them when it is empty
     * @param int    $page
     *
     * @return array{count: int, page: int, pages: int, records: object[]}
     */
    public static function search($participation, $status, $search, $category, $page): array
    {
        $db = \jDb::getConnection(self::PROFILE);
        $sql = ' FROM '.$db->prefixTable('lizmap_contribution').' WHERE participation = '.(int) $participation
            .' AND status = '.$db->quote($status);
        if ($category !== '') {
            $sql .= ' AND category = '.$db->quote($category);
        }
        if ($search !== '') {
            $like = 'LIKE LOWER('.$db->quote('%'.preg_replace('/[!%_]/', '!$0', $search).'%').") ESCAPE '!'";
            $sql .= ' AND (LOWER(text) '.$like.' OR LOWER(published_text) '.$like.' OR LOWER(answer) '.$like
                .(preg_match('/^\d{1,9}$/', $search) ? ' OR id = '.(int) $search : '').')';
        }
        $count = (int) ($db->query('SELECT COUNT(*) AS c'.$sql)->fetch()->c ?? 0);
        $pages = max(1, (int) ceil($count / self::PAGE));
        // The last contribution of the last page was perhaps just moderated
        $page = min(max(1, (int) $page), $pages);
        $records = array();
        foreach ($db->limitQuery('SELECT id'.$sql.' ORDER BY id', ($page - 1) * self::PAGE, self::PAGE)->fetchAll() as $record) {
            $records[] = self::contributionDao()->get($record->id);
        }

        return array('count' => $count, 'page' => $page, 'pages' => $pages, 'records' => array_values(array_filter($records)));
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
     * @param string $version the date of the decision the moderator saw, from version()
     *
     * @return null|string why nothing was changed: invalid (or unknown contribution) or conflict
     */
    public static function moderate($id, $status, $text, $answer, $version): ?string
    {
        $record = self::contributionDao()->get((int) $id);
        $text = Contribution::text($text);
        $answer = Contribution::text($answer);
        if (!$record || !in_array($status, Contribution::STATUSES, true) || $text === ''
            || mb_strlen($text) > Contribution::MAX_TEXT || mb_strlen($answer) > Contribution::MAX_TEXT) {
            return 'invalid';
        }
        if (self::version($record) !== $version) {
            return 'conflict';
        }
        $record->status = $status;
        $record->publishedText = $text === $record->text ? null : $text;
        $record->answer = $answer;
        $record->moderator = \jAuth::getUserSession()->login;
        $record->moderated = date('Y-m-d H:i:s');
        self::contributionDao()->update($record);

        return null;
    }

    /**
     * What changes each time a moderator decides about a contribution.
     *
     * @param object $record
     */
    public static function version($record): string
    {
        return $record->status.' '.$record->moderator.' '.substr((string) $record->moderated, 0, 19);
    }

    /**
     * Publish or refuse several contributions, with their texts as they are.
     *
     * @param array<int|string, mixed> $versions the version seen by the moderator, by identifier
     * @param string                   $status
     *
     * @return array{done: int, skipped: int} skipped: changed or deleted by somebody else
     */
    public static function moderateAll(array $versions, $status): array
    {
        $result = array('done' => 0, 'skipped' => 0);
        foreach (array_slice($versions, 0, self::PAGE, true) as $id => $version) {
            $record = self::contributionDao()->get((int) $id);
            $error = $record
                ? self::moderate((int) $id, $status, $record->publishedText ?? $record->text, (string) $record->answer, $version) : 'invalid';
            ++$result[$error === null ? 'done' : 'skipped'];
        }

        return $result;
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
        $flag = \jApp::tempPath('lizmap_participation3.created');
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
        $isSqlite = $db->dbms === 'sqlite';
        ModuleTables::addColumns($db, 'lizmap_participation', array(
            'retention' => 'integer',
            'private_retention' => 'integer',
            'notify' => 'text',
            'notified' => $isSqlite ? 'text' : 'timestamp',
        ));
    }
}
