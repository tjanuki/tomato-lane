<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Base Hours
    |--------------------------------------------------------------------------
    |
    | The working time app:initialize-estimation plans for a weekday that has
    | no hours of its own and is not part of a week with a weekly maximum.
    |
    */

    'base_seconds' => (int) env('ESTIMATION_BASE_SECONDS', 6 * 3600),

];
