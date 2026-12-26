<?php

/**
 * Command sending the alerts by email, to be run every day by cron.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\Commands;

use Jelix\FakeServerConf\ApacheMod;
use Jelix\Scripts\ModuleCommandAbstract;
use Lizmap\Alerts\AlertSender;
use Lizmap\Alerts\AlertStore;
use Lizmap\App\ModulesConfig;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class AlertsSend extends ModuleCommandAbstract
{
    protected function configure()
    {
        $this
            ->setName('alerts:send')
            ->setDescription('Look for the new features of the layers watched and send the alerts by email')
            ->setHelp('To be run by cron, for example every day. The first run on a layer only records its features.')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only tell what is new: nothing is saved nor sent')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $req = new \jClassicRequest();
        $fakeServer = new ApacheMod(\jApp::wwwPath(), '/index.php');
        $fakeServer->setHttpRequest($req->getServerURI());

        if (!(new ModulesConfig())->isEnabled('alerts')) {
            $output->writeln('The alerts are not enabled');

            return 0;
        }
        AlertStore::ensureInstalled();

        // Two runs at the same time would send the same emails
        $lock = fopen(\jApp::tempPath('lizmap_alert.lock'), 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            $output->writeln('<error>Already running</error>');

            return 1;
        }
        $sender = new AlertSender(static function ($message) use ($output): void { $output->writeln($message); });

        return $sender->run((bool) $input->getOption('dry-run')) ? 0 : 1;
    }
}
