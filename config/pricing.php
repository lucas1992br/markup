<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Fixed expense rate (DF%) window
    |--------------------------------------------------------------------------
    |
    | DF% = fixed expenses of the competence ÷ average gross revenue of the previous months that
    | had revenue, looking back at most this many calendar months before the competence.
    |
    */

    'fixed_expense_rate_window_months' => (int) env('PRICING_FIXED_EXPENSE_RATE_WINDOW_MONTHS', 6),

];
