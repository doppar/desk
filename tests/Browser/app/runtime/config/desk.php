<?php

return [
    'resources' => ['path' => base_path('src/Desk'), 'namespace' => 'App\\Desk'],
    'dashboard' => \App\Desk\Dashboard::class,
    'groups' => ['Content' => 'file'],
    'teams' => ['entity' => getenv('DESK_TEAMS') ? \App\Models\Company::class : null],
];
