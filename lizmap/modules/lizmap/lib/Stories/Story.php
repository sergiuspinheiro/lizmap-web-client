<?php

/**
 * Content of a story map: a text in steps, each one with a view of a map.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\Stories;

class Story
{
    /** Maximum number of steps of a story */
    public const MAX_STEPS = 60;

    /** Maximum size of the picture of a step, in bytes */
    public const MAX_IMAGE_SIZE = 2097152;

    /** The image types accepted, with the ones getimagesize() gives */
    public const IMAGE_TYPES = array(
        IMAGETYPE_JPEG => 'image/jpeg',
        IMAGETYPE_PNG => 'image/png',
        IMAGETYPE_WEBP => 'image/webp',
    );

    /** Maximum lengths of the texts, in characters */
    protected const MAX_TITLE = 200;
    protected const MAX_LINE = 500;
    protected const MAX_TEXT = 6000;
    protected const MAX_VIEW = 8000;

    /**
     * Check the content sent by the editor and keep only what is known.
     *
     * The texts are plain texts: they must be escaped when they are displayed.
     *
     * @param mixed $data the decoded content
     *
     * @return array the content, empty() is never true for a valid one
     *
     * @throws \InvalidArgumentException when the content cannot be saved
     */
    public static function normalize($data): array
    {
        if (!is_array($data)) {
            throw new \InvalidArgumentException('Invalid content');
        }
        $steps = $data['steps'] ?? array();
        if (!is_array($steps) || count($steps) > self::MAX_STEPS) {
            throw new \InvalidArgumentException('Invalid steps');
        }

        return array(
            'summary' => self::text($data['summary'] ?? '', self::MAX_LINE * 2),
            'credits' => self::text($data['credits'] ?? '', self::MAX_LINE * 2),
            'steps' => array_map(array(self::class, 'normalizeStep'), array_values($steps)),
        );
    }

    /**
     * @param mixed $value
     *
     * @return string the title of a story
     *
     * @throws \InvalidArgumentException when it is empty or too long
     */
    public static function title($value): string
    {
        $title = self::text($value, self::MAX_TITLE);
        if ($title === '') {
            throw new \InvalidArgumentException('Title required');
        }

        return $title;
    }

    /**
     * @param mixed $step
     *
     * @throws \InvalidArgumentException
     */
    protected static function normalizeStep($step): array
    {
        if (!is_array($step)) {
            throw new \InvalidArgumentException('Invalid step');
        }

        $image = null;
        if (!empty($step['image'])) {
            $id = $step['image']['id'] ?? null;
            if (!self::isImageId($id)) {
                throw new \InvalidArgumentException('Invalid image');
            }
            $image = array('id' => $id, 'alt' => self::text($step['image']['alt'] ?? '', self::MAX_LINE));
        }

        $url = self::text($step['link']['url'] ?? '', 2000);
        if ($url !== '' && !self::isWebUrl($url)) {
            throw new \InvalidArgumentException('Invalid link');
        }

        return array(
            'title' => self::text($step['title'] ?? '', self::MAX_TITLE),
            'text' => self::text($step['text'] ?? '', self::MAX_TEXT),
            'note' => self::text($step['note'] ?? '', self::MAX_LINE * 2),
            'source' => self::text($step['source'] ?? '', self::MAX_LINE),
            'link' => array('label' => self::text($step['link']['label'] ?? '', self::MAX_TITLE), 'url' => $url),
            'image' => $image,
            'map' => empty($step['map']) ? null : self::normalizeMap($step['map']),
        );
    }

    /**
     * @param mixed $map
     *
     * @throws \InvalidArgumentException
     */
    protected static function normalizeMap($map): array
    {
        $repository = $map['repository'] ?? null;
        $project = $map['project'] ?? null;
        if (!is_string($repository) || !is_string($project) || $repository === '' || $project === ''
            || strlen($repository) > 200 || strlen($project) > 200) {
            throw new \InvalidArgumentException('Invalid map');
        }
        $view = self::text($map['view'] ?? '', self::MAX_VIEW);
        // As the permalink of Lizmap: extent|layers|styles|opacities|base layer
        if ($view !== '' && !preg_match('/^-?\d+(\.\d+)?(,-?\d+(\.\d+)?){3}(\|[^\s"<>]*)?$/', $view)) {
            throw new \InvalidArgumentException('Invalid view');
        }

        return array(
            'repository' => $repository,
            'project' => $project,
            'view' => $view,
            'legend' => !empty($map['legend']),
        );
    }

    /**
     * @param mixed $value
     * @param int   $max   the maximum number of characters
     *
     * @throws \InvalidArgumentException
     */
    protected static function text($value, $max): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            throw new \InvalidArgumentException('Invalid text');
        }
        $value = trim(str_replace(array("\r\n", "\r"), "\n", $value));
        if (mb_strlen($value) > $max) {
            throw new \InvalidArgumentException('Text too long');
        }

        return $value;
    }

    /**
     * @param string $url
     */
    protected static function isWebUrl($url): bool
    {
        return (bool) preg_match('#^https?://[^\s/"<>]+[^\s"<>]*$#i', $url);
    }

    /**
     * @param mixed $id
     */
    public static function isImageId($id): bool
    {
        return is_string($id) && preg_match('/^[0-9a-f]{32}$/', $id);
    }

    /**
     * The paragraphs of a text, separated by empty lines or line breaks.
     *
     * @param string $text
     *
     * @return string[]
     */
    public static function paragraphs($text): array
    {
        return preg_split('/\s*\n\s*/', trim((string) $text), -1, PREG_SPLIT_NO_EMPTY) ?: array();
    }

    /**
     * The identifiers of the images used by a content.
     *
     * @param array $content a normalized content
     *
     * @return string[]
     */
    public static function images(array $content): array
    {
        return array_values(array_filter(array_map(
            static fn ($step) => $step['image']['id'] ?? null,
            $content['steps'] ?? array(),
        )));
    }

    /**
     * The maps used by a content.
     *
     * @param array $content a normalized content
     *
     * @return string[] the maps, as repository/project
     */
    public static function maps(array $content): array
    {
        $maps = array();
        foreach ($content['steps'] ?? array() as $step) {
            if ($step['map']) {
                $maps[] = $step['map']['repository'].'/'.$step['map']['project'];
            }
        }

        return array_values(array_unique($maps));
    }

    /**
     * The type of an image, read from its content.
     *
     * @param string $binary the content of the file
     *
     * @return null|string the MIME type, null when the image is not accepted
     */
    public static function imageType($binary): ?string
    {
        if ($binary === '' || strlen($binary) > self::MAX_IMAGE_SIZE) {
            return null;
        }
        $size = @getimagesizefromstring($binary);

        return $size ? (self::IMAGE_TYPES[$size[2]] ?? null) : null;
    }
}
