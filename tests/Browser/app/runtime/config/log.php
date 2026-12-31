<?php

return [
    'default' => 'single',
    'channels' => [
        'single' => ['driver' => 'single', 'path' => storage_path('logs/doppar.log'), 'level' => \Monolog\Level::Warning],
    ],
];
