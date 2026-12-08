<?php

/*
|--------------------------------------------------------------------------
| Statistics
|--------------------------------------------------------------------------
|
| Settings for the reports under Statistics (app/Statistics). The lab's location is used to
| measure how far members live from it (from the centre of their postal area).
|
*/

return [

    // Every date in the reports is a day in this time zone; kOS stores times in UTC.
    'timezone' => 'America/Toronto',

    // 145 Bedford Road, Kitchener.
    'lab' => ['latitude' => 43.43784, 'longitude' => -80.47707],

    // Distance rings: their width, and how few members a ring may have before the rings
    // beyond it are folded into one "farther than" ring.
    'ring_km' => 3,
    'small_ring' => 5,

];
