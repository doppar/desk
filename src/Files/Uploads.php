<?php

namespace Doppar\Desk\Files;

use Phaseolies\Support\Facades\Storage;
use Phaseolies\Support\File;

final class Uploads
{
    public const PREFIX = 'desk:';

    private const DIRECTORY = 'desk-uploads';

    private const PATTERN = '/^desk:([0-9a-f]{32}-[a-z0-9-]{1,80}\.[a-z0-9]{1,8})$/D';

    private const LIFETIME = 86400;

    /**
     * Keep an uploaded file until its form is saved
     *
     * @param File $file
     * @param string $extension
     * @return string
     */
    public static function keep(File $file, string $extension): string
    {
        self::sweep();
        $name = bin2hex(random_bytes(16)) . '-' . self::slug($file->getClientOriginalName()) . ".{$extension}";

        if (!Storage::disk('local')->store(self::DIRECTORY, $file, $name)) {
            throw new \RuntimeException('The file could not be stored.');
        }

        return self::PREFIX . $name;
    }

    /**
     * Get the path of a file that waits for its form
     *
     * @param string $token
     * @return string|null
     */
    public static function find(string $token): ?string
    {
        return preg_match(self::PATTERN, $token, $match) === 1
            ? Storage::disk('local')->get(self::DIRECTORY . '/' . $match[1])
            : null;
    }

    /**
     * Copy a waiting file to the place where it stays
     *
     * @param string $token
     * @param string $disk
     * @param string $directory
     * @return string
     */
    public static function publish(string $token, string $disk, string $directory): string
    {
        $path = self::find($token) ?? throw new \RuntimeException('The file is gone. Choose it again.');
        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $name = substr(pathinfo($path, PATHINFO_FILENAME), 33) . '-' . bin2hex(random_bytes(6)) . ".{$extension}";

        if (!Storage::disk($disk)->store($directory, new File($path), $name)) {
            throw new \RuntimeException('The file could not be stored.');
        }

        return ltrim("{$directory}/{$name}", '/');
    }

    /**
     * Get the address of a file on a disk that everybody can read
     *
     * @param string $path
     * @param string $disk
     * @return string
     */
    public static function url(string $path, string $disk = 'public'): string
    {
        if (preg_match('#^(https?:)?//#i', $path) === 1) {
            return $path;
        }

        $base = config("filesystem.disks.{$disk}.url");
        $base = is_string($base) && $base !== '' ? $base : '/storage';
        $host = parse_url($base, PHP_URL_HOST);

        if ($host === null || $host === parse_url((string) config('app.url'), PHP_URL_HOST)) {
            $base = parse_url($base, PHP_URL_PATH) ?: '/storage';
        }

        return rtrim($base, '/') . '/' . implode('/', array_map(rawurlencode(...), explode('/', ltrim($path, '/'))));
    }

    /**
     * Turn the name of a file into one that is safe in an address
     *
     * @param string $name
     * @return string
     */
    private static function slug(string $name): string
    {
        $name = strtolower(pathinfo(str_replace('\\', '/', $name), PATHINFO_FILENAME));
        $slug = trim(substr((string) preg_replace('/[^a-z0-9]+/', '-', $name), 0, 80), '-');

        return $slug === '' ? 'file' : $slug;
    }

    /**
     * Now and then remove the files whose form was never saved
     *
     * @return void
     */
    private static function sweep(): void
    {
        if (random_int(1, 20) !== 1) {
            return;
        }

        foreach (glob(Storage::disk('local')->storageBasePath() . '/' . self::DIRECTORY . '/*') ?: [] as $file) {
            if (is_file($file) && filemtime($file) < time() - self::LIFETIME) {
                @unlink($file);
            }
        }
    }
}
