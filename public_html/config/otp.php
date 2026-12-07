<?php

return [
    'msegat' => [
        'api_key' => env('MSEGAT_API_KEY'),
        'username' => env('MSEGAT_USERNAME'),
        'user_sender' => env('MSEGAT_USER_SENDER'),
    ],

    'ssl_wireless' => [
        'api_token' => env('SSL_SMS_API_TOKEN'),
        'sid' => env('SSL_SMS_SID'),
        'url' => env('SSL_SMS_URL'),
    ],

    'sparrow' => [
        'token' => env('SPARROW_TOKEN'),
        'from' => env('MESSGAE_FROM'),
    ],

    'nexmo' => [
        'key' => env('NEXMO_KEY'),
        'secret' => env('NEXMO_SECRET'),
        'sender_id' => env('NEXMO_SENDER_ID'),
    ],

    'zender' => [
        'service' => env('ZENDER_SERVICE'),
        'device' => env('ZENDER_DEVICE'),
        'api_key' => env('ZENDER_APIKEY'),
        'sim' => env('ZENDER_SIM'),
        'gateway' => env('ZENDER_GATEWAY'),
        'site_url' => env('ZENDER_SITEURL'),
        'whatsapp' => env('ZENDER_WHATSAPP'),
    ],

    'mimsms' => [
        'base_url' => env('MIM_BASE_URL'),
        'username' => env('MIM_USER_NAME'),
        'api_key' => env('MIM_API_KEY'),
        'sender_id' => env('MIM_SENDER_ID'),
    ],

    'fast2sms' => [
        'route' => env('ROUTE'),
        'sender_id' => env('SENDER_ID'),
        'entity_id' => env('ENTITY_ID'),
        'language' => env('LANGUAGE'),
        'auth_key' => env('AUTH_KEY'),
    ],

    'twilio' => [
        'sid' => env('TWILIO_SID'),
        'auth_token' => env('TWILIO_AUTH_TOKEN'),
        'type' => env('TWILLO_TYPE'),
        'valid_number' => env('VALID_TWILLO_NUMBER'),
    ],
];
