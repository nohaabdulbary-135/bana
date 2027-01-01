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

    // The customer web app: where a customer returns after paying online.
    'web_url' => env('BANA_WEB_URL', 'http://localhost:8081'),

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
    | channel: how codes are delivered (see App\Notifications\OtpNotification). `sms` sends through
    | sms_provider, `taqnyat` or `infobip` (config/services.php); `log` delivers nothing, so it works only together with a fixed code.
    | fixed_code: development and staging only. Every login code is then this value and nothing is sent.
    | Leave it empty in production.
    | review_phone + review_code: one number that the App Store and Google Play reviewers use, because they cannot get a
    | Saudi SMS. It works in production too, for that number only. It must be a number no customer owns, and a random
    | 6-digit code kept in the server's .env; anyone who knows both can open that one account.
    | sms_text: must match, word for word, the template registered with the Saudi regulator (CST) through the provider,
    | otherwise the operators block it. `:code` is the only variable. Up to 70 characters is billed as one message.
    | sms_countries: country codes a code may be texted to, comma separated. Keeps bots from running up the bill
    | with numbers in expensive countries.
    |
    */

    'otp' => [
        'channel' => env('BANA_OTP_CHANNEL', 'log'),
        'sms_provider' => env('BANA_OTP_SMS_PROVIDER', 'taqnyat'),
        'sms_text' => env('BANA_OTP_SMS_TEXT', 'رمز الدخول إلى شركة بانا للنظارات: :code صالح 5 دقائق. لا تشاركه.'),
        'sms_countries' => array_values(array_filter(array_map('trim', explode(',', (string) env('BANA_OTP_SMS_COUNTRIES', '966'))))),
        'fixed_code' => env('BANA_OTP_FIXED_CODE', env('APP_ENV') === 'local' ? '123456' : null),
        'review_phone' => env('BANA_REVIEW_PHONE'),
        'review_code' => env('BANA_REVIEW_CODE'),
    ],

];
