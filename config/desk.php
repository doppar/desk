<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Panel Path
    |--------------------------------------------------------------------------
    |
    | The address of the panel, and the names of the route middleware that run
    | before it. Add "auth" to send guests to the login page of your application
    | instead of the one that comes with the panel.
    |
    */

    'path' => env('DESK_PATH', 'desk'),

    'middleware' => [],

    /*
    |--------------------------------------------------------------------------
    | Brand
    |--------------------------------------------------------------------------
    |
    | The name beside the logo, on the dashboard and in the title of each page.
    |
    */

    'brand' => env('DESK_BRAND', 'Doppar Desk'),

    /*
    |--------------------------------------------------------------------------
    | Languages
    |--------------------------------------------------------------------------
    |
    | The languages people can pick from, each by its own name. The panel starts
    | in the locale of your application. Add one with "php pool
    | make:desk-language fr", and leave one language here to hide the choice.
    |
    */

    'languages' => [
        'en' => 'English',
        'ar' => 'العربية',
        'bn' => 'বাংলা',
    ],

    /*
    |--------------------------------------------------------------------------
    | Ability
    |--------------------------------------------------------------------------
    |
    | The Guard ability that decides who may open the panel. Nobody has access
    | until your application defines it. Without a definition, people with a
    | role have access as well.
    |
    */

    'ability' => 'viewDesk',

    /*
    |--------------------------------------------------------------------------
    | Account
    |--------------------------------------------------------------------------
    |
    | The pages with which people log in and manage their own account. A new
    | account sees nothing until the ability above allows it. "verify_email"
    | needs a nullable "email_verified_at" column on the table of your users.
    |
    */

    'account' => [
        'login' => true,
        'registration' => false,
        'password_reset' => true,
        'verify_email' => false,
        'profile' => true,
        'two_factor' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Resources and Pages
    |--------------------------------------------------------------------------
    |
    | Every class in this folder whose name ends with "Resource" or "Page" is
    | added to the panel.
    |
    */

    'resources' => [
        'path' => base_path('src/Desk'),
        'namespace' => 'App\\Desk',
    ],

    /*
    |--------------------------------------------------------------------------
    | Dashboard
    |--------------------------------------------------------------------------
    |
    | The class that lists the widgets of the dashboard. Create it with "php
    | pool make:desk-dashboard". Until then the widgets fit your resources,
    | and false shows none.
    |
    */

    'dashboard' => 'App\\Desk\\Dashboard',

    /*
    |--------------------------------------------------------------------------
    | Menu Groups
    |--------------------------------------------------------------------------
    |
    | The icon of each group in the menu, in the order they should appear.
    | Groups that are not listed here come last, with a folder. A group with
    | one resource is a plain link with the icon of the resource.
    |
    */

    'groups' => [
        // 'Content' => 'file',
    ],

    /*
    |--------------------------------------------------------------------------
    | Users
    |--------------------------------------------------------------------------
    |
    | A page for the people who log in, until your application has a resource
    | of its own for them. The abilities "users.view", "users.create",
    | "users.update" and "users.delete" decide who may do what.
    |
    */

    'users' => true,

    /*
    |--------------------------------------------------------------------------
    | Roles
    |--------------------------------------------------------------------------
    |
    | Roles decide what each person may see and change. They start to count
    | when "php pool desk:admin you@example.com" makes the first administrator.
    | From then on people without a role see an empty panel. This needs the
    | "desk_roles" and "desk_role_user" tables.
    |
    */

    'roles' => true,

    /*
    |--------------------------------------------------------------------------
    | Teams
    |--------------------------------------------------------------------------
    |
    | One panel for several companies, each with its own rows. Set "entity" to
    | the class that stands for a company to turn this on. A row belongs to the
    | company of its "relation", which is "company" for the entity Company. With
    | "registration" people can create a company themselves. This needs the
    | "desk_team_user", "desk_team_role" and "desk_team_invitations" tables. The
    | "manageTeams" ability decides who may open every company, and without a
    | definition administrators may.
    |
    */

    'teams' => [
        'entity' => null,
        'relation' => null,
        'registration' => false,
        'ability' => 'manageTeams',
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
    | Change History
    |--------------------------------------------------------------------------
    |
    | Keep who changed what, and let people put earlier values back. This needs
    | the "desk_changes" table. Changes are kept for this many days, and 0 keeps
    | them forever. The abilities "posts.history" and "posts.undo" decide who
    | may do what with the history of posts.
    |
    */

    'history' => [
        'enabled' => true,
        'days' => 365,
    ],

    /*
    |--------------------------------------------------------------------------
    | Notifications
    |--------------------------------------------------------------------------
    |
    | The bell shows what your application sends to the "database" channel of
    | Doppar Notifier. This needs the "notifications" table. An open page looks
    | for new messages every "poll" seconds, and 0 turns that off.
    |
    */

    'notifications' => [
        'bell' => true,
        'poll' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Upload Limit
    |--------------------------------------------------------------------------
    |
    | The largest file that people may upload, in megabytes. It counts for the
    | media library, file fields, pictures in the text editor and imports,
    | unless one of them sets a limit of its own. The "upload_max_filesize" and
    | "post_max_size" settings of PHP must allow this size as well.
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
    | Questions
    |--------------------------------------------------------------------------
    |
    | Let people ask for rows in their own words, such as "products under 50
    | that are almost sold out". Set "agent" to an agent of Doppar AI, such as
    | \Doppar\AI\AgentFactory\Agent\Claude::class, with its key and model. The
    | SelfHost agent sends nothing outside when "host" is your own server. An
    | assistant gets the question, the date and the names of filters and options,
    | and never a row. "params" goes along with every question.
    |
    */

    'ask' => [
        'agent' => null,
        'key' => env('DESK_ASK_KEY'),
        'model' => env('DESK_ASK_MODEL'),
        'host' => env('DESK_ASK_HOST'),
        'params' => [],
        'timeout' => 20,
        'per_minute' => 20,
    ],

    /*
    |--------------------------------------------------------------------------
    | Search By Meaning
    |--------------------------------------------------------------------------
    |
    | A grid with searchByMeaning() finds rows by what they are about, with
    | Doppar Embeds on your own server. "model" is the name of a local model,
    | or null for the usual one, which knows English best. "closeness" is how
    | close a row has to be at least, from 0 to 1. Run "php pool desk:learn"
    | after you change the model.
    |
    */

    'meaning' => [
        'model' => env('DESK_MEANING_MODEL'),
        'closeness' => 0.2,
    ],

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
