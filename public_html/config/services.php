<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Stripe, Mailgun, SparkPost and others. This file provides a sane
    | default location for this type of information, allowing packages
    | to have a conventional place to find your various credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
    ],

    'ses' => [
        'key' => env('SES_KEY'),
        'secret' => env('SES_SECRET'),
        'region' => env('SES_REGION', 'us-east-1'),
    ],

    'sparkpost' => [
        'secret' => env('SPARKPOST_SECRET'),
    ],

    'stripe' => [
        'model' => App\Models\User::class,
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
    ],

    'google' => [
        'client_id'     => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect'      => env('APP_URL').'/social-login/google/callback',
    ],

    'facebook' => [
        'client_id'     => env('FACEBOOK_CLIENT_ID'),
        'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
        'redirect'      => env('APP_URL').'/social-login/facebook/callback',
    ],

    'twitter' => [
        'client_id'     => env('TWITTER_CLIENT_ID'),
        'client_secret' => env('TWITTER_CLIENT_SECRET'),
        'redirect'      => env('APP_URL').'/social-login/twitter/callback',
    ],

    'paytm-wallet' => [
        'env' => env('PAYTM_ENVIRONMENT'),
        'merchant_id' => env('PAYTM_MERCHANT_ID'),
        'merchant_key' => env('PAYTM_MERCHANT_KEY'),
        'merchant_website' => env('PAYTM_MERCHANT_WEBSITE'),
        'channel' => env('PAYTM_CHANNEL'),
        'industry_type' => env('PAYTM_INDUSTRY_TYPE'),
    ],
    
    'chapa' => [
        'secret' => env('CHAPA_SECRET_KEY'),
        // "Secret hash" set in Chapa dashboard -> Settings -> Webhooks (used to verify webhook signatures)
        'webhook_secret' => env('CHAPA_WEBHOOK_SECRET'),
        ],

    'aamarpay' => [
        'store_id' => env('AAMARPAY_STORE_ID'),
        'signature_key' => env('AAMARPAY_SIGNATURE_KEY'),
    ],

    'paystack' => [
        'secret_key' => env('PAYSTACK_SECRET_KEY'),
        'currency_code' => env('PAYSTACK_CURRENCY_CODE', 'NGN'),
    ],

    'razorpay' => [
        'key' => env('RAZOR_KEY'),
        'secret' => env('RAZOR_SECRET'),
    ],

    'iyzico' => [
        'api_key' => env('IYZICO_API_KEY'),
        'secret_key' => env('IYZICO_SECRET_KEY'),
        'currency_code' => env('IYZICO_CURRENCY_CODE', 'TRY'),
    ],

    'phonepe' => [
        'merchant_id' => env('PHONEPE_MERCHANT_ID'),
        'salt_key' => env('PHONEPE_SALT_KEY'),
        'salt_index' => env('PHONEPE_SALT_INDEX'),
    ],

    'paypal' => [
        'client_id' => env('PAYPAL_CLIENT_ID'),
        'client_secret' => env('PAYPAL_CLIENT_SECRET'),
    ],

    'flutterwave' => [
        'currency_code' => env('FLW_PAYMENT_CURRENCY_CODE'),
    ],

    'khalti' => [
        'secret_key' => env('KHALTI_SECRET_KEY'),
    ],

    'myfatoorah' => [
        'token' => env('MYFATOORAH_TOKEN'),
        'country_iso' => env('MYFATOORAH_COUNTRY_ISO'),
    ],

    'recaptcha' => [
        'site_key' => env('CAPTCHA_KEY'),
        'secret' => env('RECAPTCHA_SECRET_KEY'),
    ],

    'fcm' => [
        'server_key' => env('FCM_SERVER_KEY'),
    ],

    'analytics' => [
        'tracking_id' => env('TRACKING_ID'),
    ],

    'facebook_pixel' => [
        'id' => env('FACEBOOK_PIXEL_ID'),
        'page_id' => env('FACEBOOK_PAGE_ID'),
        'app_id' => env('FACEBOOK_APP_ID'),
    ],

    'google_maps' => [
        'api_key' => env('MAP_API_KEY'),
    ],

    'apple' => [
        'client_id' => env('SIGN_IN_WITH_APPLE_CLIENT_ID'),
        'client_secret' => env('SIGN_IN_WITH_APPLE_CLIENT_SECRET'),
        'redirect' => env('SIGN_IN_WITH_APPLE_REDIRECT'),
    ],

    'bkash' => [
        'app_key' => env('BKASH_CHECKOUT_APP_KEY'),
        'app_secret' => env('BKASH_CHECKOUT_APP_SECRET'),
        'username' => env('BKASH_CHECKOUT_USER_NAME'),
        'password' => env('BKASH_CHECKOUT_PASSWORD'),
    ],

    'payfast' => [
        'merchant_id' => env('PAYFAST_MERCHANT_ID'),
        'merchant_key' => env('PAYFAST_MERCHANT_KEY'),
        'passphrase' => env('PAYFAST_PASSPHRASE'),
    ],

    'payhere' => [
        'merchant_id' => env('PAYHERE_MERCHANT_ID'),
        'secret' => env('PAYHERE_SECRET'),
        'currency' => env('PAYHERE_CURRENCY'),
    ],

    'paymob' => [
        'api_key' => env('PAYMOB_API_KEY'),
        'iframe_id' => env('PAYMOB_IFRAME_ID'),
        'integration_id' => env('PAYMOB_INTEGRATION_ID'),
        'hmac' => env('PAYMOB_HMAC'),
    ],

    'instamojo' => [
        'api_key' => env('IM_API_KEY'),
        'auth_token' => env('IM_AUTH_TOKEN'),
    ],

    'sslcommerz' => [
        'store_id' => env('SSLCZ_STORE_ID', ''),
        'store_pass' => env('SSLCZ_STORE_PASSWD', ''),
    ],

    'ngenius' => [
        'api_key' => env('NGENIUS_API_KEY'),
        'currency' => env('NGENIUS_CURRENCY', 'AED'),
        'outlet_id' => env('NGENIUS_OUTLET_ID'),
    ],

    'voguepay' => [
        'merchant_id' => env('VOGUE_MERCHANT_ID'),
    ],

    'authorizenet' => [
        'login_id' => env('MERCHANT_LOGIN_ID'),
        'transaction_key' => env('MERCHANT_TRANSACTION_KEY'),
    ],

    'mpesa' => [
        'env' => env('MPESA_ENV'),
        'shortcode' => env('MPESA_SHORT_CODE'),
        'consumer_key' => env('MPESA_CONSUMER_KEY'),
        'consumer_secret' => env('MPESA_CONSUMER_SECRET'),
        'passkey' => env('MPESA_PASSKEY'),
        'username' => env('MPESA_USERNAME'),
        'password' => env('MPESA_PASSWORD'),
    ],

    'mimo' => [
        'username' => env('MIMO_USERNAME'),
        'password' => env('MIMO_PASSWORD'),
        'sender_id' => env('MIMO_SENDER_ID'),
    ],

];
