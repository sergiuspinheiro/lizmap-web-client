<?php

/**
 * The map views shared by their owner with other users or groups.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\Views;

class ViewSharing
{
    /** Database profile of the users tables */
    public const PROFILE = 'jauth';

    /** Maximum number of users and groups of a view */
    public const MAX_RECIPIENTS = 50;

    /** The right giving the list of the users: its groups can share with everybody */
    protected const USERS_RIGHT = 'auth.users.view';

    /**
     * The groups of a user, without the private one.
     *
     * @param string $login
     *
     * @return array<string, string> the names of the groups by identifier
     */
    public static function groupsOf($login): array
    {
        $ids = \jAcl2DbUserGroup::getGroupsIdByUser($login);

        return array_intersect_key(self::allGroups(), array_flip($ids));
    }

    /**
     * @return array<string, string> the names of the public groups by identifier
     */
    protected static function allGroups(): array
    {
        $groups = array();
        foreach (\jAcl2DbUserGroup::getGroupList() as $group) {
            $groups[$group->id_aclgrp] = $group->name;
        }

        return $groups;
    }

    /**
     * The groups the current user can share a view with: its own ones, or all
     * of them for the users who can already see the list of the users.
     *
     * @param string $login the current user
     *
     * @return array<string, string> the names of the groups by identifier
     */
    public static function groupsFor($login): array
    {
        return \jAcl2::check(self::USERS_RIGHT) ? self::allGroups() : self::groupsOf($login);
    }

    /**
     * Can a user share a view with a recipient. A login is accepted only
     * for a member of the same groups: the others could be guessed.
     *
     * @param string                $login           the owner of the view
     * @param string                $type            user or group
     * @param string                $target          login or identifier of the group
     * @param array<string, string> $groups          the groups the owner can share with
     * @param array<string, string> $recipientGroups the groups of the recipient, when it is a user
     */
    public static function canShareWith($login, $type, $target, array $groups, array $recipientGroups): bool
    {
        if ($type === 'group') {
            return array_key_exists($target, $groups);
        }

        return $type === 'user' && $target !== '' && $target !== $login
            && count(array_intersect_key($recipientGroups, $groups)) > 0;
    }

    /**
     * The views of a map shared with a user, or with one of its groups.
     *
     * @param string $login
     * @param string $map
     *
     * @return list<array{id: int, name: string, owner: string, direct: bool}> direct: shared with the user itself
     */
    public static function sharedWith($login, $map): array
    {
        $conditions = \jDao::createConditions();
        $conditions->addCondition('map', '=', $map);
        $conditions->addCondition('owner', '!=', $login);
        self::addRecipient($conditions, $login);
        $conditions->addItemOrder('name', 'asc');
        $views = array();
        foreach (self::dao()->findBy($conditions) as $share) {
            $id = (int) $share->viewId;
            $views[$id] = array(
                'id' => $id,
                'name' => $share->name,
                'owner' => $share->owner,
                'direct' => $share->type === 'user' || ($views[$id]['direct'] ?? false),
            );
        }

        return array_values($views);
    }

    /**
     * Is a view shared with a user, or with one of its groups.
     *
     * @param int    $viewId
     * @param string $login
     */
    public static function isSharedWith($viewId, $login): bool
    {
        $conditions = \jDao::createConditions();
        $conditions->addCondition('viewId', '=', (int) $viewId);
        self::addRecipient($conditions, $login);

        return self::dao()->countBy($conditions) > 0;
    }

    /**
     * @param \jDaoConditions $conditions
     * @param string          $login
     */
    protected static function addRecipient($conditions, $login): void
    {
        $conditions->startGroup('OR');
        $conditions->startGroup('AND');
        $conditions->addCondition('type', '=', 'user');
        $conditions->addCondition('target', '=', $login);
        $conditions->endGroup();
        foreach (array_keys(self::groupsOf($login)) as $group) {
            $conditions->startGroup('AND');
            $conditions->addCondition('type', '=', 'group');
            $conditions->addCondition('target', '=', (string) $group);
            $conditions->endGroup();
        }
        $conditions->endGroup();
    }

    /**
     * The recipients of a view.
     *
     * @param int $viewId
     *
     * @return list<array{type: string, target: string, label: string}>
     */
    public static function recipients($viewId): array
    {
        $groups = self::allGroups();
        $recipients = array();
        foreach (self::dao()->findByView($viewId) as $share) {
            $recipients[] = array(
                'type' => $share->type,
                'target' => $share->target,
                'label' => $share->type === 'group' ? ($groups[$share->target] ?? $share->target) : $share->target,
            );
        }

        return $recipients;
    }

    /**
     * Share a view. Nothing changes when it is already shared with the recipient.
     *
     * @param int    $viewId
     * @param string $type   user or group
     * @param string $target login or identifier of the group
     *
     * @return bool false when the view has too many recipients
     */
    public static function add($viewId, $type, $target): bool
    {
        $recipients = self::recipients($viewId);
        foreach ($recipients as $recipient) {
            if ($recipient['type'] === $type && $recipient['target'] === $target) {
                return true;
            }
        }
        if (count($recipients) >= self::MAX_RECIPIENTS) {
            return false;
        }
        $share = \jDao::createRecord('lizmap~mapviewshare', self::PROFILE);
        $share->viewId = (int) $viewId;
        $share->type = $type;
        $share->target = $target;
        self::dao()->insert($share);

        return true;
    }

    /**
     * @param int    $viewId
     * @param string $type   user or group
     * @param string $target login or identifier of the group
     */
    public static function remove($viewId, $type, $target): void
    {
        self::dao()->deleteShare($viewId, $type, $target);
    }

    /**
     * Remove all the recipients of a view, before it is deleted.
     *
     * @param int $viewId
     */
    public static function removeAll($viewId): void
    {
        self::dao()->deleteByView($viewId);
    }

    /**
     * The configuration of a view given to its recipients: without the files
     * of the profile of its owner, which nobody else can read, and without
     * the external services having a password or a key in their URL.
     *
     * @param array $config the configuration of the view
     *
     * @return array{config: array, removed: int} the configuration, and the number of layers removed
     */
    public static function sharedConfig(array $config): array
    {
        $imports = is_array($config['imports'] ?? null) ? $config['imports'] : array();
        $external = is_array($config['external'] ?? null) ? $config['external'] : array();
        $kept = array_values(array_filter($external, static function ($layer) {
            $url = is_array($layer) ? ($layer['url'] ?? null) : null;

            return is_string($url) && !self::hasSecret($url);
        }));
        $removed = count($imports) + count($external) - count($kept);

        return array('config' => array('imports' => array(), 'external' => $kept) + $config, 'removed' => $removed);
    }

    /**
     * Does an address give a password or a personal key.
     *
     * @param string $url
     */
    public static function hasSecret($url): bool
    {
        $parts = parse_url($url);
        if (!is_array($parts) || isset($parts['user']) || isset($parts['pass'])) {
            return true;
        }
        foreach (explode('&', str_replace('&amp;', '&', ($parts['query'] ?? '').'&'.($parts['fragment'] ?? ''))) as $pair) {
            list($name, $value) = explode('=', $pair, 2) + array('', '');
            // api_key, api-key and apiKey are the same
            $name = preg_replace('/[^a-z]/', '', strtolower(urldecode($name)));
            if ($value !== '' && preg_match('/^(key|sig|auth|pass|pw)$|token|passw|pwd|secret|apikey|accesskey|authkey|userkey|mapkey|licen[cs]ekey|subscriptionkey|signature|credential/', $name)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Create the table on the first use.
     */
    public static function ensureInstalled(): void
    {
        $flag = \jApp::tempPath('lizmap_map_view_share.created');
        if (file_exists($flag)) {
            return;
        }
        $db = \jDb::getConnection(self::PROFILE);
        $file = \jApp::getModulePath('lizmap').'/install/sql/lizmapviewshare.'.$db->dbms.'.sql';
        if (file_exists($file)) {
            $db->tools()->execSQLScript($file);
        }
        file_put_contents($flag, '1');
    }

    protected static function dao()
    {
        return \jDao::get('lizmap~mapviewshare', self::PROFILE);
    }
}
