<?php

/*
|--------------------------------------------------------------------------
| KwartzlabOS Access Control List
|--------------------------------------------------------------------------
|
| ACL items which are assignable to user roles
|
| Permissions are defined as object => operation (i.e keys => manage)
|
*/

return [

    'permissions' => [

        'keys' => ['manage'],
        'users' => ['manage'],
        'gatekeepers' => ['manage'],
        'teams' => ['manage'],
        // all: every report. member-activity is watchdog-protected: each run is logged.
        'reports' => ['manage', 'all', 'keys', 'users', 'gatekeepers', 'teams', 'member-activity'],
        // Read the watchdog: who looked at other members' information, when and why.
        'watchdog' => ['view'],
        'roles' => ['manage'],
        'forms' => ['manage'],
        // Developer tools: /devinfo, and outside production the synthetic data tools.
        'dev' => ['tools'],
    ],

];
