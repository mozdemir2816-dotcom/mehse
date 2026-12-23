<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Meta WhatsApp Cloud API İstemcisi.
 * Tüm anahtarlar .env dosyasından config('services.whatsapp.*') üzerinden okunur:
 *  - WHATSAPP_API_VERSION=v21.0
 *  - WHATSAPP_PHONE_NUMBER_ID=...
 *  - WHATSAPP_ACCESS_TOKEN=... (Kalıcı System User Token)
 *  - WHATSAPP_TEMPLATE_NAME=isg_teblig_bildirimi (Meta onaylı Utility şablonu)
 *  - WHATSAPP_TEMPLATE_LANG=tr
 */
class WhatsAppCloudServisi
{
    public static function yapilandirilmisMi(): bool
    {
        $enabled = config('services.whatsapp.enabled');
        if ($enabled === false || $enabled === 'false' || $enabled === 0 || $enabled === '0') {
            return false;
        }

        return filled(config('services.whatsapp.phone_number_id'))
            && filled(config('services.whatsapp.access_token') ?: config('services.whatsapp.token'));
    }

    /** Türkiye ve uluslararası telefon numaralarını WhatsApp Cloud API E.164 (rakam) biçimine çevirir. */
    public static function telefonNormalize(?string $telefon): ?string
    {
        $rakam = preg_replace('/\D+/', '', (string) $telefon);
        if (! is_string($rakam) || $rakam === '') {
            return null;
        }

        if (str_starts_with($rakam, '00')) {
            $rakam = substr($rakam, 2);
        }

        if (strlen($rakam) === 10 && str_starts_with($rakam, '5')) {
            return '90'.$rakam;
        }

        if (strlen($rakam) === 11 && str_starts_with($rakam, '05')) {
            return '9'.$rakam;
        }

        if (strlen($rakam) >= 11 && strlen($rakam) <= 15) {
            return $rakam;
        }

        return null;
    }

    /**
     * WhatsApp Cloud API üzerinden otomatik mesaj gönderir.
     *
     * @param  array<int, string>  $sablonParametreleri
     * @return array{ok: bool, skipped?: bool, reason?: string, status?: int, message_id?: ?string}
     */
    public static function gonder(
        ?string $telefon,
        string $metin,
        array $sablonParametreleri = [],
        ?string $sablonAdi = null,
    ): array {
        if (! self::yapilandirilmisMi()) {
            return ['ok' => false, 'skipped' => true, 'reason' => 'not_configured'];
        }

        $alici = self::telefonNormalize($telefon);
        if (! $alici) {
            return ['ok' => false, 'skipped' => true, 'reason' => 'invalid_phone'];
        }

        $baseUrl = rtrim((string) config('services.whatsapp.base_url', 'https://graph.facebook.com'), '/');
        $version = trim((string) config('services.whatsapp.api_version', 'v21.0'), '/');
        $phoneId = trim((string) config('services.whatsapp.phone_number_id'));
        $token = (string) (config('services.whatsapp.access_token') ?: config('services.whatsapp.token', ''));
        $timeout = max(3, (int) config('services.whatsapp.timeout', 10));
        $templateName = trim((string) ($sablonAdi !== null ? $sablonAdi : config('services.whatsapp.template_name', '')));
        $templateLang = trim((string) config('services.whatsapp.template_lang', 'tr'));

        $endpoint = "{$baseUrl}/{$version}/{$phoneId}/messages";

        $payload = $templateName !== ''
            ? [
                'messaging_product' => 'whatsapp',
                'to' => $alici,
                'type' => 'template',
                'template' => [
                    'name' => $templateName,
                    'language' => ['code' => $templateLang],
                    'components' => $sablonParametreleri !== []
                        ? [[
                            'type' => 'body',
                            'parameters' => array_map(
                                static fn (string $p): array => ['type' => 'text', 'text' => mb_substr($p, 0, 500)],
                                $sablonParametreleri,
                            ),
                        ]]
                        : [],
                ],
            ]
            : [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $alici,
                'type' => 'text',
                'text' => [
                    'preview_url' => true,
                    'body' => mb_substr($metin, 0, 4096),
                ],
            ];

        try {
            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout($timeout)
                ->post($endpoint, $payload);
        } catch (Throwable $e) {
            Log::warning('WhatsApp Cloud API bağlantı/zaman aşımı hatası: '.$e->getMessage(), ['to' => $alici]);

            // Geçici ağ/timeout hatasında kuyruğun (KuyrukDayanikli [60, 300]) yeniden denemesi için exception fırlat.
            throw new \RuntimeException('WhatsApp Cloud API bağlantı hatası: '.$e->getMessage(), 0, $e);
        }

        if ($response->successful()) {
            return [
                'ok' => true,
                'status' => $response->status(),
                'message_id' => $response->json('messages.0.id'),
            ];
        }

        Log::warning('WhatsApp Cloud API hata yanıtı', [
            'status' => $response->status(),
            'to' => $alici,
            'body' => mb_substr($response->body(), 0, 400),
        ]);

        // HTTP 5xx geçici sunucu hatalarında kuyruğun retry mekanizmasını tetikle; kalıcı 4xx hatalarda sessiz düş.
        if ($response->serverError()) {
            throw new \RuntimeException('WhatsApp Cloud API sunucu hatası (HTTP '.$response->status().').');
        }

        return [
            'ok' => false,
            'status' => $response->status(),
            'reason' => 'api_error',
        ];
    }
}
