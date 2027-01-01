<?php

/**
 * Delete the personal data of the modules when their time is over.
 *
 * @author    3liz
 * @copyright 2027 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\App;

use Lizmap\Alerts\AlertStore;
use Lizmap\LocationPlan\PlanStore;
use Lizmap\Participation\ParticipationStore;

class DataCleaner
{
    /** Time between two cleanings started by the pages, in seconds */
    protected const PERIOD = 3600;

    /**
     * Clean at most once by hour, from a page: it works without cron.
     */
    public static function runSometimes(): void
    {
        $flag = \jApp::tempPath('lizmap_data_cleaner');
        if (file_exists($flag) && filemtime($flag) > time() - self::PERIOD) {
            return;
        }
        // Before the cleaning: the other pages do not wait for it
        touch($flag);
        self::run();
        ParticipationStore::notifyAll();
    }

    /**
     * An error in a module does not prevent the cleaning of the others.
     *
     * @return array<string, null|int> what was deleted in each module, null for an error
     */
    public static function run(): array
    {
        $result = array();
        foreach (array(
            'participation' => static fn () => ParticipationStore::clean(date('Y-m-d')),
            'alerts' => static fn () => AlertStore::clean(),
            'locationPlan' => static fn () => PlanStore::ofSite()->clean(),
        ) as $module => $clean) {
            try {
                $result[$module] = $clean();
            } catch (\Throwable $e) {
                \jLog::log('Cleaning of the data, '.$module.': '.$e->getMessage(), 'lizmapadmin');
                $result[$module] = null;
            }
        }

        return $result;
    }
}
