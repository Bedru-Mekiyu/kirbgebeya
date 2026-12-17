<?php

namespace App\Utility;

use Illuminate\Support\Arr;

/**
 * Which permission a staff member needs to change a setting: the one of the admin page that shows it.
 * Several pages save through the same address, so the address alone does not say what may be changed.
 */
class SettingPermissions
{
    /** Permission => settings and .env keys on its page. A setting may be on more than one page. */
    private const PAGES = [
        'african_pg_configuration' => [
            'mpesa', 'flutterwave', 'payfast',
        ],
        'african_pg_credentials_configuration' => [
            'MPESA_CONSUMER_KEY', 'MPESA_CONSUMER_SECRET', 'MPESA_SHORT_CODE', 'MPESA_USERNAME', 'MPESA_PASSWORD',
            'MPESA_PASSKEY', 'MPESA_ENV', 'FLW_PUBLIC_KEY', 'FLW_SECRET_KEY', 'FLW_SECRET_HASH', 'FLW_PAYMENT_CURRENCY_CODE',
            'PAYFAST_MERCHANT_ID', 'PAYFAST_MERCHANT_KEY',
        ],
        'analytics_tools_configuration' => [
            'FACEBOOK_PIXEL_ID', 'TRACKING_ID',
        ],
        'asian_payment_gateway_configuration' => [
            'PAYTM_ENVIRONMENT', 'PAYTM_MERCHANT_ID', 'PAYTM_MERCHANT_KEY', 'PAYTM_MERCHANT_WEBSITE', 'PAYTM_CHANNEL',
            'PAYTM_INDUSTRY_TYPE', 'TOYYIBPAY_KEY', 'TOYYIBPAY_CATEGORY', 'MYFATOORAH_TOKEN', 'KHALTI_SECRET_KEY',
            'PHONEPE_MERCHANT_ID', 'PHONEPE_SALT_KEY', 'PHONEPE_SALT_INDEX', 'paytm_payment', 'toyyibpay_payment', 'myfatoorah',
            'khalti_payment', 'phonepe_payment',
        ],
        'authentication_layout_settings' => [
            'authentication_layout_select', 'admin_login_page_image', 'customer_login_page_image',
            'customer_register_page_image', 'seller_login_page_image', 'seller_register_page_image',
            'delivery_boy_login_page_image', 'forgot_password_page_image', 'password_reset_page_image',
            'phone_number_verify_page_image',
        ],
        'club_point_configurations' => [
            'club_point_convert_rate',
        ],
        'currency_setup' => [
            'system_default_currency', 'symbol_format', 'decimal_separator', 'no_of_decimals',
        ],
        'edit_website_page' => [
            'home_slider_images', 'home_slider_links', 'todays_deal_banner', 'todays_deal_banner_small', 'todays_deal_bg_color',
            'todays_deal_banner_text_color', 'home_banner1_images', 'home_banner1_links', 'home_banner2_images',
            'home_banner2_links', 'home_banner3_images', 'home_banner3_links', 'auction_banner_image', 'cupon_background_color',
            'cupon_title', 'cupon_subtitle', 'home_categories', 'classified_banner_image', 'classified_banner_image_small',
            'top_brands', 'slider_section_full_width', 'slider_section_bg_color', 'flash_deal_bg_color',
            'flash_deal_bg_full_width', 'flash_deal_banner_menu_text', 'todays_deal_section_bg', 'todays_deal_section_bg_color',
            'home_banner4_images', 'home_banner4_links', 'home_banner5_images', 'home_banner5_links', 'home_banner6_images',
            'home_banner6_links', 'coupon_background_image', 'flash_deal_card_bg_image', 'flash_deal_card_bg_title',
            'flash_deal_card_bg_subtitle', 'flash_deal_card_text', 'todays_deal_card_bg_image', 'todays_deal_card_bg_title',
            'todays_deal_card_bg_subtitle', 'todays_deal_card_text', 'new_product_card_bg_image', 'new_product_card_bg_title',
            'new_product_card_bg_subtitle', 'new_product_card_text', 'featured_categories_text',
        ],
        'facebook_chat' => [
            'FACEBOOK_PAGE_ID',
        ],
        'facebook_comment' => [
            'FACEBOOK_APP_ID',
        ],
        'features_activation' => [
            'FORCE_HTTPS', 'maintenance_mode', 'disable_image_optimization', 'vendor_system_activation', 'classified_product',
            'wallet_system', 'coupon_system', 'pickup_point', 'conversation_system', 'product_manage_by_admin',
            'product_approve_by_admin', 'email_verification', 'product_query_activation', 'last_viewed_product_activation',
            'guest_checkout_activation', 'seller_wholesale_product', 'seller_auction_product', 'paypal_payment',
            'stripe_payment', 'sslcommerz_payment', 'instamojo_payment', 'razorpay', 'paystack', 'voguepay', 'payhere',
            'ngenius', 'iyzico', 'bkash', 'nagad', 'aamarpay', 'authorizenet', 'payku', 'mercadopago_payment', 'paymob_payment',
            'cash_payment', 'facebook_login', 'google_login', 'twitter_login', 'apple_login',
        ],
        'file_system_&_cache_configuration' => [
            'AWS_ACCESS_KEY_ID', 'AWS_SECRET_ACCESS_KEY', 'AWS_DEFAULT_REGION', 'AWS_BUCKET', 'AWS_URL',
            'BACKBLAZE_ACCESS_KEY_ID', 'BACKBLAZE_SECRET_ACCESS_KEY', 'BACKBLAZE_DEFAULT_REGION', 'BACKBLAZE_BUCKET',
            'BACKBLAZE_ENDPOINT', 'BACKBLAZE_URL', 'CACHE_DRIVER', 'SESSION_DRIVER', 'REDIS_HOST', 'REDIS_PASSWORD',
            'REDIS_PORT', 'FILESYSTEM_DRIVER',
        ],
        'footer_setup' => [
            'footer_title', 'footer_description', 'footer_logo', 'about_us_description', 'contact_address', 'contact_phone',
            'contact_email', 'widget_one', 'widget_one_labels', 'widget_one_links', 'frontend_copyright_text',
            'show_social_links', 'facebook_link', 'twitter_link', 'instagram_link', 'youtube_link', 'linkedin_link',
            'payment_method_images',
        ],
        'general_settings' => [
            'site_name', 'system_logo_white', 'system_logo_black', 'timezone', 'admin_login_background',
        ],
        'google_firebase_setting' => [
            'FCM_SERVER_KEY',
        ],
        'google_map_setting' => [
            'MAP_API_KEY', 'google_map_longtitude', 'google_map_latitude',
        ],
        'google_recaptcha_configuration' => [
            'CAPTCHA_KEY', 'RECAPTCHA_SECRET_KEY',
        ],
        'header_setup' => [
            'header_logo', 'show_language_switcher', 'show_currency_switcher', 'header_stikcy', 'topbar_banner',
            'topbar_banner_medium', 'topbar_banner_small', 'topbar_banner_link', 'helpline_number', 'header_nav_menu_text',
            'header_menu_labels', 'header_menu_links',
        ],
        'language_setup' => [
            'DEFAULT_LANGUAGE',
        ],
        'order_configuration' => [
            'minimum_order_amount_check', 'minimum_order_amount',
        ],
        'otp_configurations' => [
            'AUTH_KEY', 'ENTITY_ID', 'ROUTE', 'LANGUAGE', 'SENDER_ID', 'MIMO_USERNAME', 'MIMO_PASSWORD', 'MIMO_SENDER_ID',
            'MIM_USER_NAME', 'MIM_API_KEY', 'MIM_SENDER_ID', 'MSEGAT_API_KEY', 'MSEGAT_USERNAME', 'MSEGAT_USER_SENDER',
            'NEXMO_KEY', 'NEXMO_SECRET', 'NEXMO_SENDER_ID', 'SPARROW_TOKEN', 'MESSGAE_FROM', 'SSL_SMS_API_TOKEN', 'SSL_SMS_SID',
            'SSL_SMS_URL', 'TWILIO_SID', 'TWILIO_AUTH_TOKEN', 'VALID_TWILLO_NUMBER', 'TWILLO_TYPE', 'ZENDER_SITEURL',
            'ZENDER_APIKEY', 'ZENDER_SERVICE', 'ZENDER_WHATSAPP', 'ZENDER_DEVICE', 'ZENDER_GATEWAY', 'ZENDER_SIM',
        ],
        'payment_methods_configurations' => [
            'PAYPAL_CLIENT_ID', 'PAYPAL_CLIENT_SECRET', 'CHAPA_SECRET_KEY', 'STRIPE_KEY', 'STRIPE_SECRET',
            'BKASH_CHECKOUT_APP_KEY', 'BKASH_CHECKOUT_APP_SECRET', 'BKASH_CHECKOUT_USER_NAME', 'BKASH_CHECKOUT_PASSWORD',
            'NAGAD_MODE', 'NAGAD_MERCHANT_ID', 'NAGAD_MERCHANT_NUMBER', 'NAGAD_PG_PUBLIC_KEY', 'NAGAD_MERCHANT_PRIVATE_KEY',
            'SSLCZ_STORE_ID', 'SSLCZ_STORE_PASSWD', 'AAMARPAY_STORE_ID', 'AAMARPAY_SIGNATURE_KEY', 'IYZICO_API_KEY',
            'IYZICO_SECRET_KEY', 'IYZICO_CURRENCY_CODE', 'IM_API_KEY', 'IM_AUTH_TOKEN', 'PAYSTACK_PUBLIC_KEY',
            'PAYSTACK_SECRET_KEY', 'MERCHANT_EMAIL', 'PAYSTACK_CURRENCY_CODE', 'PAYHERE_MERCHANT_ID', 'PAYHERE_SECRET',
            'PAYHERE_CURRENCY', 'NGENIUS_OUTLET_ID', 'NGENIUS_API_KEY', 'NGENIUS_CURRENCY', 'VOGUE_MERCHANT_ID', 'RAZOR_KEY',
            'RAZOR_SECRET', 'MERCHANT_LOGIN_ID', 'MERCHANT_TRANSACTION_KEY', 'PAYKU_BASE_URL', 'PAYKU_PUBLIC_TOKEN',
            'PAYKU_PRIVATE_TOKEN', 'MERCADOPAGO_KEY', 'MERCADOPAGO_ACCESS', 'MERCADOPAGO_CURRENCY', 'PAYMOB_API_KEY',
            'PAYMOB_IFRAME_ID', 'PAYMOB_INTEGRATION_ID', 'PAYMOB_HMAC',
        ],
        'pos_configuration' => [
            'print_width', 'pos_activation_for_seller',
        ],
        'refund_request_configuration' => [
            'refund_request_time', 'refund_sticker',
        ],
        'select_homepage' => [
            'homepage_select',
        ],
        'seller_commission_configuration' => [
            'vendor_commission', 'minimum_seller_amount_withdraw', 'vendor_commission_activation', 'category_wise_commission',
        ],
        'shipping_configuration' => [
            'shipping_type', 'flat_rate_shipping_cost', 'shipping_cost_admin',
        ],
        'smtp_settings' => [
            'MAIL_DRIVER', 'MAIL_HOST', 'MAIL_PORT', 'MAIL_USERNAME', 'MAIL_PASSWORD', 'MAIL_ENCRYPTION', 'MAIL_FROM_ADDRESS',
            'MAIL_FROM_NAME', 'MAILGUN_DOMAIN', 'MAILGUN_SECRET',
        ],
        'social_media_logins' => [
            'GOOGLE_CLIENT_ID', 'GOOGLE_CLIENT_SECRET', 'FACEBOOK_CLIENT_ID', 'FACEBOOK_CLIENT_SECRET', 'TWITTER_CLIENT_ID',
            'TWITTER_CLIENT_SECRET', 'SIGN_IN_WITH_APPLE_LOGIN', 'SIGN_IN_WITH_APPLE_REDIRECT', 'SIGN_IN_WITH_APPLE_CLIENT_ID',
            'SIGN_IN_WITH_APPLE_CLIENT_SECRET',
        ],
        'view_all_custom_alerts' => [
            'custom_alert_location',
        ],
        'view_colors' => [
            'color_filter_activation',
        ],
        'website_appearance' => [
            'site_name', 'website_name', 'site_motto', 'site_icon', 'system_logo_white', 'system_logo_black', 'timezone',
            'base_color', 'base_hov_color', 'secondary_base_color', 'secondary_base_hov_color', 'flash_deal_banner',
            'flash_deal_banner_small', 'meta_title', 'meta_description', 'meta_keywords', 'meta_image', 'cookies_agreement_text',
            'show_cookies_agreement', 'show_website_popup', 'website_popup_content', 'show_subscribe_form', 'header_script',
            'footer_script',
        ],
    ];

    /** @return string[] permissions of which any one is enough; none for an unknown setting */
    public static function for(string $setting): array
    {
        return array_keys(array_filter(self::PAGES, fn ($settings) => in_array($setting, $settings, true)));
    }

    /**
     * Stops the request unless the user may change every one of these settings. The owner may change all.
     * Entries are names, or [language => name] for translated settings.
     */
    public static function authorize($settings): void
    {
        $user = auth()->user();
        if ($user && ($user->user_type === 'admin' || $user->hasRole('Super Admin'))) {
            return;
        }
        foreach (Arr::flatten(Arr::wrap($settings)) as $setting) {
            $permissions = is_string($setting) ? self::for($setting) : [];
            abort_unless($user && $permissions && $user->canAny($permissions), 403);
        }
    }
}
