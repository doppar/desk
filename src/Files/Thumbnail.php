<?php

namespace Doppar\Desk\Files;

final class Thumbnail
{
    private const SIZE = 480;

    private const LIGHT = 102400;

    private const PIXELS = 60_000_000;

    /**
     * Make a small copy of a picture, when the server can and when it helps
     *
     * The caller removes the file.
     *
     * @param string $path
     * @return string|null
     */
    public static function make(string $path): ?string
    {
        $size = @getimagesize($path);

        if ($size === false || !function_exists('imagewebp') || !self::isUseful($path, $size[0], $size[1]) || !self::fits($size[0], $size[1])) {
            return null;
        }

        $image = @imagecreatefromstring((string) file_get_contents($path));

        if ($image === false) {
            return null;
        }

        $scale = min(1, self::SIZE / max($size[0], $size[1]));
        $width = max(1, (int) round($size[0] * $scale));
        $height = max(1, (int) round($size[1] * $scale));
        $small = imagecreatetruecolor($width, $height);
        imagealphablending($small, false);
        imagesavealpha($small, true);
        imagecopyresampled($small, $image, 0, 0, 0, 0, $width, $height, $size[0], $size[1]);
        $target = tempnam(sys_get_temp_dir(), 'desk');

        if ($target === false) {
            return null;
        }

        if (@imagewebp(self::turn($small, $path, $size[2]), $target, 80) && filesize($target) > 0) {
            return $target;
        }

        unlink($target);

        return null;
    }

    /**
     * Determine if a small copy saves anything
     *
     * @param string $path
     * @param int $width
     * @param int $height
     * @return bool
     */
    private static function isUseful(string $path, int $width, int $height): bool
    {
        return min($width, $height) > 0 && (max($width, $height) > self::SIZE || filesize($path) > self::LIGHT);
    }

    /**
     * Determine if a picture fits in the memory that is left
     *
     * @param int $width
     * @param int $height
     * @return bool
     */
    private static function fits(int $width, int $height): bool
    {
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));

        return $width * $height <= self::PIXELS
            && ($limit <= 0 || $width * $height * 5 + 16 * 1024 ** 2 < $limit - memory_get_usage(true));
    }

    /**
     * Turn a photo the way the camera was held
     *
     * @param \GdImage $image
     * @param string $path
     * @param int $type
     * @return \GdImage
     */
    private static function turn(\GdImage $image, string $path, int $type): \GdImage
    {
        if ($type !== IMAGETYPE_JPEG || !function_exists('exif_read_data')) {
            return $image;
        }

        $angle = match ((int) ((@exif_read_data($path) ?: [])['Orientation'] ?? 1)) {
            3 => 180,
            6 => 270,
            8 => 90,
            default => 0,
        };

        return $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: $image);
    }
}
