<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Tüm Gemini sınıflarının ortak generateContent çağrısı. Ana model geçici olarak
 * yoğunsa (503 "high demand", 429 kota, 500) sıradaki yedek modelle aynı istek
 * tekrarlanır — 09.10.2026'da gemini-3.6-flash 503 verdiği için Talimat ve Saha
 * Raporu "AI ile Üret" boş dönüyordu. Zaman aşımında yedek denenmez (süre katlanmasın).
 */
class GeminiIstemci
{
    /** Yedek modele geçilen hata kodları — 404: model Google tarafında kapatılmış
     *  (15.10.2026 gemini-2.5-flash "no longer available"). */
    private const GECICI = [404, 429, 500, 503];

    /** @return array<int, string> denenecek modeller, sırasıyla */
    public static function modeller(): array
    {
        return collect([config('services.gemini.model', 'gemini-3.6-flash')])
            ->concat(config('services.gemini.yedek_modeller', []))
            ->filter()->unique()->values()->all();
    }

    /** @param  array<string, mixed>  $govde */
    public static function post(array $govde, int $timeout, ?int $connectTimeout = null): Response
    {
        // "Gemini'de elle yap" ile yapıştırılmış yanıt varsa API'ye gidilmez (GeminiElleMod, 12.11.2026).
        if ($elle = GeminiElleMod::kayitliYanit($govde)) {
            return $elle;
        }

        try {
            $yanit = self::gonder($govde, $timeout, $connectTimeout);

            // [O8 · 10.12.2026] Token sınırında kesilen yanıt (finishReason=MAX_TOKENS) yarım JSON demektir:
            // çıktı sınırı tanımlıysa iki katıyla (en çok 65536) bir kez yeniden istenir.
            if ($yanit->successful() && self::kesildiMi($yanit)) {
                $sinir = (int) data_get($govde, 'generationConfig.maxOutputTokens', 0);
                Log::warning('Gemini yanıtı token sınırında kesildi', ['sinir' => $sinir ?: 'model varsayılanı']);

                if ($sinir > 0 && $sinir < 65536) {
                    data_set($govde, 'generationConfig.maxOutputTokens', min(65536, $sinir * 2));
                    $yanit = self::gonder($govde, $timeout, $connectTimeout);
                }
            }
        } catch (ConnectionException $e) {
            GeminiElleMod::hazirla($govde);

            throw $e;
        }

        if ($yanit->failed()) {
            GeminiElleMod::hazirla($govde, $yanit->status());
        }

        return $yanit;
    }

    public static function kesildiMi(Response $yanit): bool
    {
        return strtoupper((string) data_get($yanit->json(), 'candidates.0.finishReason')) === 'MAX_TOKENS';
    }

    /** Yanıtın düz metni (birden çok parça varsa birleştirilir). */
    public static function metin(Response $yanit): string
    {
        return collect((array) data_get($yanit->json(), 'candidates.0.content.parts', []))
            ->map(fn ($p) => (string) ($p['text'] ?? ''))
            ->implode('');
    }

    /** Yanıt metnini JSON olarak çözer (kod çiti / ön-arka açıklama toleranslı); çözülemezse null. */
    public static function json(Response $yanit): mixed
    {
        $sonuc = self::jsonCoz(self::metin($yanit));

        if ($sonuc === null && self::kesildiMi($yanit)) {
            Log::warning('Gemini yanıtı kesik olduğu için JSON çözülemedi');
        }

        return $sonuc;
    }

    /**
     * "```json … ```" çitlerini ve JSON öncesi/sonrası açıklama metnini temizleyip çözer.
     * Bozuk veya yarım JSON'da null döner (çağıran sessizce boş sonuç yerine bunu hata sayar).
     */
    public static function jsonCoz(?string $metin): mixed
    {
        $metin = trim((string) $metin);
        if ($metin === '') {
            return null;
        }

        $dogrudan = json_decode($metin, true);
        if ($dogrudan !== null) {
            return $dogrudan;
        }

        if (preg_match('/```(?:json)?\s*(.+?)\s*```/is', $metin, $m)) {
            $citli = json_decode($m[1], true);
            if ($citli !== null) {
                return $citli;
            }
            $metin = $m[1];
        }

        $bas = strcspn($metin, '{[');
        $son = max((int) strrpos($metin, '}'), (int) strrpos($metin, ']'));
        if ($bas < strlen($metin) && $son > $bas) {
            return json_decode(substr($metin, $bas, $son - $bas + 1), true);
        }

        return null;
    }

    /** @param  array<string, mixed>  $govde */
    private static function gonder(array $govde, int $timeout, ?int $connectTimeout): Response
    {
        $modeller = self::modeller();

        // Yedekli deneme paylaşımlı sunucunun 30 sn PHP sınırını aşabilir (yerelde 42 sn ölçüldü).
        @set_time_limit(app()->runningInConsole() ? 0 : $timeout * count($modeller) + 30);   // komut satırında (zamanlayıcı, test) sınırsız kalır

        foreach ($modeller as $i => $model) {
            // [K4 · 10.12.2026] Anahtar adres yerine başlıkta: bağlantı hatası iletisi (cURL "... for <url>")
            // laravel.log'a yazıldığında API anahtarı artık günlüğe düşmez.
            $istek = Http::timeout($timeout)->withHeaders(['x-goog-api-key' => (string) config('services.gemini.key')]);
            if ($connectTimeout) {
                $istek = $istek->connectTimeout($connectTimeout);
            }

            $yanit = $istek->post(
                "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent",
                $govde
            );

            if (! in_array($yanit->status(), self::GECICI, true) || $i === count($modeller) - 1) {
                return $yanit;
            }

            Log::info('Gemini modeli geçici hata verdi, yedek modele geçiliyor', ['model' => $model, 'durum' => $yanit->status()]);
        }

        throw new ConnectionException('Gemini modeli tanımlı değil');
    }
}
