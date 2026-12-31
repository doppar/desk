<?php

namespace Doppar\Desk\Http;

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
        if (!isset(self::FILES[$file])) {
            abort(404, 'File not found.');
        }

        return new Response((string) file_get_contents(self::path($file)), 200, [
            'Content-Type' => self::FILES[$file],
            'Cache-Control' => 'private, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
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
