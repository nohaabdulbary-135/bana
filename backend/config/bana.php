<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Base currency
    |--------------------------------------------------------------------------
    |
    | Prices are stored as integers in the smallest unit of this currency.
    | shortcut: a single env-configured currency; replace with the currencies
    | table and exchange rates (SRS §6, §9) when multi-currency pricing lands.
    |
    */

    'currency' => [
        'code' => env('BANA_CURRENCY', 'SAR'),
        'decimals' => (int) env('BANA_CURRENCY_DECIMALS', 2),
    ],

];
