<?php

return [
    'sandbox_mode' => env('NAGAD_MODE', 'sandbox'),
    'merchant_id' => env('NAGAD_MERCHANT_ID','683002007104225'),
    'merchant_number' => env('NAGAD_MERCHANT_NUMBER','01979221957'),
    'callback_url' => env('NAGAD_CALLBACK_URL', env('APP_URL').'/nagad/callback'),
    'pg_public_key' => env('NAGAD_PG_PUBLIC_KEY'),
    'merchant_private_key' => env('NAGAD_MERCHANT_PRIVATE_KEY'),
];
