<?php

/**
 * Command installing the file with the places of the IP addresses.
 *
 * @author    3liz
 * @copyright 2027 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\Commands;

use GuzzleHttp\Client;
use Jelix\Scripts\ModuleCommandAbstract;
use Lizmap\Logger\IpLocator;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class LogsGeoIp extends ModuleCommandAbstract
{
    /** A new file every month, licence CC BY 4.0 */
    protected const URL = 'https://download.db-ip.com/free/dbip-city-lite-%s.mmdb.gz';

    protected function configure()
    {
        $this
            ->setName('logs:geoip')
            ->setDescription('Install or update the places of the IP addresses, for the map of the log statistics')
            ->setHelp('Without a file, downloads "IP to City Lite" of DB-IP (about 120 MB, licence CC BY 4.0). Nothing is sent: the addresses of the log are then located on this server. Run it again from time to time to update the places.')
            ->addArgument('file', InputArgument::OPTIONAL, 'A file already downloaded, in the MMDB format with the cities, compressed (.gz) or not')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $target = IpLocator::sitePath();
        \jFile::createDir(dirname($target));
        $archive = $target.'.download';
        $new = $target.'.new';

        try {
            $file = $input->getArgument('file');
            if (!$file) {
                $this->download($archive, $output);
                $file = $archive;
            }
            $this->uncompress($file, $new);
            $type = (new IpLocator($new))->databaseType();
            if (stripos($type, 'city') === false) {
                throw new \RuntimeException('The file has no cities: '.$type);
            }
            // The pages use the old file until the new one is complete
            if (!rename($new, $target)) {
                throw new \RuntimeException('The file cannot be written: '.$target);
            }
        } catch (\Exception $e) {
            $output->writeln('<error>'.$e->getMessage().'</error>');

            return 1;
        } finally {
            foreach (array($archive, $new) as $path) {
                if (file_exists($path)) {
                    unlink($path);
                }
            }
        }
        $output->writeln('Installed: '.$type.', '.$target);

        return 0;
    }

    /**
     * Download the file of this month, or of the last one when it is not ready.
     */
    protected function download(string $path, OutputInterface $output): void
    {
        $client = new Client(array('http_errors' => false, 'connect_timeout' => 20));
        $status = 0;
        foreach (array('first day of this month', 'first day of last month') as $month) {
            $url = sprintf(self::URL, (new \DateTime($month))->format('Y-m'));
            $output->writeln('Downloading '.$url);
            $status = $client->request('GET', $url, array('sink' => $path))->getStatusCode();
            if ($status === 200) {
                return;
            }
        }

        throw new \RuntimeException('The download failed, HTTP status '.$status);
    }

    protected function uncompress(string $from, string $to): void
    {
        // gzopen also reads the files which are not compressed
        $in = is_readable($from) ? gzopen($from, 'rb') : false;
        $out = fopen($to, 'wb');
        if (!$in || !$out) {
            throw new \RuntimeException('The file cannot be read: '.$from);
        }
        while (!gzeof($in)) {
            $data = gzread($in, 1 << 20);
            if ($data === false || fwrite($out, $data) !== strlen($data)) {
                throw new \RuntimeException('The file cannot be uncompressed: the download is not complete or the disk is full');
            }
        }
        gzclose($in);
        fclose($out);
    }
}
