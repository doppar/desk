<?php

return [
    'driver' => 'file',
    'lifetime' => 120,
    'expire_on_close' => false,
    'files' => base_path('storage/framework/sessions'),
    'cookie' => 'desk_session',
    'path' => '/',
    'domain' => null,
    'secure' => null,
    'http_only' => true,
    'same_site' => 'lax',
    'stateless' => [],
    'lottery' => [0, 100],
    'always_send_xsrf_cookie' => false,
];
