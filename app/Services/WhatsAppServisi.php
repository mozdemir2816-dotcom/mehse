<?php

namespace App\Services;

use App\Models\WhatsAppLogu;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Meta WhatsApp Business Cloud API Şablon Gönderim Servisi.
 *
 * Tüm yapılandırma değerleri `.env` -> `config/services.php` (`services.whatsapp.*`) üzerinden okunur.
 * KVKK kuralı: Mesaj parametrelerine sağlık tanısı, tetkik sonucu, EK-2 içeriği veya T.C. kimlik no konulmaz.
 */
class WhatsAppServisi
{
    public static function aktifMi(): bool
    {
        return filter_var(config('services.whatsapp.enabled', false), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Yönetim paneli için gizli anahtar sızdırmayan güvenli yapılandırma özeti.
     *
     * @return array{
     *     aktif: bool,
     *     token_tanimli: bool,
     *     phone_number_id_tanimli: bool,
     *     business_account_id_tanimli: bool,
     *     webhook_token_tanimli: bool,
     *     api_version: string,
     *     timeout: int,
     *     template_lang: string,
     *     hazir: bool
     * }
     */
    public static function yapilandirmaOzeti(): array
    {
        $aktif = self::aktifMi();
        $tokenTanimli = filled(config('services.whatsapp.token') ?: config('services.whatsapp.access_token'));
        $phoneIdTanimli = filled(config('services.whatsapp.phone_number_id'));
        $wabaIdTanimli = filled(config('services.whatsapp.business_account_id'));
        $webhookTanimli = filled(config('services.whatsapp.webhook_verify_token'));

        return [
            'aktif' => $aktif,
            'token_tanimli' => $tokenTanimli,
            'phone_number_id_tanimli' => $phoneIdTanimli,
            'business_account_id_tanimli' => $wabaIdTanimli,
            'webhook_token_tanimli' => $webhookTanimli,
            'api_version' => trim((string) config('services.whatsapp.api_version', 'v21.0'), '/'),
            'timeout' => max(1, (int) config('services.whatsapp.timeout', 10)),
            'template_lang' => trim((string) config('services.whatsapp.template_lang', 'tr')),
            'hazir' => $aktif && $tokenTanimli && $phoneIdTanimli,
        ];
    }

    /**
     * Türkiye cep telefonlarını Meta Cloud API formatına (`905xxxxxxxxx`) normalize eder.
     *
     * Kabul edilen örnekler: `0532 111 22 33`, `+90 532-111-22-33`, `0090 532 111 22 33`, `5321112233`, `905321112233`.
     * Geçersiz veya sabit hat numaraları için `null` döner.
     */
    public static function telefonNormalize(?string $telefon): ?string
    {
        $rakam = preg_replace('/\D+/', '', (string) $telefon);
        if (! is_string($rakam) || $rakam === '') {
            return null;
        }

        if (str_starts_with($rakam, '0090')) {
            $rakam = substr($rakam, 2);
        } elseif (str_starts_with($rakam, '05') && strlen($rakam) === 11) {
            $rakam = '9'.$rakam;
        } elseif (str_starts_with($rakam, '5') && strlen($rakam) === 10) {
            $rakam = '90'.$rakam;
        }

        return preg_match('/^905\d{9}$/', $rakam) === 1 ? $rakam : null;
    }

    /**
     * Meta onaylı WhatsApp şablon mesajı gönderir.
     *
     * @param  array<int, scalar>  $parametreler
     * @return array{
     *     ok: bool,
     *     durum: string,
     *     hedef_telefon: string,
     *     meta_message_id: ?string,
     *     hata_mesaji: ?string,
     *     status?: int,
     *     retryable?: bool
     * }
     */
    public function sablonGonder(string $telefon, string $sablonAdi, array $parametreler, ?int $firmaId = null): array
    {
        $alici = self::telefonNormalize($telefon);
        if ($alici === null) {
            Log::warning('WhatsApp şablon gönderimi atlandı: geçersiz telefon numarası', [
                'firma_id' => $firmaId,
                'sablon_adi' => $sablonAdi,
            ]);

            return [
                'ok' => false,
                'durum' => WhatsAppLogu::DURUM_ATLANDI,
                'hedef_telefon' => mb_substr(trim($telefon), 0, 32),
                'meta_message_id' => null,
                'hata_mesaji' => 'Geçersiz Türkiye cep telefonu formatı (905xxxxxxxxx beklenir).',
                'retryable' => false,
            ];
        }

        if (! self::aktifMi()) {
            Log::info('WhatsApp şablon gönderimi atlandı: entegrasyon pasif (WHATSAPP_ENABLED=false)', [
                'firma_id' => $firmaId,
                'to' => WhatsAppLogu::telefonMaskele($alici),
                'sablon_adi' => $sablonAdi,
            ]);

            return [
                'ok' => false,
                'durum' => WhatsAppLogu::DURUM_ATLANDI,
                'hedef_telefon' => $alici,
                'meta_message_id' => null,
                'hata_mesaji' => 'WhatsApp API pasif (WHATSAPP_ENABLED=false).',
                'retryable' => false,
            ];
        }

        $token = trim((string) (config('services.whatsapp.token') ?: config('services.whatsapp.access_token', '')));
        $phoneNumberId = trim((string) config('services.whatsapp.phone_number_id', ''));
        if ($token === '' || $phoneNumberId === '') {
            Log::warning('WhatsApp şablon gönderimi atlandı: erişim anahtarı veya Phone Number ID eksik', [
                'firma_id' => $firmaId,
                'sablon_adi' => $sablonAdi,
            ]);

            return [
                'ok' => false,
                'durum' => WhatsAppLogu::DURUM_ATLANDI,
                'hedef_telefon' => $alici,
                'meta_message_id' => null,
                'hata_mesaji' => 'WHATSAPP_ACCESS_TOKEN veya WHATSAPP_PHONE_NUMBER_ID tanımlı değil.',
                'retryable' => false,
            ];
        }

        $baseUrl = rtrim((string) config('services.whatsapp.base_url', 'https://graph.facebook.com'), '/');
        $version = trim((string) config('services.whatsapp.api_version', 'v21.0'), '/');
        $timeout = max(1, (int) config('services.whatsapp.timeout', 10));
        $lang = trim((string) config('services.whatsapp.template_lang', 'tr')) ?: 'tr';

        $endpoint = "{$baseUrl}/{$version}/{$phoneNumberId}/messages";
        $temizParametreler = array_values(array_map(
            static fn ($deger): array => [
                'type' => 'text',
                'text' => self::parametreTemizle((string) $deger),
            ],
            $parametreler,
        ));

        $template = [
            'name' => trim($sablonAdi),
            'language' => ['code' => $lang],
        ];
        if ($temizParametreler !== []) {
            $template['components'] = [[
                'type' => 'body',
                'parameters' => $temizParametreler,
            ]];
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $alici,
            'type' => 'template',
            'template' => $template,
        ];

        try {
            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout($timeout)
                ->post($endpoint, $payload);
        } catch (Throwable $e) {
            Log::warning('WhatsApp Graph API bağlantı/zaman aşımı hatası', [
                'firma_id' => $firmaId,
                'sablon_adi' => $sablonAdi,
                'error' => $e->getMessage(),
            ]);

            return [
                'ok' => false,
                'durum' => WhatsAppLogu::DURUM_BASARISIZ,
                'hedef_telefon' => $alici,
                'meta_message_id' => null,
                'hata_mesaji' => mb_substr('Bağlantı/zaman aşımı hatası: '.$e->getMessage(), 0, 500),
                'retryable' => true,
            ];
        }

        if ($response->successful()) {
            return [
                'ok' => true,
                'durum' => WhatsAppLogu::DURUM_GONDERILDI,
                'hedef_telefon' => $alici,
                'status' => $response->status(),
                'meta_message_id' => $response->json('messages.0.id'),
                'hata_mesaji' => null,
                'retryable' => false,
            ];
        }

        $hataDetay = (string) ($response->json('error.message') ?: mb_substr($response->body(), 0, 400));
        Log::warning('WhatsApp Graph API hata yanıtı', [
            'firma_id' => $firmaId,
            'sablon_adi' => $sablonAdi,
            'status' => $response->status(),
            'error' => $hataDetay,
        ]);

        return [
            'ok' => false,
            'durum' => WhatsAppLogu::DURUM_BASARISIZ,
            'hedef_telefon' => $alici,
            'status' => $response->status(),
            'meta_message_id' => null,
            'hata_mesaji' => mb_substr("HTTP {$response->status()}: {$hataDetay}", 0, 500),
            'retryable' => $response->serverError(),
        ];
    }

    /**
     * KVKK savunma katmanı: parametre metninde satır sonlarını tek boşluğa indirger,
     * uzunluğu sınırlar ve olası 11 haneli T.C. kimlik numarası sızıntısını maskeler.
     */
    private static function parametreTemizle(string $metin): string
    {
        $tekSatir = preg_replace('/\s+/u', ' ', trim($metin)) ?? '';
        // 11 haneli bağımsız T.C. kimlik numarası desenini maskele (URL içindeki kimliklere dokunmadan)
        $maskeli = preg_replace('/(?<!\d|[\/=\-])([1-9]\d{10})(?!\d)/', '***', $tekSatir) ?? $tekSatir;

        return mb_substr($maskeli !== '' ? $maskeli : '-', 0, 500);
    }
}
