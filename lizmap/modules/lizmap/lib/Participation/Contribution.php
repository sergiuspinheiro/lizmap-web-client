<?php

/**
 * What a visitor writes in a participation, and what is published of it.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\Participation;

use Lizmap\Request\SiteInfo;

class Contribution
{
    /** Waiting for the moderation */
    public const PENDING = 'pending';

    /** Published */
    public const APPROVED = 'approved';

    /** Not published: only its author can read the answer */
    public const REJECTED = 'rejected';

    public const STATUSES = array(self::PENDING, self::APPROVED, self::REJECTED);

    /** Maximum length of the text and of the answer */
    public const MAX_TEXT = 2000;

    /** Maximum number of categories of a participation */
    public const MAX_CATEGORIES = 20;

    /**
     * Check the values typed by the visitor.
     *
     * @param array    $values     lon, lat, category and text
     * @param string[] $categories the categories of the participation
     *
     * @return null|array{lon: float, lat: float, category: string, text: string} null when they are not valid
     */
    public static function normalize(array $values, array $categories): ?array
    {
        $place = SiteInfo::point($values['lon'] ?? null, $values['lat'] ?? null);
        $text = self::text($values['text'] ?? null);
        $category = $values['category'] ?? '';
        if ($place === null || $text === '' || mb_strlen($text) > self::MAX_TEXT
            || ($categories ? !in_array($category, $categories, true) : $category !== '')) {
            return null;
        }
        list($lon, $lat) = $place['coordinates'];

        return array(
            'lon' => round($lon, 6),
            'lat' => round($lat, 6),
            'category' => $category,
            'text' => $text,
        );
    }

    /**
     * A text without invisible characters nor useless spaces.
     *
     * @param mixed $value
     */
    public static function text($value): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            return '';
        }
        // The bidirectional controls would change the display of the text around
        $value = preg_replace('/[^\P{C}\n\t\x{200D}]/u', '', str_replace(array("\r\n", "\r"), "\n", $value));

        return trim(preg_replace('/\n{3,}/', "\n\n", $value));
    }

    /**
     * The categories, typed one by line.
     *
     * @param null|string $lines
     *
     * @return string[]
     */
    public static function categories($lines): array
    {
        $categories = array();
        foreach (explode("\n", self::text((string) $lines)) as $line) {
            $line = mb_substr(trim($line), 0, 100);
            if ($line !== '' && !in_array($line, $categories, true)) {
                $categories[] = $line;
            }
        }

        return array_slice($categories, 0, self::MAX_CATEGORIES);
    }

    /**
     * Can a participation receive contributions.
     *
     * @param object $participation published, opens and closes (included) as Y-m-d
     * @param string $today         as Y-m-d
     *
     * @return string open, draft, before or after
     */
    public static function period($participation, $today): string
    {
        if (!(int) $participation->published) {
            return 'draft';
        }
        if ($participation->opens && $today < $participation->opens) {
            return 'before';
        }

        return $participation->closes && $today > $participation->closes ? 'after' : 'open';
    }

    /**
     * What everybody can read of a contribution: neither its state nor the text before the moderation.
     *
     * @param object $record
     */
    public static function published($record): array
    {
        return array(
            'id' => (int) $record->id,
            'date' => substr($record->created, 0, 10),
            'category' => $record->category,
            'text' => $record->publishedText ?? $record->text,
            'edited' => self::isEdited($record),
            'answer' => (string) $record->answer,
        );
    }

    /**
     * Was the text changed by the moderation.
     *
     * @param object $record
     */
    public static function isEdited($record): bool
    {
        return $record->publishedText !== null && $record->publishedText !== $record->text;
    }

    /**
     * Everything about a contribution, for the export, without what gives access to it.
     *
     * @param object $record
     */
    public static function exported($record): array
    {
        return array(
            'id' => (int) $record->id,
            'created' => $record->created,
            'category' => $record->category,
            'text' => $record->text,
            'published_text' => $record->status === self::APPROVED ? ($record->publishedText ?? $record->text) : '',
            'status' => $record->status,
            'answer' => (string) $record->answer,
            'moderator' => (string) $record->moderator,
            'moderated' => (string) $record->moderated,
        );
    }

    /**
     * @param iterable $records
     * @param callable $properties gives the properties of a record
     *
     * @return array a GeoJSON collection
     */
    public static function geojson($records, callable $properties): array
    {
        $features = array();
        foreach ($records as $record) {
            $features[] = array(
                'type' => 'Feature',
                'id' => (int) $record->id,
                'geometry' => array('type' => 'Point', 'coordinates' => array((float) $record->lon, (float) $record->lat)),
                'properties' => $properties($record),
            );
        }

        return array('type' => 'FeatureCollection', 'features' => $features);
    }

    /**
     * @param iterable $records
     *
     * @return string a CSV file which a spreadsheet opens without running formulas
     */
    public static function csv($records): string
    {
        $file = fopen('php://temp', 'r+');
        // Without this mark, Excel does not read the accents
        fwrite($file, "\xEF\xBB\xBF");
        $header = false;
        foreach ($records as $record) {
            $row = self::exported($record) + array('lon' => (float) $record->lon, 'lat' => (float) $record->lat);
            if (!$header) {
                fputcsv($file, array_keys($row), ';', '"', '');
                $header = true;
            }
            fputcsv($file, array_map(static function ($value) {
                return is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
            }, $row), ';', '"', '');
        }
        rewind($file);

        return stream_get_contents($file);
    }
}
