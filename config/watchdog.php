<?php

/*
|--------------------------------------------------------------------------
| The watchdog
|--------------------------------------------------------------------------
|
| The watchdog records who looks at other members' information, when and why (App\Watchdog). It is
| separate from the audit log, which records changes.
|
*/

return [

    // Shown before a watchdog-protected report runs.
    'warning' => 'You are about to run a report that will be logged. This will be included in an abuse-prevention report to the board. What is the reason you need to access this report?',

    // The reasons a member can give, with the text they must add (at least reason_min_length characters).
    'reason_categories' => [
        'incident' => 'Incident or safety investigation',
        'member-request' => 'Request from the member',
        'board-review' => 'Board-approved review',
        'other' => 'Other',
    ],

    'reason_min_length' => 10,

];
