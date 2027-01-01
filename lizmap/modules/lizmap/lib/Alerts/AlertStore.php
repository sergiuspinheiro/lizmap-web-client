<?php

/**
 * Alerts by email: the layers watched, the subscriptions and the settings, saved in the database.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\Alerts;

use Lizmap\App\ModuleProjects;
use Lizmap\App\ModulesConfig;
use Lizmap\App\ModuleTables;
use Lizmap\Project\Project;
use Lizmap\Request\SiteInfo;

class AlertStore
{
    /** Right to choose the layers watched and the text about the personal data */
    public const RIGHT = 'lizmap.admin.alerts.manage';

    /** Database profile of the users tables */
    public const PROFILE = 'jauth';

    /**
     * Is the module enabled for the current user.
     */
    public static function isEnabled(): bool
    {
        return (new ModulesConfig())->isEnabledFor('alerts', null, null, \jAuth::isConnected());
    }

    /**
     * Can the current user manage the alerts.
     */
    public static function canManage(): bool
    {
        return \jAuth::isConnected() && \jAcl2::check(self::RIGHT);
    }

    /**
     * Can a visitor subscribe: the visitor must be told what is done with the
     * personal data, and there must be something to watch and a way to send emails.
     */
    public static function isOpen(): bool
    {
        return self::isEnabled() && self::setting('privacy') !== '' && self::setting('subscriptionUrl') !== ''
            && self::hasSender() && count(self::availableSources()) > 0;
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

            return self::canManage() || self::isOpen();
        } catch (\Throwable $e) {
            \jLog::log('Alerts: '.$e->getMessage(), 'lizmapadmin');

            return false;
        }
    }

    /**
     * Is there a valid address to send the emails from.
     */
    public static function hasSender(): bool
    {
        $email = (string) (\jApp::config()->mailer['webmasterEmail'] ?? '');

        return $email !== 'root@localhost' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * A project, if the current user can see it and if its layers can be watched.
     *
     * @param string $repository
     * @param string $projectKey
     *
     * @return null|Project
     */
    public static function project($repository, $projectKey)
    {
        return ModuleProjects::get('alerts', $repository, $projectKey);
    }

    /**
     * The layers of a project which can be watched: vector layers published in WFS.
     *
     * @param Project $project
     *
     * @return array<string, array> the layer, as SiteInfo::layers() gives it, by name
     */
    public static function layers($project): array
    {
        $layers = array();
        foreach ($project->getUpdatedConfig()->layers as $name => $config) {
            if (($config->type ?? '') !== 'layer' || !in_array($config->geometryType ?? '', array('point', 'line', 'polygon'), true)) {
                continue;
            }
            $layer = SiteInfo::layer($name, $config);
            if ($project->findLayerByTypeName($layer['typeName'])) {
                $layers[$layer['name']] = $layer;
            }
        }

        return $layers;
    }

    /**
     * @return object[] the records of the layers watched
     */
    public static function sources(): array
    {
        return iterator_to_array(self::sourceDao()->findAllByLabel(), false);
    }

    /**
     * The layers watched the current user can choose.
     *
     * @return object[]
     */
    public static function availableSources(): array
    {
        return array_values(array_filter(self::sources(), static function ($source) {
            return self::project($source->repository, $source->project) !== null;
        }));
    }

    /**
     * Watch a layer.
     *
     * @param string $repository
     * @param string $project
     * @param string $layer      the name of the layer
     * @param string $label      the theme shown to the visitors
     *
     * @return bool false when it cannot be watched
     */
    public static function addSource($repository, $project, $layer, $label): bool
    {
        $label = trim(strip_tags($label));
        $lizmapProject = self::project($repository, $project);
        if ($label === '' || mb_strlen($label) > 200 || !$lizmapProject || !isset(self::layers($lizmapProject)[$layer])) {
            return false;
        }
        $record = \jDao::createRecord('lizmap~alertsource', self::PROFILE);
        $record->repository = $repository;
        $record->project = $project;
        $record->layer = $layer;
        $record->label = $label;
        self::sourceDao()->insert($record);

        return true;
    }

    /**
     * @param int $id
     */
    public static function deleteSource($id): void
    {
        self::db()->exec('DELETE FROM lizmap_alert_seen WHERE source = '.(int) $id);
        self::sourceDao()->delete((int) $id);
    }

    /**
     * @param object $source the record of a layer watched
     * @param string $result what was done, a key of view~default.alerts.result.*
     */
    public static function setResult($source, $result): void
    {
        $source->lastRun = date('Y-m-d H:i:s');
        $source->lastResult = $result;
        self::sourceDao()->update($source);
    }

    /**
     * @param int $source
     *
     * @return string[] the identifiers of the features already seen
     */
    public static function seen($source): array
    {
        $keys = array();
        foreach (self::db()->query('SELECT feature FROM lizmap_alert_seen WHERE source = '.(int) $source) as $record) {
            $keys[] = $record->feature;
        }

        return $keys;
    }

    /**
     * Save together what has to be sent and what was seen: a feature is neither lost nor sent twice.
     *
     * @param int                $source
     * @param string[]           $new     the identifiers of the new features
     * @param string[]           $removed the identifiers of the features removed
     * @param array<int, string> $pending what is waiting to be sent, by subscription
     */
    public static function saveSeen($source, array $new, array $removed, array $pending = array()): void
    {
        $db = self::db();
        $source = (int) $source;
        $db->beginTransaction();

        try {
            foreach (array_chunk($new, 500) as $keys) {
                $db->exec('INSERT INTO lizmap_alert_seen (source, feature) VALUES '.implode(', ', array_map(
                    static fn ($key) => '('.$source.', '.$db->quote($key).')',
                    $keys,
                )));
            }
            foreach (array_chunk($removed, 500) as $keys) {
                $db->exec('DELETE FROM lizmap_alert_seen WHERE source = '.$source
                    .' AND feature IN ('.implode(', ', array_map(array($db, 'quote'), $keys)).')');
            }
            foreach ($pending as $id => $json) {
                self::subscriptionDao()->setPending($id, $json);
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();

            throw $e;
        }
    }

    /**
     * Save a subscription, to be confirmed.
     *
     * @param array $values the values, from Subscription::normalize()
     *
     * @return null|object the record, null when the address has too many subscriptions
     */
    public static function subscribe(array $values)
    {
        $dao = self::subscriptionDao();
        $dao->deleteExpired(date('Y-m-d H:i:s'));
        if ($dao->countByEmail($values['email'], 0) >= Subscription::MAX_PENDING_BY_EMAIL
            || $dao->countByEmail($values['email'], 1) >= Subscription::MAX_BY_EMAIL) {
            return null;
        }
        $record = \jDao::createRecord('lizmap~alertsubscription', self::PROFILE);
        $record->email = $values['email'];
        $record->lon = $values['lon'];
        $record->lat = $values['lat'];
        $record->radius = $values['radius'];
        $record->sources = implode(',', $values['sources']);
        $record->locale = \jApp::config()->locale;
        $record->token = bin2hex(random_bytes(24));
        $record->confirmed = 0;
        $record->created = date('Y-m-d H:i:s');
        $record->expires = date('Y-m-d H:i:s', strtotime(Subscription::CONFIRMATION_DELAY));
        $dao->insert($record);

        return $record;
    }

    /**
     * Delete the subscriptions expired or never confirmed.
     *
     * @return int their number
     */
    public static function clean(): int
    {
        return ModuleTables::exists(self::db(), 'lizmap_alert_subscription')
            ? (int) self::subscriptionDao()->deleteExpired(date('Y-m-d H:i:s')) : 0;
    }

    /**
     * @param mixed $token
     *
     * @return null|object the record of the subscription
     */
    public static function subscription($token)
    {
        $record = Subscription::isToken($token) ? self::subscriptionDao()->getByToken($token) : null;

        return $record && $record->expires >= date('Y-m-d H:i:s') ? $record : null;
    }

    /**
     * @param string $token
     */
    public static function confirm($token): void
    {
        self::subscriptionDao()->confirm($token, date('Y-m-d H:i:s', strtotime(Subscription::DURATION)));
    }

    /**
     * Keep a subscription for the same time as a new one.
     *
     * @param string $token
     */
    public static function renew($token): void
    {
        self::subscriptionDao()->renew($token, date('Y-m-d H:i:s', strtotime(Subscription::DURATION)));
    }

    /**
     * Delete a subscription, with its personal data.
     *
     * @param mixed $token
     */
    public static function unsubscribe($token): void
    {
        if (Subscription::isToken($token)) {
            self::subscriptionDao()->deleteByToken($token);
        }
    }

    /**
     * @param string $name privacy, subscriptionUrl or mapUrl
     */
    public static function setting($name): string
    {
        $record = \jDao::get('lizmap~alertsetting', self::PROFILE)->get($name);

        return $record ? $record->value : '';
    }

    /**
     * @param string $name
     * @param string $value
     */
    public static function setSetting($name, $value): void
    {
        $dao = \jDao::get('lizmap~alertsetting', self::PROFILE);
        $record = $dao->get($name);
        if ($record) {
            $record->value = $value;
            $dao->update($record);

            return;
        }
        $record = \jDao::createRecord('lizmap~alertsetting', self::PROFILE);
        $record->name = $name;
        $record->value = $value;
        $dao->insert($record);
    }

    protected static function db()
    {
        return \jDb::getConnection(self::PROFILE);
    }

    protected static function sourceDao()
    {
        return \jDao::get('lizmap~alertsource', self::PROFILE);
    }

    public static function subscriptionDao()
    {
        return \jDao::get('lizmap~alertsubscription', self::PROFILE);
    }

    /**
     * Create the tables and the right, once, when the module is used.
     */
    public static function ensureInstalled(): void
    {
        $flag = \jApp::tempPath('lizmap_alert2.created');
        if (file_exists($flag)) {
            return;
        }
        $db = self::db();
        $file = \jApp::getModulePath('lizmap').'/install/sql/lizmapalert.'.$db->dbms.'.sql';
        if (file_exists($file)) {
            $db->tools()->execSQLScript($file);
        }
        ModuleTables::addColumns($db, 'lizmap_alert_subscription', array('reminded' => 'integer'));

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
