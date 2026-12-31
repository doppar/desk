<?php

return [
    'default' => 'local',
    'disks' => [
        'local' => ['driver' => 'local', 'root' => storage_path('app')],
        'public' => ['driver' => 'local', 'root' => public_path('storage'), 'url' => '/storage'],
    ],
    'links' => [],
];
