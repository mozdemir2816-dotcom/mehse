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
        // İsteğe bağlı yedek API anahtarları (virgülle ayrılmış): biri 429 kotasına takılınca diğeri otomatik devreye girer.
        'yedek_anahtarlar' => array_values(array_filter(array_map('trim', explode(',', (string) env('GEMINI_YEDEK_ANAHTARLAR', ''))))),
        // Yüksek günlük kotalı ve hızlı Flash-Lite varsayılan ana model.
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
        // Ana model yoğunken / kotası dolunca / zaman aşımında (404/429/500/503/timeout) sırayla denenir.
        // Her modelin Google tarafında kendi bağımsız dakikalık/günlük kotası vardır — App\Support\GeminiIstemci.
        'yedek_modeller' => array_values(array_filter(array_map('trim', explode(',', (string) env(
            'GEMINI_YEDEK_MODELLER',
            'gemini-3.5-flash-lite,gemini-3.1-flash-lite,gemini-flash-lite-latest,gemini-3.5-flash,gemini-3.6-flash,gemini-3.7-flash,gemini-3.8-flash'
        ))))),
        // Tekrar eden metin/JSON istemlerinin önbellek süresi (saat, 0 = kapalı). Fotoğraflı istekler önbelleklenmez.
        'onbellek_saat' => (int) env('GEMINI_ONBELLEK_SAAT', 24),
    ],

    // Gelişmiş AI İSG Otomasyonları (App\Services\AiDofAnalizServisi & App\Services\AiKurulOzetiServisi).
    // AI_ISG_ENABLED=false iken dış API çağrısı yapılmaz; sistem kural-tabanlı yedek öneri ile güvenle çalışır.
    // KVKK: İstemlere asla tıbbi tanı, EK-2 içeriği, sağlık tetkik sonucu veya T.C. kimlik no gönderilmez.
    'ai_isg' => [
        'enabled' => filter_var(env('AI_ISG_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'provider' => env('AI_ISG_PROVIDER', 'gemini'),
        'api_key' => env('AI_ISG_API_KEY', env('GEMINI_API_KEY')),
        // Virgülle ayrılmış çoklu anahtar havuzu (AI_ISG_API_KEYS=anahtar_1,anahtar_2,anahtar_3):
        // 429 kota / 401-403 / 5xx / timeout durumunda otomatik sıradaki anahtara geçilir.
        'api_keys' => array_values(array_filter(array_map('trim', explode(',', (string) env('AI_ISG_API_KEYS', ''))))),
        'model' => env('AI_ISG_MODEL', env('GEMINI_MODEL', 'gemini-3.5-flash-lite')),
        'timeout' => (int) env('AI_ISG_TIMEOUT', 20),
        'base_url' => env('AI_ISG_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
    ],

    // Yönetici anlık bildirimi (App\Support\YoneticiBildirimi): BotFather'dan alınan token + kendi sohbet kimliğiniz.
    // İkisinden biri boşsa Telegram bildirimi sessizce atlanır.
    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'chat_id' => env('TELEGRAM_CHAT_ID'),
    ],

    // Meta WhatsApp Business Cloud API (App\Services\WhatsAppServisi & App\Support\WhatsAppCloudServisi).
    // Tüm değerler .env dosyasından okunur; WHATSAPP_ENABLED=false iken dış API çağrısı yapılmaz, güvenli log düşer.
    'whatsapp' => [
        'enabled' => filter_var(env('WHATSAPP_ENABLED', env('WHATSAPP_CLOUD_ENABLED', false)), FILTER_VALIDATE_BOOLEAN),
        'token' => env('WHATSAPP_ACCESS_TOKEN', env('WHATSAPP_CLOUD_ACCESS_TOKEN')),
        'access_token' => env('WHATSAPP_ACCESS_TOKEN', env('WHATSAPP_CLOUD_ACCESS_TOKEN')),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID', env('WHATSAPP_CLOUD_PHONE_NUMBER_ID')),
        'business_account_id' => env('WHATSAPP_BUSINESS_ACCOUNT_ID'),
        'api_version' => env('WHATSAPP_API_VERSION', env('WHATSAPP_CLOUD_API_VERSION', 'v21.0')),
        'timeout' => (int) env('WHATSAPP_TIMEOUT', 10),
        'webhook_verify_token' => env('WHATSAPP_WEBHOOK_VERIFY_TOKEN'),
        'base_url' => env('WHATSAPP_BASE_URL', env('WHATSAPP_CLOUD_BASE_URL', 'https://graph.facebook.com')),
        'template_name' => env('WHATSAPP_TEMPLATE_NAME', env('WHATSAPP_CLOUD_TEMPLATE_NAME', 'isg_teblig_bildirimi')),
        'template_lang' => env('WHATSAPP_TEMPLATE_LANG', env('WHATSAPP_CLOUD_TEMPLATE_LANG', 'tr')),
        'ramak_kala_template_name' => env('WHATSAPP_RAMAK_KALA_TEMPLATE_NAME'),
        // Tür bazlı onaylı Meta şablonları — boş bırakılan her tür genel `template_name` şablonuna düşer.
        'templates' => [
            'teblig' => env('WHATSAPP_TEMPLATE_TEBLIG'),
            'dof' => env('WHATSAPP_TEMPLATE_DOF'),
            'periyodik' => env('WHATSAPP_TEMPLATE_PERIYODIK'),
            'egitim' => env('WHATSAPP_TEMPLATE_EGITIM'),
            'muayene' => env('WHATSAPP_TEMPLATE_MUAYENE'),
        ],
    ],

];
