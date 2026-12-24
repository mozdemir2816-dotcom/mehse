<?php

namespace App\Services;

use App\Models\SahaAnalizi;
use App\Support\GeminiAnahtarHavuzu;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Saha fotoğrafı ve/veya kısa saha notundan yapılandırılmış DÖF, mevzuat dayanağı,
 * Fine-Kinney (maks. şiddet = 40) ve önerilen termin günü üreten AI otomasyon servisi.
 *
 * - AI_ISG_ENABLED=false iken dış API çağrısı yapmaz; güvenli kural-tabanlı öneri döner.
 * - KVKK gereği serbest metinlerdeki 11 haneli T.C. kalıplarını gönderim öncesinde maskeler;
 *   tıbbi tanı/EK-2 verisi kabul etmez.
 * - Öneriyi doğrudan veritabanına yazmaz; uzman onayına/düzenlemesine hazır dizi döner.
 */
class AiDofAnalizServisi
{
    /** MEHSE Fine-Kinney şiddet ölçeği üst sınırı (config/isg.php: 1, 3, 7, 15, 30, 40). */
    public const MAX_FINE_KINNEY_SIDDET = 40;

    /** İzin verilen önerilen termin gün adımları. */
    private const TERMIN_GUNLERI = [1, 7, 15, 30];

    /**
     * AI İSG otomasyonları için sıralı ve tekilleştirilmiş API anahtar havuzunu döndürür.
     *
     * @return array<int, string>
     */
    public static function anahtarlar(): array
    {
        return GeminiAnahtarHavuzu::tumAnahtarlar();
    }

    public static function aktifMi(): bool
    {
        return (bool) config('services.ai_isg.enabled', false)
            && self::anahtarlar() !== [];
    }

    /**
     * @return array{
     *     ok: bool,
     *     ai_aktif: bool,
     *     kaynak: string,
     *     uyari: ?string,
     *     tehlike_basligi: string,
     *     mevzuat_dayanagi: string,
     *     duzeltici_onleyici_faaliyet: string,
     *     fine_kinney: array{olasilik: float, frekans: float, siddet: int, skor: float, risk_sinifi: string},
     *     onerilen_termin_gun: int
     * }
     */
    public function analizEt(?string $fotoTamYol = null, ?string $sahaNotu = null, ?string $baglam = null): array
    {
        $temizNot = $this->kvkkMaskele((string) $sahaNotu);
        $temizBaglam = $this->kvkkMaskele((string) $baglam);

        if (! self::aktifMi()) {
            return $this->kuralTabanliYedek(
                $temizNot,
                'AI DÖF analizi şu an devre dışı (AI_ISG_ENABLED=false). Kural tabanlı İSG önerisi hazırlandı; alanları inceleyip düzenleyebilirsiniz.',
            );
        }

        if (GeminiAnahtarHavuzu::tumAnahtarlarSogumadaMi()) {
            return $this->kuralTabanliYedek($temizNot, GeminiAnahtarHavuzu::TUM_ANAHTARLAR_SOGUMADA_MESAJI);
        }

        try {
            $hamJson = $this->saglayicidanAl($fotoTamYol, $temizNot, $temizBaglam);
            if (is_array($hamJson) && filled($hamJson['tehlike_basligi'] ?? null)) {
                return $this->yapilandir($hamJson, aiAktif: true, kaynak: 'ai', uyari: null);
            }

            if (GeminiAnahtarHavuzu::tumAnahtarlarSogumadaMi()) {
                return $this->kuralTabanliYedek($temizNot, GeminiAnahtarHavuzu::TUM_ANAHTARLAR_SOGUMADA_MESAJI);
            }

            Log::warning('AiDofAnalizServisi: AI yanıtı geçerli JSON üretmedi, kural tabanlı yedeğe düşüldü.');
        } catch (Throwable $e) {
            Log::warning('AiDofAnalizServisi: AI çağrısı başarısız, kural tabanlı yedeğe düşüldü.', [
                'hata' => $e->getMessage(),
            ]);
        }

        return $this->kuralTabanliYedek(
            $temizNot,
            'AI servisine ulaşılamadı veya yanıt çözümlenemedi; kural tabanlı yedek öneri dolduruldu.',
        );
    }

    /** @return array<string, mixed>|null */
    private function saglayicidanAl(?string $fotoTamYol, string $sahaNotu, string $baglam): ?array
    {
        $provider = strtolower((string) config('services.ai_isg.provider', 'gemini'));
        $adaylar = GeminiAnahtarHavuzu::musaitAnahtarlar();
        if ($adaylar === []) {
            return null;
        }

        $model = trim((string) config('services.ai_isg.model', 'gemini-3.5-flash-lite'));
        $timeout = max(5, (int) config('services.ai_isg.timeout', 20));
        $baseUrl = rtrim((string) config('services.ai_isg.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');

        $istem = $this->istemMetni($sahaNotu, $baglam);

        if ($provider === 'openai') {
            $icerik = [['type' => 'text', 'text' => $istem]];
            if ($fotoTamYol && is_file($fotoTamYol)) {
                $mime = mime_content_type($fotoTamYol) ?: 'image/jpeg';
                $icerik[] = [
                    'type' => 'image_url',
                    'image_url' => ['url' => 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($fotoTamYol))],
                ];
            }

            foreach ($adaylar as $aday) {
                $indeks = $aday['indeks'];
                $apiKey = $aday['anahtar'];
                try {
                    $yanit = Http::timeout($timeout)
                        ->withToken($apiKey)
                        ->acceptJson()
                        ->post($baseUrl.'/chat/completions', [
                            'model' => $model,
                            'response_format' => ['type' => 'json_object'],
                            'messages' => [
                                ['role' => 'system', 'content' => 'Türk İSG mevzuatına (6331 s.K.) hâkim A sınıfı iş güvenliği uzmanısın. Yalnızca geçerli JSON döndür.'],
                                ['role' => 'user', 'content' => $icerik],
                            ],
                        ]);

                    if ($yanit->successful()) {
                        $cozulmus = $this->jsonCoz((string) data_get($yanit->json(), 'choices.0.message.content', ''));
                        if (is_array($cozulmus) && filled($cozulmus['tehlike_basligi'] ?? null)) {
                            return $cozulmus;
                        }
                    } elseif (GeminiAnahtarHavuzu::geciciSogumaDurumuMu($yanit->status())) {
                        GeminiAnahtarHavuzu::sogumayaAl($apiKey, $indeks, $yanit->status(), servis: 'AiDofAnalizServisi');
                    } else {
                        Log::warning("AiDofAnalizServisi: {$aday['etiket']} başarısız, sıradaki anahtar deneniyor.", [
                            'key' => $aday['etiket'],
                            'status' => $yanit->status(),
                        ]);
                    }
                } catch (Throwable $e) {
                    Log::warning("AiDofAnalizServisi: {$aday['etiket']} bağlantı/zaman aşımı, sıradaki anahtar deneniyor.", [
                        'key' => $aday['etiket'],
                        'hata' => $e->getMessage(),
                    ]);
                }
            }

            return null;
        }

        // Varsayılan: Google Gemini (API anahtarı URL'de değil x-goog-api-key başlığında gider; 429/503'te 60 sn soğuma + rotasyon).
        $parcalar = [['text' => $istem]];
        if ($fotoTamYol && is_file($fotoTamYol)) {
            $parcalar[] = [
                'inline_data' => [
                    'mime_type' => mime_content_type($fotoTamYol) ?: 'image/jpeg',
                    'data' => base64_encode((string) file_get_contents($fotoTamYol)),
                ],
            ];
        }

        foreach ($adaylar as $aday) {
            $indeks = $aday['indeks'];
            $apiKey = $aday['anahtar'];
            try {
                $yanit = Http::timeout($timeout)
                    ->withHeaders(['x-goog-api-key' => $apiKey])
                    ->acceptJson()
                    ->post("{$baseUrl}/models/{$model}:generateContent", [
                        'contents' => [['parts' => $parcalar]],
                        'generationConfig' => [
                            'temperature' => 0.2,
                            'responseMimeType' => 'application/json',
                        ],
                    ]);

                if ($yanit->successful()) {
                    $cozulmus = $this->jsonCoz((string) data_get($yanit->json(), 'candidates.0.content.parts.0.text', ''));
                    if (is_array($cozulmus) && filled($cozulmus['tehlike_basligi'] ?? null)) {
                        return $cozulmus;
                    }
                } elseif (GeminiAnahtarHavuzu::geciciSogumaDurumuMu($yanit->status())) {
                    GeminiAnahtarHavuzu::sogumayaAl($apiKey, $indeks, $yanit->status(), servis: 'AiDofAnalizServisi');
                } else {
                    Log::warning("AiDofAnalizServisi: {$aday['etiket']} başarısız, sıradaki anahtar deneniyor.", [
                        'key' => $aday['etiket'],
                        'status' => $yanit->status(),
                    ]);
                }
            } catch (Throwable $e) {
                Log::warning("AiDofAnalizServisi: {$aday['etiket']} bağlantı/zaman aşımı, sıradaki anahtar deneniyor.", [
                    'key' => $aday['etiket'],
                    'hata' => $e->getMessage(),
                ]);
            }
        }

        return null;
    }

    private function istemMetni(string $sahaNotu, string $baglam): string
    {
        $notSatiri = $sahaNotu !== '' ? "Saha notu: \"{$sahaNotu}\"\n" : '';
        $baglamSatiri = $baglam !== '' ? "Alan/Bağlam: {$baglam}\n" : '';

        return <<<TXT
Türkiye 6331 sayılı İş Sağlığı ve Güvenliği Kanunu ve bağlı yönetmeliklere göre bu saha bulgusunu analiz et.
{$notSatiri}{$baglamSatiri}
Yalnızca aşağıdaki anahtarlara sahip GEÇERLİ JSON döndür (ek açıklama yazma):
{
  "tehlike_basligi": "Kısa ve net tehlike/uygunsuzluk başlığı",
  "mevzuat_dayanagi": "İlgili Türk İSG mevzuatı ve maddesi (ör. 6331 s.K. m.4, Yapı İşlerinde İSG Yön. Ek-4, İş Ekipmanları Yön.)",
  "duzeltici_onleyici_faaliyet": "Somut, uygulanabilir DÖF aksiyonu",
  "fine_kinney": {
    "olasilik": 6,
    "frekans": 6,
    "siddet": 15
  },
  "onerilen_termin_gun": 7
}
Kurallar:
- Fine-Kinney ölçekleri: olasilik ∈ [0.1, 0.2, 0.5, 1, 3, 6, 10], frekans ∈ [0.5, 1, 2, 3, 6, 10], siddet ∈ [1, 3, 7, 15, 30, 40].
- Şiddet KESİNLİKLE en fazla 40 olabilir (100 kullanma).
- onerilen_termin_gun ∈ [1, 7, 15, 30].
- Kişi adı, T.C. kimlik no veya tıbbi veri üretme.
TXT;
    }

    /**
     * @param  array<string, mixed>  $ham
     * @return array<string, mixed>
     */
    private function yapilandir(array $ham, bool $aiAktif, string $kaynak, ?string $uyari): array
    {
        $fk = is_array($ham['fine_kinney'] ?? null) ? $ham['fine_kinney'] : $ham;

        $olasilik = (float) (SahaAnalizi::olcegeYuvarla('olasilik', $fk['olasilik'] ?? 3) ?? '3');
        $frekans = (float) (SahaAnalizi::olcegeYuvarla('frekans', $fk['frekans'] ?? 3) ?? '3');

        // Şiddet kesinlikle MAX_FINE_KINNEY_SIDDET (40) ile sınırlandırılır.
        $hamSiddet = is_numeric($fk['siddet'] ?? null) ? min((float) $fk['siddet'], (float) self::MAX_FINE_KINNEY_SIDDET) : 7.0;
        $siddet = min(
            self::MAX_FINE_KINNEY_SIDDET,
            (int) round((float) (SahaAnalizi::olcegeYuvarla('siddet', $hamSiddet) ?? '7')),
        );

        $skor = round($olasilik * $frekans * $siddet, 2);
        $bant = SahaAnalizi::fineKinneyBandi($skor);
        $riskSinifi = $bant['ad'] ?? 'Önemli Risk';

        $varsayilanTermin = match (true) {
            $skor >= 400 => 1,
            $skor >= 200 => 7,
            $skor >= 70 => 15,
            default => 30,
        };

        $hamTermin = is_numeric($ham['onerilen_termin_gun'] ?? null) ? (int) $ham['onerilen_termin_gun'] : $varsayilanTermin;
        $terminGun = collect(self::TERMIN_GUNLERI)->sortBy(fn (int $g) => abs($g - $hamTermin))->first() ?? $varsayilanTermin;

        return [
            'ok' => true,
            'ai_aktif' => $aiAktif,
            'kaynak' => $kaynak,
            'uyari' => $uyari,
            'tehlike_basligi' => trim((string) ($ham['tehlike_basligi'] ?? 'Saha Uygunsuzluğu Tespiti')),
            'mevzuat_dayanagi' => trim((string) ($ham['mevzuat_dayanagi'] ?? '6331 sayılı İSG Kanunu m.4')),
            'duzeltici_onleyici_faaliyet' => trim((string) ($ham['duzeltici_onleyici_faaliyet'] ?? 'Tehlike kaynağında mühendislik önlemi alınarak uygunsuzluk giderilmelidir.')),
            'fine_kinney' => [
                'olasilik' => $olasilik,
                'frekans' => $frekans,
                'siddet' => $siddet,
                'skor' => $skor,
                'risk_sinifi' => $riskSinifi,
            ],
            'onerilen_termin_gun' => (int) $terminGun,
        ];
    }

    /** @return array<string, mixed> */
    private function kuralTabanliYedek(string $not, string $uyari): array
    {
        $kucuk = mb_strtolower($not);

        if (str_contains($kucuk, 'korkuluk') || str_contains($kucuk, 'yüksek') || str_contains($kucuk, 'iskele') || str_contains($kucuk, 'düşme')) {
            return $this->yapilandir([
                'tehlike_basligi' => 'Yüksekte Çalışma / Korkuluk Eksikliği',
                'mevzuat_dayanagi' => '6331 sayılı Kanun m.4; Yapı İşlerinde İSG Yönetmeliği Ek-4 (Yüksekte Çalışma)',
                'duzeltici_onleyici_faaliyet' => 'Düşme kenarlarına TS EN 13374 uyumlu 110 cm korkuluk ve eteklik monte edilmeli, toplu koruma sağlanana kadar çalışma durdurulmalıdır.',
                'fine_kinney' => ['olasilik' => 6, 'frekans' => 6, 'siddet' => 30],
                'onerilen_termin_gun' => 1,
            ], aiAktif: false, kaynak: 'kural_tabanli', uyari: $uyari);
        }

        if (str_contains($kucuk, 'elektrik') || str_contains($kucuk, 'pano') || str_contains($kucuk, 'kablo') || str_contains($kucuk, 'topraklama')) {
            return $this->yapilandir([
                'tehlike_basligi' => 'Elektrik Panosu / Tesisat Güvenliği Uygunsuzluğu',
                'mevzuat_dayanagi' => '6331 sayılı Kanun m.4; İşyeri Bina ve Eklentilerinde Alınacak Sağlık ve Güvenlik Önlemlerine İlişkin Yönetmelik Ek-1; Elektrik İç Tesisleri Yönetmeliği',
                'duzeltici_onleyici_faaliyet' => 'Elektrik panosu kilitlenmeli, önüne TS EN 61111 yalıtkan paspas serilmeli, 30 mA kaçak akım rölesi ve topraklama kontrolü yapılmalıdır.',
                'fine_kinney' => ['olasilik' => 3, 'frekans' => 6, 'siddet' => 30],
                'onerilen_termin_gun' => 1,
            ], aiAktif: false, kaynak: 'kural_tabanli', uyari: $uyari);
        }

        if (str_contains($kucuk, 'makine') || str_contains($kucuk, 'pres') || str_contains($kucuk, 'koruyucu') || str_contains($kucuk, 'ekipman')) {
            return $this->yapilandir([
                'tehlike_basligi' => 'İş Ekipmanı / Makine Koruyucu Eksikliği',
                'mevzuat_dayanagi' => 'İş Ekipmanlarının Kullanımında Sağlık ve Güvenlik Şartları Yönetmeliği Ek-1 m.2.8',
                'duzeltici_onleyici_faaliyet' => 'Hareketli makine aksamlarına kilitlemeli koruyucu kapak/ışık bariyeri takılmalı ve acil durdurma butonu fonksiyonel olarak test edilmelidir.',
                'fine_kinney' => ['olasilik' => 3, 'frekans' => 6, 'siddet' => 15],
                'onerilen_termin_gun' => 7,
            ], aiAktif: false, kaynak: 'kural_tabanli', uyari: $uyari);
        }

        return $this->yapilandir([
            'tehlike_basligi' => filled($not) ? mb_substr($not, 0, 90) : 'Saha Güvenlik Uygunsuzluğu',
            'mevzuat_dayanagi' => '6331 sayılı İş Sağlığı ve Güvenliği Kanunu m.4 ve m.10',
            'duzeltici_onleyici_faaliyet' => 'Tespit edilen uygunsuzluk için kontrol hiyerarşisine (eliminasyon → mühendislik → idari → KKD) göre düzeltici faaliyet planlanıp fotoğraflı kapatma yapılmalıdır.',
            'fine_kinney' => ['olasilik' => 3, 'frekans' => 3, 'siddet' => 7],
            'onerilen_termin_gun' => 15,
        ], aiAktif: false, kaynak: 'kural_tabanli', uyari: $uyari);
    }

    /** @return array<string, mixed>|null */
    private function jsonCoz(string $metin): ?array
    {
        $temiz = trim($metin);
        if ($temiz === '') {
            return null;
        }

        $temiz = (string) preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $temiz);
        $cozulmus = json_decode($temiz, true);
        if (is_array($cozulmus)) {
            return $cozulmus;
        }

        if (preg_match('/\{.*\}/s', $temiz, $m)) {
            $cozulmus = json_decode($m[0], true);
            if (is_array($cozulmus)) {
                return $cozulmus;
            }
        }

        return null;
    }

    private function kvkkMaskele(string $metin): string
    {
        return trim((string) preg_replace('/\b[1-9][0-9]{10}\b/', '[MASKELENDI]', $metin));
    }
}
