<?php

return [
    // Times are stored in UTC (app timezone); HR enters and staff read them in hospital local time
    'timezone' => env('STAFF_AWARD_TIMEZONE', 'Africa/Dar_es_Salaam'),
];
