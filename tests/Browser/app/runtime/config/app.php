<?php

return [
    'name' => env('APP_NAME'),
    'env' => env('APP_ENV'),
    'debug' => env('APP_DEBUG'),
    'url' => env('APP_URL', 'http://127.0.0.1'),
    'timezone' => 'UTC',
    'exclude_sensitive_input' => ['password'],
    'locale' => 'en',
    'fallback_locale' => 'en',
    'cipher' => 'AES-256-CBC',
    'key' => env('APP_KEY'),
    'launchers' => [
        \Doppar\Authorizer\GuardLauncher::class,
        \Doppar\Notifier\NotifierLauncher::class,
        \Doppar\Ripple\RippleLauncher::class,
        \Doppar\Desk\DeskLauncher::class,
    ],
    'aliases' => [],
];
