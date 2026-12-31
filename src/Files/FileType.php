<?php

namespace Doppar\Desk\Files;

use Doppar\Desk\Support\Words;
use Symfony\Component\Mime\MimeTypes;

final class FileType
{
    public const IMAGES = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'];

    public const DOCUMENTS = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'txt', 'csv'];

    private const UNSAFE = '/^(php\d*|phtml|phar|phps|pht|inc|html?|xhtml|shtml|xml|xsl|svgz?|m?js|swf|htaccess|cgi|pl|py|sh|bat|cmd|exe|asp|aspx|jsp)$/';

    private const ZIPPED = ['docx', 'xlsx', 'pptx', 'odt', 'ods', 'odp', 'epub'];

    private const PLAIN = ['txt', 'csv', 'md', 'json', 'ics', 'vcf', 'srt'];

    /**
     * Determine if files of a type could run on the server or in the browser of a visitor
     *
     * @param string $extension
     * @return bool
     */
    public static function isUnsafe(string $extension): bool
    {
        return preg_match(self::UNSAFE, strtolower($extension)) === 1;
    }

    /**
     * Get the type of a file, when its name and its content agree and the type is allowed
     *
     * @param string $path
     * @param string $name
     * @param list<string> $allowed
     * @return string|null
     */
    public static function of(string $path, string $name, array $allowed): ?string
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        if (!in_array($extension, $allowed, true) || self::isUnsafe($extension)) {
            return null;
        }

        $mime = MimeTypes::getDefault()->guessMimeType($path);
        $isMatch = $mime !== null && match (true) {
            in_array($mime, MimeTypes::getDefault()->getMimeTypes($extension), true) => true,
            $mime === 'application/zip' => in_array($extension, self::ZIPPED, true),
            $mime === 'text/plain' => in_array($extension, self::PLAIN, true),
            default => false,
        };

        if (in_array($extension, self::IMAGES, true)) {
            $isMatch = $isMatch && @getimagesize($path) !== false;
        }

        return $isMatch ? $extension : null;
    }

    /**
     * Get the size of a file in words
     *
     * @param int $bytes
     * @return string
     */
    public static function size(int $bytes): string
    {
        $write = static fn(float $number): array => ['number' => Words::number($number, fmod($number, 1) === 0.0 ? 0 : 1)];

        return match (true) {
            $bytes >= 1024 ** 3 => Words::of(':number GB', $write(round($bytes / 1024 ** 3, 1))),
            $bytes >= 1024 ** 2 => Words::of(':number MB', $write(round($bytes / 1024 ** 2, 1))),
            $bytes >= 1024 => Words::of(':number KB', $write(round($bytes / 1024))),
            default => Words::of(':number B', $write($bytes)),
        };
    }

    /**
     * Get the largest upload that the server accepts, in bytes
     *
     * @return int
     */
    public static function serverLimit(): int
    {
        $limits = array_filter(array_map(
            static fn(string $name): int => ini_parse_quantity((string) ini_get($name)),
            ['upload_max_filesize', 'post_max_size']
        ));

        return $limits === [] ? PHP_INT_MAX : min($limits);
    }
}
