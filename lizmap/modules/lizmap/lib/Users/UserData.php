<?php

/**
 * What the modules keep for a user, deleted with the account.
 *
 * @author    3liz
 * @copyright 2027 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\Users;

use Lizmap\App\DataCleaner;
use Lizmap\App\ModulesConfig;
use Lizmap\Import\SharedServices;

class UserData
{
    /** Database profile of the users tables */
    protected const PROFILE = 'jauth';

    /**
     * Delete the data of a user. The next account with the same login must not
     * find them. What the user did for the organisation is kept: story maps,
     * moderation of the participations and log.
     *
     * An error is logged: the account is deleted anyway.
     *
     * @param string $login
     */
    public static function delete($login): void
    {
        $login = (string) $login;
        if ($login === '') {
            return;
        }
        foreach (array(
            static fn () => self::deleteViews(\jDb::getConnection(self::PROFILE), $login),
            static fn () => self::deleteFrom(\jDb::getConnection(self::PROFILE), 'lizmap_user_import', $login),
            static fn () => self::deleteFrom(\jDb::getConnection(self::PROFILE), 'lizmap_user_service', $login),
            static fn () => self::deleteFrom(\jDb::getConnection(), 'geobookmark', $login),
            static fn () => (new ModulesConfig())->removeUser($login),
            static fn () => (new SharedServices())->removeUser($login),
        ) as $delete) {
            try {
                $delete();
            } catch (\Throwable $e) {
                \jLog::log('The data of a deleted user were not all deleted: '.$e->getMessage(), 'lizmapadmin');
            }
        }
    }

    /**
     * Delete the views of a user with their recipients, and the views received.
     *
     * @param \jDbConnection $db
     * @param string         $login
     */
    public static function deleteViews($db, $login): void
    {
        $user = $db->quote($login);
        if (DataCleaner::hasTable($db, 'lizmap_map_view_share')) {
            $shares = $db->prefixTable('lizmap_map_view_share');
            $db->exec('DELETE FROM '.$shares.' WHERE target_type = \'user\' AND target = '.$user);
            $db->exec('DELETE FROM '.$shares.' WHERE view_id IN (SELECT id FROM '
                .$db->prefixTable('lizmap_map_view').' WHERE usr_login = '.$user.')');
        }
        self::deleteFrom($db, 'lizmap_map_view', $login);
    }

    /**
     * @param \jDbConnection $db
     * @param string         $table
     * @param string         $login
     */
    public static function deleteFrom($db, $table, $login): void
    {
        if (DataCleaner::hasTable($db, $table)) {
            $db->exec('DELETE FROM '.$db->prefixTable($table).' WHERE usr_login = '.$db->quote($login));
        }
    }
}
