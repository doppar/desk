<?php

namespace Doppar\Desk\Files;

use Doppar\Desk\Support\Words;
use Phaseolies\Support\Facades\Storage;
use Phaseolies\Support\File;

final class Uploads
{
    public const PREFIX = 'desk:';

    private const DIRECTORY = 'desk-uploads';

    private const PATTERN = '/^desk:([0-9a-f]{32}-[a-z0-9-]{1,80}\.[a-z0-9]{1,8})$/D';

    private const LIFETIME = 86400;

    private const LIMIT = 20.0;

    /**
     * Get the largest size of a file in megabytes, unless a field sets its own
     *
     * @return float
     */
    public static function limit(): float
    {
        $limit = config('desk.upload_limit', self::LIMIT);

        return is_numeric($limit) && $limit > 0 ? (float) $limit : self::LIMIT;
    }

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
        self::prepare('local', self::DIRECTORY);
        $name = bin2hex(random_bytes(16)) . '-' . self::slug($file->getClientOriginalName()) . ".{$extension}";

        if (!Storage::disk('local')->store(self::DIRECTORY, $file, $name)) {
            throw new \RuntimeException(Words::of('The file could not be stored.'));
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
     * Get the waiting files that a text names
     *
     * @param string $text
     * @return list<string>
     */
    public static function tokens(string $text): array
    {
        preg_match_all('/desk:[0-9a-f]{32}-[a-z0-9-]{1,80}\.[a-z0-9]{1,8}(?![a-z0-9])/', $text, $matches);

        return array_values(array_unique($matches[0]));
    }

    /**
     * Keep the waiting files that a text names for some time, or let them go
     *
     * @param string $text
     * @param int $seconds
     * @return void
     */
    public static function hold(string $text, int $seconds): void
    {
        foreach (self::tokens($text) as $token) {
            $path = self::find($token);

            if ($path !== null) {
                @touch($path, time() + $seconds);
            }
        }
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
        $path = self::find($token) ?? throw new \RuntimeException(Words::of('The file is gone. Choose it again.'));

        return self::store($path, substr(basename($path), 33), $disk, $directory);
    }

    /**
     * Copy a file to a disk under a name that nobody can guess
     *
     * @param string $source
     * @param string $name
     * @param string $disk
     * @param string $directory
     * @return string
     */
    public static function store(string $source, string $name, string $disk, string $directory): string
    {
        $name = self::slug($name) . '-' . bin2hex(random_bytes(6)) . '.' . strtolower(pathinfo($name, PATHINFO_EXTENSION));
        self::prepare($disk, $directory);

        if (!Storage::disk($disk)->store($directory, new File($source), $name)) {
            throw new \RuntimeException(Words::of('The file could not be stored.'));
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

        return rtrim($base, '/') . '/' . self::encode($path);
    }

    /**
     * Write a path the way it is in an address
     *
     * @param string $path
     * @return string
     */
    public static function encode(string $path): string
    {
        return implode('/', array_map(rawurlencode(...), explode('/', ltrim($path, '/'))));
    }

    /**
     * Create a folder in a way that lets several uploads do it at the same moment
     *
     * @param string $disk
     * @param string $directory
     * @return void
     */
    private static function prepare(string $disk, string $directory): void
    {
        $path = Storage::disk($disk)->storageBasePath() . "/{$directory}";

        if (!str_contains("/{$directory}/", '/../') && !is_dir($path)) {
            @mkdir($path, 0755, true);
        }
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
