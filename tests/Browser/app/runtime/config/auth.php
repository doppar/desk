<?php

return [
    'default' => 'web',
    'actors' => [
        'web' => ['model' => \App\Models\User::class, 'session_key' => 'user'],
    ],
];
