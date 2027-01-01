<?php

/**
 * Look for the new features of the layers watched, and send the emails.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\Alerts;

use Lizmap\Project\Project;
use Lizmap\Request\OverlayRequest;
use Lizmap\Request\SiteInfo;

class AlertSender
{
    /**
     * Maximum number of new features of a layer in a run. More is not news but a
     * layer imported again with other identifiers: nobody must receive it.
     */
    public const MAX_NEW = 200;

    /** @var callable receives the messages, for the command */
    protected $log;

    /**
     * @param callable $log receives the messages
     */
    public function __construct(callable $log)
    {
        $this->log = $log;
    }

    /**
     * Look for new features, then send the emails.
     *
     * @param bool $dryRun only tell what would be done
     *
     * @return bool false when something failed
     */
    public function run($dryRun = false): bool
    {
        $ok = true;
        if (!$dryRun) {
            AlertStore::subscriptionDao()->deleteExpired(date('Y-m-d H:i:s'));
        }
        $subscriptions = iterator_to_array(AlertStore::subscriptionDao()->findConfirmed(), false);
        foreach (AlertStore::sources() as $source) {
            try {
                $result = $this->checkSource($source, $subscriptions, $dryRun);
            } catch (\Throwable $e) {
                \jLog::logEx($e, 'error');
                $result = 'error';
            }
            ($this->log)($source->label.': '.$result);
            if (!$dryRun) {
                AlertStore::setResult($source, $result);
            }
            $ok = $ok && preg_match('/^(first|none|new:\d+)$/', $result);
        }

        if ($dryRun) {
            return $ok;
        }
        // Both are always sent
        $sent = $this->sendPending();

        return $this->sendReminders() && $sent && $ok;
    }

    /**
     * Look for the new features of a layer, and who wants to know them.
     *
     * @param object   $source        the record of the layer watched
     * @param object[] $subscriptions the confirmed subscriptions
     * @param bool     $dryRun
     *
     * @return string first, none, new:N, toomany:N, or what prevents the check
     */
    protected function checkSource($source, array $subscriptions, $dryRun): string
    {
        // Nobody is connected here: only what everybody can see is sent
        $project = AlertStore::project($source->repository, $source->project);
        $layer = $project ? (AlertStore::layers($project)[$source->layer] ?? null) : null;
        if (!$layer) {
            return 'forbidden';
        }
        $answer = $this->request($project, $layer)->keys();
        if ($answer['status'] !== 'ok') {
            return $answer['status'];
        }
        $isFirst = $source->lastRun === null;
        $changes = Subscription::compare($answer['keys'], AlertStore::seen($source->id));
        $count = count($changes['new']);
        $pending = array();
        if (!$isFirst && $count > 0 && $count <= self::MAX_NEW) {
            $pending = $this->match($source, $project, $layer, $changes['new'], $subscriptions);
        }
        if (!$dryRun) {
            AlertStore::saveSeen($source->id, $changes['new'], $changes['removed'], $pending);
            // The next layer adds its features to these ones
            foreach ($subscriptions as $subscription) {
                $subscription->pending = $pending[(int) $subscription->id] ?? $subscription->pending;
            }
        }
        if ($pending) {
            ($this->log)($source->label.', subscriptions concerned: '.count($pending));
        }
        if ($isFirst) {
            return 'first';
        }

        return $count === 0 ? 'none' : ($count > self::MAX_NEW ? 'toomany:' : 'new:').$count;
    }

    /**
     * The subscriptions with a new feature in their zone.
     *
     * @param object   $source
     * @param Project  $project
     * @param array    $layer         the layer, from AlertStore::layers()
     * @param string[] $keys          the identifiers of the new features
     * @param object[] $subscriptions
     *
     * @return array<int, string> what is waiting to be sent, by subscription
     */
    protected function match($source, $project, $layer, array $keys, array $subscriptions): array
    {
        $featureIds = implode(',', array_map(static fn ($key) => $layer['typeName'].'.'.$key, $keys));
        $qgisLayer = $project->getLayer($project->findLayerByTypeName($layer['typeName'])->id);
        $cnx = $qgisLayer->getDatasourceConnection();
        $pending = array();
        $subscriptions = array_filter($subscriptions, static function ($subscription) use ($source) {
            return in_array((string) $source->id, explode(',', $subscription->sources), true);
        });
        // One query for everybody, then one for each subscription with something new
        $near = $this->request($project, $layer, $featureIds)->near($subscriptions);
        foreach ($subscriptions as $subscription) {
            if (!in_array((int) $subscription->id, $near, true)) {
                continue;
            }
            $place = array('type' => 'Point', 'coordinates' => array((float) $subscription->lon, (float) $subscription->lat));
            $area = OverlayRequest::area($cnx, array($place), (int) $subscription->radius);
            $result = $this->request($project, $layer, $featureIds)->intersect($area, self::MAX_NEW);
            if ($result['status'] !== 'ok') {
                throw new \RuntimeException('The layer '.$layer['name'].' cannot be read: '.$result['status']);
            }
            if (!$result['features']) {
                continue;
            }
            $texts = SiteInfo::result($layer, $result, $qgisLayer->getDbFieldsInfo()->primaryKeys)['features'];
            $items = array();
            foreach ($result['features'] as $index => $feature) {
                $items[] = array(
                    'source' => $source->label,
                    'text' => Subscription::describe($texts[$index]),
                    'repository' => $source->repository,
                    'project' => $source->project,
                    'extent' => $feature['extent'],
                );
            }
            $pending[(int) $subscription->id] = Subscription::addPending($subscription->pending, $items);
        }

        return $pending;
    }

    /**
     * @param Project $project
     * @param array   $layer      the layer, from AlertStore::layers()
     * @param string  $featureIds only these features
     */
    protected function request($project, $layer, $featureIds = ''): AlertRequest
    {
        return new AlertRequest($project, array(
            'SERVICE' => 'WFS',
            'VERSION' => '1.0.0',
            'REQUEST' => 'GetFeature',
            'TYPENAME' => $layer['typeName'],
            'OUTPUTFORMAT' => 'GeoJSON',
        ) + ($featureIds !== '' ? array('FEATUREID' => $featureIds) : array()), \lizmap::getServices());
    }

    /**
     * Send what is waiting. What cannot be sent stays for the next run.
     *
     * @return bool false when an email was not sent
     */
    protected function sendPending(): bool
    {
        $sent = 0;
        $failed = 0;
        foreach (AlertStore::subscriptionDao()->findConfirmed() as $subscription) {
            if (!$subscription->pending) {
                continue;
            }
            if (self::sendAlert($subscription)) {
                AlertStore::subscriptionDao()->setPending($subscription->id, null);
                ++$sent;
            } else {
                ++$failed;
            }
        }
        ($this->log)($sent.' emails sent, '.$failed.' failed');

        return $failed === 0;
    }

    /**
     * Ask the visitors to renew the subscriptions which end soon.
     *
     * @return bool false when an email was not sent
     */
    protected function sendReminders(): bool
    {
        $ok = true;
        foreach (AlertStore::subscriptionDao()->findConfirmed() as $subscription) {
            if ((int) $subscription->reminded || !Subscription::isEnding($subscription, time())) {
                continue;
            }
            $locale = $subscription->locale;
            $isSent = self::send($subscription, self::text('mail.renew.subject', $locale), array(
                self::text('mail.renew.intro', $locale, array($subscription->radius, substr($subscription->expires, 0, 10))),
                self::url('subscriptionUrl', array('token' => $subscription->token)),
                self::text('mail.renew.ignore', $locale),
            ));
            if ($isSent) {
                AlertStore::subscriptionDao()->setReminded($subscription->id);
            }
            $ok = $ok && $isSent;
        }

        return $ok;
    }

    /**
     * @param object $subscription the record of a subscription
     */
    protected static function sendAlert($subscription): bool
    {
        $locale = $subscription->locale;
        $pending = json_decode($subscription->pending, true);
        $lines = array(self::text('mail.alert.intro', $locale, array($subscription->radius)));
        $source = null;
        foreach ($pending['items'] as $item) {
            if ($item['source'] !== $source) {
                $source = $item['source'];
                $lines[] = mb_strtoupper($source);
            }
            $params = array('repository' => $item['repository'], 'project' => $item['project']);
            $lines[] = '- '.($item['text'] !== '' ? $item['text']."\n  " : '')
                .self::url('mapUrl', $params).Subscription::hash($item['extent']);
        }
        $more = $pending['count'] - count($pending['items']);
        if ($more > 0) {
            $lines[] = self::text('mail.alert.more', $locale, array($more));
        }
        $lines[] = self::text('siteinfo.warning', $locale);

        return self::send($subscription, self::text('mail.alert.subject', $locale), $lines);
    }

    /**
     * Ask to confirm a subscription.
     *
     * @param object $subscription the record of a subscription
     *
     * @return bool false when the email was not sent
     */
    public static function sendConfirmation($subscription): bool
    {
        $locale = $subscription->locale;

        return self::send($subscription, self::text('mail.confirm.subject', $locale), array(
            self::text('mail.confirm.intro', $locale, array($subscription->radius)),
            self::url('subscriptionUrl', array('token' => $subscription->token)),
            self::text('mail.confirm.ignore', $locale),
        ));
    }

    /**
     * @param object   $subscription the record of a subscription
     * @param string   $subject
     * @param string[] $paragraphs
     */
    protected static function send($subscription, $subject, array $paragraphs): bool
    {
        $url = self::url('subscriptionUrl', array('token' => $subscription->token));
        if ($subscription->confirmed) {
            $paragraphs[] = "--\n".self::text('mail.manage', $subscription->locale)."\n".$url;
        }

        try {
            $mail = new \jMailer();
            $mail->Subject = \lizmap::getServices()->appName.' - '.$subject;
            $mail->Body = implode("\n\n", $paragraphs)."\n";
            $mail->addAddress($subscription->email);
            if ($subscription->confirmed) {
                $mail->addCustomHeader('List-Unsubscribe', '<'.$url.'>');
                $mail->addCustomHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            }
            $mail->addCustomHeader('Auto-Submitted', 'auto-generated');

            return $mail->send();
        } catch (\Throwable $e) {
            // Without the address, which would stay in the log after the subscription
            \jLog::log('Alerts, email not sent: '.str_replace($subscription->email, '…', $e->getMessage()), 'lizmapadmin');

            return false;
        }
    }

    /**
     * @param string $key
     * @param string $locale
     * @param array  $args
     */
    protected static function text($key, $locale, $args = array()): string
    {
        return \jLocale::get('view~default.'.$key, $args, $locale);
    }

    /**
     * @param string $setting the setting with the address of the page
     */
    protected static function url($setting, array $params): string
    {
        return AlertStore::setting($setting).'?'.http_build_query($params);
    }
}
