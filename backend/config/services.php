<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Login codes by SMS (SRS §8). The base URL is the account's own address, shown in the Infobip portal.
    'infobip' => [
        'base_url' => env('INFOBIP_BASE_URL'),
        'api_key' => env('INFOBIP_API_KEY'),
        'sender' => env('INFOBIP_SENDER'),
    ],

    // Login codes by SMS. The sender name is case sensitive. `template` is the approved template's name in the
    // Taqnyat portal; empty sends the whole text instead.
    'taqnyat' => [
        'token' => env('TAQNYAT_TOKEN'),
        'sender' => env('TAQNYAT_SENDER'),
        'template' => env('TAQNYAT_TEMPLATE'),
        'template_variable' => env('TAQNYAT_TEMPLATE_VARIABLE', 'Var1'),
    ],

    // Online payments (SRS §6). Without the secret key, the online methods are hidden from customers.
    'tap' => [
        'secret_key' => env('TAP_SECRET_KEY'),
        'merchant_id' => env('TAP_MERCHANT_ID'),
        'customer_email' => env('TAP_CUSTOMER_EMAIL'),
    ],

    // Meta WhatsApp Cloud API (SRS §8). Empty token or phone number id: nothing is sent.
    'whatsapp' => [
        'token' => env('WHATSAPP_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'version' => env('WHATSAPP_API_VERSION', 'v23.0'),
        'language' => env('WHATSAPP_TEMPLATE_LANGUAGE', 'ar'),
        // Names of the templates approved in the company's WhatsApp Manager.
        'templates' => [
            // Category «authentication» with a «copy code» button.
            'login_code' => env('WHATSAPP_TEMPLATE_LOGIN_CODE', 'bana_login_code'),
            'new_order' => env('WHATSAPP_TEMPLATE_NEW_ORDER', 'bana_new_order'),
            'pending_orders' => env('WHATSAPP_TEMPLATE_PENDING_ORDERS', 'bana_pending_orders'),
        ],
    ],

];
