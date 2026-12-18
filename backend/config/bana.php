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

    // The app stores UTC; reports cut days and months in the business's own timezone.
    'timezone' => env('BANA_TIMEZONE', 'Asia/Riyadh'),

    'currency' => [
        'code' => env('BANA_CURRENCY', 'SAR'),
        'decimals' => (int) env('BANA_CURRENCY_DECIMALS', 2),
    ],

    /*
    |--------------------------------------------------------------------------
    | Phone numbers
    |--------------------------------------------------------------------------
    |
    | Numbers typed without a country code (05xxxxxxxx) get this calling code.
    |
    */

    'phone' => [
        'default_country' => env('BANA_PHONE_COUNTRY', '966'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Login codes (OTP)
    |--------------------------------------------------------------------------
    |
    | channel: how codes are delivered (see App\Notifications\OtpNotification). Only `log` exists so far, which
    | delivers nothing, so it works only together with a fixed code.
    | fixed_code: development and staging only. Every login code is then this value and nothing is sent.
    | Leave it empty in production.
    |
    */

    'otp' => [
        'channel' => env('BANA_OTP_CHANNEL', 'log'),
        'fixed_code' => env('BANA_OTP_FIXED_CODE', env('APP_ENV') === 'local' ? '123456' : null),
    ],

];
