<?php

/**
 * Command deleting the personal data of the modules when their time is over.
 *
 * @author    3liz
 * @copyright 2027 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\Commands;

use Jelix\Scripts\ModuleCommandAbstract;
use Lizmap\App\DataCleaner;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class ModulesClean extends ModuleCommandAbstract
{
    protected function configure()
    {
        $this
            ->setName('modules:clean')
            ->setDescription('Delete the personal data of the modules when their time is over')
            ->setHelp('Contributions, alerts never confirmed or expired, and temporary location plans. The pages of the site do it at most once by hour: cron is only useful for a site with few visits.')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $result = DataCleaner::run();
        foreach ($result as $module => $count) {
            $output->writeln($module.': '.($count === null ? '<error>error, see the log</error>' : $count.' deleted'));
        }

        return in_array(null, $result, true) ? 1 : 0;
    }
}
