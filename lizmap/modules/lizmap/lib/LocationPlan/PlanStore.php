<?php

/**
 * The location plans being made, kept for an hour in the temporary folder,
 * and the register of the ones issued, with their number.
 *
 * The register never has the name of the applicant nor the purpose: they are
 * only in the document, and in the temporary folder until it is cleaned.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\LocationPlan;

class PlanStore
{
    /** Time after which a plan is deleted from the temporary folder, in seconds */
    public const LIFETIME = 3600;

    /** @var string folder of the plans being made */
    protected $tempDir;

    /** @var string folder of the register */
    protected $registerDir;

    /**
     * @param string $tempDir     folder of the plans being made
     * @param string $registerDir folder of the register
     */
    public function __construct($tempDir, $registerDir)
    {
        $this->tempDir = rtrim($tempDir, '/').'/';
        $this->registerDir = rtrim($registerDir, '/').'/';
    }

    /**
     * The store of the site.
     */
    public static function ofSite(): self
    {
        return new self(\jApp::tempPath('locationplans/'), \jApp::varPath('location-plans/'));
    }

    /**
     * Keep a new plan and give it the next number of the year. A number is
     * never given twice, even when the plan is not finished.
     *
     * @param string      $owner  the session of the user: nobody else can read the plan
     * @param array       $plan   the data of the plan
     * @param null|string $number the text in place of the number, for a test: it takes no number
     *
     * @return array{id: string, number: string} the id of the plan and its number, e.g. 2026/00012
     */
    public function create($owner, array $plan, $number = null): array
    {
        $this->clean();
        $number ??= $this->nextNumber();
        $id = bin2hex(random_bytes(16));
        self::makeDir($this->tempDir.$id);
        $plan = array('owner' => hash('sha256', (string) $owner), 'number' => $number) + $plan;
        if (file_put_contents($this->tempDir.$id.'/plan.json', (string) json_encode($plan)) === false) {
            throw new \RuntimeException('The location plan cannot be saved in '.$this->tempDir);
        }

        return array('id' => $id, 'number' => $number);
    }

    /**
     * @return string the next number of the year, e.g. 2026/00012
     */
    protected function nextNumber(): string
    {
        $year = date('Y');
        $count = $this->withLock(function () use ($year) {
            $file = $this->registerDir.'counter-'.$year;
            $count = max((int) @file_get_contents($file), $this->lastRegistered($year)) + 1;
            // Written before the number is used
            if (file_put_contents($file, (string) $count) === false) {
                throw new \RuntimeException('The number of the location plan cannot be saved in '.$this->registerDir);
            }

            return $count;
        });

        return sprintf('%s/%05d', $year, $count);
    }

    /**
     * The state of the register, for the administration.
     *
     * @return array{writable: bool, years: array<string, int>} can a document be registered, and the number of documents registered by year, the last one first
     */
    public function state(): array
    {
        $years = array();
        foreach (glob($this->registerDir.'register-*.csv') ?: array() as $file) {
            // Without the names of the columns
            $years[substr(basename($file, '.csv'), 9)] = max(0, count(file($file, FILE_SKIP_EMPTY_LINES) ?: array()) - 1);
        }
        krsort($years);

        return array('writable' => is_dir($this->registerDir) ? is_writable($this->registerDir) : is_writable(dirname($this->registerDir)), 'years' => $years);
    }

    /**
     * The register of a year.
     *
     * @param string $year
     *
     * @return null|string the path of the CSV file, null when there is none
     */
    public function registerPath($year): ?string
    {
        $path = $this->registerDir.'register-'.$year.'.csv';

        return preg_match('/^\d{4}$/', (string) $year) && is_file($path) ? $path : null;
    }

    /**
     * Find a document in the register.
     *
     * @param string $column number or sha256
     * @param string $value
     *
     * @return null|array<string, string> its line, by column
     */
    public function find($column, $value): ?array
    {
        foreach (glob($this->registerDir.'register-*.csv') ?: array() as $file) {
            $handle = @fopen($file, 'r');
            if ($handle === false) {
                throw new \RuntimeException('The register of the location plans cannot be read in '.$this->registerDir);
            }

            try {
                $names = fgetcsv($handle, null, ';', '"', '') ?: array();
                while (($line = fgetcsv($handle, null, ';', '"', '')) !== false) {
                    $entry = count($line) === count($names) ? array_combine($names, $line) : array();
                    if ($value !== '' && ($entry[$column] ?? null) === $value) {
                        return $entry;
                    }
                }
            } finally {
                fclose($handle);
            }
        }

        return null;
    }

    /**
     * @param string $id    the id of a plan
     * @param string $owner the session of the user
     *
     * @return null|array the data of the plan, null when it is unknown or belongs to somebody else
     */
    public function read($id, $owner)
    {
        if (!preg_match('/^[0-9a-f]{32}$/', (string) $id) || (string) $owner === '') {
            return null;
        }
        $plan = json_decode((string) @file_get_contents($this->tempDir.$id.'/plan.json'), true);
        if (!is_array($plan) || !hash_equals((string) $plan['owner'], hash('sha256', (string) $owner))) {
            return null;
        }

        return $plan;
    }

    /**
     * The file of a sheet of a plan.
     *
     * @param string $id    the id of a plan already read
     * @param int    $index the index of the sheet
     */
    public function sheetPath($id, $index): string
    {
        return $this->tempDir.$id.'/sheet-'.(int) $index.'.pdf';
    }

    /**
     * Save a file of a plan, never seen half written.
     *
     * @param string $path    the file
     * @param string $content its content
     */
    public function save($path, $content): void
    {
        if (file_put_contents($path.'.tmp', $content) === false || !rename($path.'.tmp', $path)) {
            throw new \RuntimeException('The location plan cannot be saved in '.$path);
        }
    }

    /**
     * The document of a plan: made and registered the first time, then the same file.
     *
     * @param string     $id    the id of a plan already read
     * @param null|array $entry the line of the register, by column, null for a test, which is not registered
     * @param callable   $make  gives the content of the document
     *
     * @return string the path of the document
     */
    public function document($id, ?array $entry, callable $make): string
    {
        $path = $this->tempDir.$id.'/document.pdf';
        if (is_file($path)) {
            return $path;
        }
        $content = $make();

        return $this->withLock(function () use ($path, $content, $entry) {
            if (!is_file($path)) {
                $this->save($path, $content);
                if ($entry !== null) {
                    $this->register($entry + array('sha256' => hash('sha256', $content)));
                }
            }

            return $path;
        });
    }

    /**
     * The last number in the register of a year: the numbers go on when the
     * counter is lost, or older than the register after a restoration.
     *
     * @param string $year the year
     */
    protected function lastRegistered($year): int
    {
        $file = $this->registerDir.'register-'.$year.'.csv';
        if (!is_file($file)) {
            return 0;
        }
        $handle = @fopen($file, 'r');
        if ($handle === false) {
            throw new \RuntimeException('The register of the location plans cannot be read in '.$this->registerDir);
        }
        $last = 0;
        $column = array_search('number', fgetcsv($handle, null, ';', '"', '') ?: array(), true);
        while ($column !== false && ($line = fgetcsv($handle, null, ';', '"', '')) !== false) {
            if (preg_match('~^'.$year.'/(\d+)$~', (string) ($line[$column] ?? ''), $match)) {
                $last = max($last, (int) $match[1]);
            }
        }
        fclose($handle);

        return $last;
    }

    /**
     * Add a line to the register of the year, a CSV file.
     *
     * @param array $entry the line, by column
     */
    protected function register(array $entry): void
    {
        $file = $this->registerDir.'register-'.date('Y').'.csv';
        $isNew = !is_file($file);
        $handle = @fopen($file, 'a');
        if ($handle === false) {
            throw new \RuntimeException('The register of the location plans cannot be written in '.$this->registerDir);
        }
        if ($isNew) {
            fputcsv($handle, array_keys($entry), ';', '"', '');
        }
        fputcsv($handle, array_map(static function ($value) {
            // A spreadsheet would run a text starting like a formula
            return is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
        }, $entry), ';', '"', '');
        fclose($handle);
    }

    /**
     * @param callable $work done by one request at a time
     *
     * @return mixed what it gives
     */
    protected function withLock(callable $work)
    {
        self::makeDir($this->registerDir);
        $lock = @fopen($this->registerDir.'lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            throw new \RuntimeException('The register of the location plans cannot be written in '.$this->registerDir);
        }

        try {
            return $work();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * @param string $dir
     */
    protected static function makeDir($dir): void
    {
        if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
            throw new \RuntimeException('The folder '.$dir.' cannot be created');
        }
    }

    /**
     * Delete the plans older than LIFETIME.
     */
    public function clean(): int
    {
        $count = 0;
        foreach (glob($this->tempDir.'*/plan.json') ?: array() as $file) {
            if (filemtime($file) < time() - self::LIFETIME) {
                array_map('unlink', glob(dirname($file).'/*') ?: array());
                @rmdir(dirname($file));
                ++$count;
            }
        }

        return $count;
    }
}
