<?php

namespace Doppar\Desk\Http;

use Doppar\Desk\Support\Languages;
use Doppar\Desk\Support\Words;
use Phaseolies\Http\Response;

class AssetController
{
    private const FILES = [
        'account.js' => 'text/javascript; charset=UTF-8',
        'desk.css' => 'text/css; charset=UTF-8',
        'desk.js' => 'text/javascript; charset=UTF-8',
        'editor.js' => 'text/javascript; charset=UTF-8',
        'fields.js' => 'text/javascript; charset=UTF-8',
        'finder.js' => 'text/javascript; charset=UTF-8',
        'form.js' => 'text/javascript; charset=UTF-8',
        'history.js' => 'text/javascript; charset=UTF-8',
        'media.js' => 'text/javascript; charset=UTF-8',
        'page.js' => 'text/javascript; charset=UTF-8',
        'transfer.js' => 'text/javascript; charset=UTF-8',
        'widgets.js' => 'text/javascript; charset=UTF-8',
        'inter.woff2' => 'font/woff2',
    ];

    /**
     * Send one of the files of the panel
     *
     * @param string $file
     * @return Response
     */
    public function show(string $file): Response
    {
        $language = preg_match('/^words-([A-Za-z0-9-]+)\.js$/', $file, $match) === 1 ? $match[1] : null;

        if ($language === null ? !isset(self::FILES[$file]) : !isset(app(Languages::class)->offered()[$language])) {
            abort(404, Words::of('File not found.'));
        }

        return new Response($language === null ? (string) file_get_contents(self::path($file)) : self::words($language), 200, [
            'Content-Type' => self::FILES[$file] ?? self::FILES['desk.js'],
            'Cache-Control' => 'private, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Write the script with the translations that the other scripts use
     *
     * @param string $language
     * @return string
     */
    public static function words(string $language): string
    {
        $words = (object) app(Languages::class)->scripts($language);

        return 'window.DeskWords = ' . json_encode($words, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . ";\n";
    }

    /**
     * Get a value that changes when the files of the panel change
     *
     * @return string
     */
    public static function version(): string
    {
        $marks = array_map(static fn(string $file): string => (string) md5_file(self::path($file)), array_keys(self::FILES));

        return substr(md5(implode('', $marks)), 0, 12);
    }

    /**
     * Get the full path of a file
     *
     * @param string $file
     * @return string
     */
    private static function path(string $file): string
    {
        return dirname(__DIR__, 2) . '/resources/assets/' . $file;
    }
}
