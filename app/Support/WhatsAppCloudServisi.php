<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Meta WhatsApp Cloud API İstemcisi.
 * Tüm anahtarlar .env dosyasından config('services.whatsapp.*') üzerinden okunur:
 *  - WHATSAPP_CLOUD_ENABLED=true
 *  - WHATSAPP_CLOUD_PHONE_NUMBER_ID=...
 *  - WHATSAPP_CLOUD_ACCESS_TOKEN=...
 *  - WHATSAPP_CLOUD_API_VERSION=v21.0
 *  - WHATSAPP_CLOUD_TEMPLATE_NAME= (opsiyonel; boşsa metin mesajı gider)
 */
class WhatsAppCloudServisi
{
    public static function yapilandirilmisMi(): bool
    {
        return (bool) config('services.whatsapp.enabled')
            && filled(config('services.whatsapp.phone_number_id'))
            && filled(config('services.whatsapp.access_token'));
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
    public static function gonder(?string $telefon, string $metin, array $sablonParametreleri = []): array
    {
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
        $token = (string) config('services.whatsapp.access_token');
        $templateName = trim((string) config('services.whatsapp.template_name', ''));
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
                ->timeout(8)
                ->post($endpoint, $payload);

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

            return [
                'ok' => false,
                'status' => $response->status(),
                'reason' => 'api_error',
            ];
        } catch (Throwable $e) {
            Log::warning('WhatsApp Cloud API bağlantı hatası: '.$e->getMessage(), ['to' => $alici]);

            return [
                'ok' => false,
                'reason' => 'exception',
            ];
        }
    }
}
