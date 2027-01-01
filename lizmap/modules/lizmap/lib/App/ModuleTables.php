<?php

/**
 * The tables of the modules, created when a module is used the first time.
 *
 * @author    3liz
 * @copyright 2027 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\App;

class ModuleTables
{
    /**
     * Was the table of a module created.
     *
     * @param \jDbConnection $db
     * @param string         $table
     */
    public static function exists($db, $table): bool
    {
        $name = $db->quote($db->prefixTable($table));
        $record = $db->query($db->dbms === 'sqlite'
            ? 'SELECT name AS found FROM sqlite_master WHERE type = \'table\' AND name = '.$name
            : 'SELECT to_regclass('.$name.') AS found')->fetch();

        return is_object($record) && $record->found !== null;
    }

    /**
     * Add the columns of this version to the table of a previous one.
     *
     * @param \jDbConnection        $db
     * @param string                $table
     * @param array<string, string> $columns their types, by name
     */
    public static function addColumns($db, $table, array $columns): void
    {
        $table = $db->prefixTable($table);
        $isSqlite = $db->dbms === 'sqlite';
        $known = $isSqlite ? array_column($db->query('PRAGMA table_info('.$table.')')->fetchAll(), 'name') : array();
        foreach ($columns as $column => $type) {
            if (!in_array($column, $known, true)) {
                $db->exec('ALTER TABLE '.$table.' ADD COLUMN '.($isSqlite ? '' : 'IF NOT EXISTS ').$column.' '.$type);
            }
        }
    }
}
