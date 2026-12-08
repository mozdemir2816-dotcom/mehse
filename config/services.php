<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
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

    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.6-flash'),
        // Ana model yoğunken (503/429/500) sırayla denenir — App\Support\GeminiIstemci.
        'yedek_modeller' => array_values(array_filter(explode(',', (string) env('GEMINI_YEDEK_MODELLER', 'gemini-3.5-flash,gemini-3.8-flash')))),
    ],

    // Yönetici anlık bildirimi (App\Support\YoneticiBildirimi): BotFather'dan alınan token + kendi sohbet kimliğiniz.
    // İkisinden biri boşsa Telegram bildirimi sessizce atlanır.
    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'chat_id' => env('TELEGRAM_CHAT_ID'),
    ],

    // Meta WhatsApp Cloud API (App\Support\WhatsAppCloudServisi): İşveren Tebliğ & QR Ramak Kala bildirimleri.
    // WHATSAPP_PHONE_NUMBER_ID ve WHATSAPP_ACCESS_TOKEN doldurulduğunda otomatik aktif olur.
    'whatsapp' => [
        'enabled' => env('WHATSAPP_ENABLED', env('WHATSAPP_CLOUD_ENABLED')),
        'api_version' => env('WHATSAPP_API_VERSION', env('WHATSAPP_CLOUD_API_VERSION', 'v21.0')),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID', env('WHATSAPP_CLOUD_PHONE_NUMBER_ID')),
        'access_token' => env('WHATSAPP_ACCESS_TOKEN', env('WHATSAPP_CLOUD_ACCESS_TOKEN')),
        'base_url' => env('WHATSAPP_BASE_URL', env('WHATSAPP_CLOUD_BASE_URL', 'https://graph.facebook.com')),
        'template_name' => env('WHATSAPP_TEMPLATE_NAME', env('WHATSAPP_CLOUD_TEMPLATE_NAME')),
        'template_lang' => env('WHATSAPP_TEMPLATE_LANG', env('WHATSAPP_CLOUD_TEMPLATE_LANG', 'tr')),
        'ramak_kala_template_name' => env('WHATSAPP_RAMAK_KALA_TEMPLATE_NAME'),
    ],

];
