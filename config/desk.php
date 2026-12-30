<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Panel Path
    |--------------------------------------------------------------------------
    |
    | The address of the panel, and the names of the route middleware that run
    | before it. Add "auth" to send guests to your login page.
    |
    */

    'path' => env('DESK_PATH', 'desk'),

    'middleware' => [],

    /*
    |--------------------------------------------------------------------------
    | Ability
    |--------------------------------------------------------------------------
    |
    | The Guard ability that decides who may open the panel. Nobody has access
    | until your application defines it.
    |
    */

    'ability' => 'viewDesk',

    /*
    |--------------------------------------------------------------------------
    | Resources
    |--------------------------------------------------------------------------
    |
    | Every class in this folder whose name ends with "Resource" is added to
    | the panel.
    |
    */

    'resources' => [
        'path' => base_path('src/Desk'),
        'namespace' => 'App\\Desk',
    ],

    /*
    |--------------------------------------------------------------------------
    | Media Library
    |--------------------------------------------------------------------------
    |
    | One place for pictures and documents that forms can pick from. This needs
    | the "desk_media" table. The abilities "media.view", "media.create",
    | "media.update" and "media.delete" decide who may do what.
    |
    */

    'media' => true,

    /*
    |--------------------------------------------------------------------------
    | Upload Limit
    |--------------------------------------------------------------------------
    |
    | The largest file that people may upload, in megabytes. It counts for the
    | media library, file fields and pictures in the text editor, unless one of
    | them sets a limit of its own. The "upload_max_filesize" and "post_max_size"
    | settings of PHP must allow this size as well.
    |
    */

    'upload_limit' => env('DESK_UPLOAD_LIMIT', 20),

    /*
    |--------------------------------------------------------------------------
    | Saved Views
    |--------------------------------------------------------------------------
    |
    | Let people save a filter as a tab of their own. This needs the
    | "desk_views" table.
    |
    */

    'saved_views' => true,

    /*
    |--------------------------------------------------------------------------
    | Selection Limit
    |--------------------------------------------------------------------------
    |
    | An action runs on at most this many rows at once.
    |
    */

    'selection_limit' => 1000,

];
