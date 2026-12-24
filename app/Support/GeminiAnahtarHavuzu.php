<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Merkezi Gemini / AI İSG Çoklu API Anahtarı Havuzu (Key Rotation & Cooldown Fallback).
 *
 * - `AI_ISG_API_KEYS` (virgülle ayrılmış) + geriye dönük uyumlu tekli `AI_ISG_API_KEY`
 *   ve Gemini yedek anahtarlarını tekilleştirilmiş havuzda toplar.
 * - Round-robin başlangıç imleci ile yükü dengeler; HTTP 429 (kota/rate-limit) veya
 *   503 (unavailable) dönen anahtarı Laravel Cache üzerinde kısa süreli (varsayılan 60 sn)
 *   soğumaya alır ve anında sıradaki müsait anahtara geçer.
 * - Güvenlik: Anahtarın kendisini ASLA loglamaz; yalnızca indeksini (`key#1`, `key#2`)
 *   ve HTTP durum kodunu yazar.
 */
class GeminiAnahtarHavuzu
{
    public const VARSAYILAN_SOGUMA_SANIYE = 60;

    private const SOGUMA_ONEK = 'mehse:ai_key_cooldown:';

    private const IMLEC_ANAHTAR = 'mehse:ai_key_rr_idx';

    public const TUM_ANAHTARLAR_SOGUMADA_MESAJI = 'Tüm AI API anahtarları geçici yoğunluk/kota sınırı nedeniyle kısa süreli soğumada (60 sn). Kısa süre sonra tekrar deneyebilirsiniz; bu sırada kural tabanlı İSG önerisi hazırlandı.';

    /**
     * Yapılandırılmış tüm anahtarları öncelik sırasıyla ve tekilleştirilmiş olarak döndürür.
     *
     * @return array<int, string>
     */
    public static function tumAnahtarlar(): array
    {
        $parcala = static function (mixed $deger): array {
            if (is_array($deger)) {
                return array_values(array_filter(array_map(static fn ($k) => trim((string) $k), $deger)));
            }

            return array_values(array_filter(array_map('trim', explode(',', (string) $deger))));
        };

        $coklu = $parcala(config('services.ai_isg.api_keys', []));
        $tekli = $parcala(config('services.ai_isg.api_key', ''));
        $havuz = [...$coklu, ...$tekli];

        $provider = strtolower((string) config('services.ai_isg.provider', 'gemini'));
        if ($provider === 'gemini' && $coklu === [] && ($tekli === [] || $tekli === $parcala(config('services.gemini.key', '')))) {
            $havuz = [...$havuz, ...$parcala(config('services.gemini.yedek_anahtarlar', []))];
        }

        return array_values(array_unique($havuz));
    }

    /**
     * Şu an soğumada olmayan (müsait) anahtarları round-robin başlangıcından itibaren sırayla döndürür.
     *
     * @return array<int, array{indeks: int, etiket: string, anahtar: string}>
     */
    public static function musaitAnahtarlar(bool $imleciIlerlet = true): array
    {
        $tum = self::tumAnahtarlar();
        $toplam = count($tum);
        if ($toplam === 0) {
            return [];
        }

        $baslangic = 0;
        if ($toplam > 1) {
            try {
                $mevcut = (int) Cache::get(self::IMLEC_ANAHTAR, 0);
                $baslangic = $mevcut % $toplam;
                if ($imleciIlerlet) {
                    Cache::put(self::IMLEC_ANAHTAR, ($baslangic + 1) % $toplam, now()->addHours(12));
                }
            } catch (\Throwable) {
                $baslangic = 0;
            }
        }

        $sirali = [];
        for ($i = 0; $i < $toplam; $i++) {
            $pos = ($baslangic + $i) % $toplam;
            $anahtar = $tum[$pos];
            if (self::sogumadaMi($anahtar)) {
                continue;
            }

            $indeks = $pos + 1;
            $sirali[] = [
                'indeks' => $indeks,
                'etiket' => 'key#'.$indeks,
                'anahtar' => $anahtar,
            ];
        }

        return $sirali;
    }

    /** Bir anahtarı HTTP 429/503 sonrası belirtilen süre (varsayılan 60 sn) soğumaya alır. */
    public static function sogumayaAl(
        string $anahtar,
        int $indeks,
        int $httpDurum,
        int $saniye = self::VARSAYILAN_SOGUMA_SANIYE,
        string $servis = 'AI',
    ): void {
        try {
            Cache::put(self::sogumaCacheAnahtari($anahtar), $httpDurum, now()->addSeconds(max(5, $saniye)));
        } catch (\Throwable) {
            // Cache sürücüsü geçici erişilemezse akışı bozma.
        }

        Log::warning("{$servis}: key#{$indeks} geçici hata verdi, {$saniye} sn soğumaya alındı.", [
            'key' => 'key#'.$indeks,
            'status' => $httpDurum,
            'cooldown_sn' => $saniye,
        ]);
    }

    public static function sogumadaMi(string $anahtar): bool
    {
        try {
            return Cache::has(self::sogumaCacheAnahtari($anahtar));
        } catch (\Throwable) {
            return false;
        }
    }

    public static function tumAnahtarlarSogumadaMi(): bool
    {
        $tum = self::tumAnahtarlar();
        if ($tum === []) {
            return false;
        }

        foreach ($tum as $anahtar) {
            if (! self::sogumadaMi($anahtar)) {
                return false;
            }
        }

        return true;
    }

    /** Tüm yapılandırılmış anahtarların soğuma ve round-robin imlecini sıfırlar (test/bakım için). */
    public static function sogumalariTemizle(): void
    {
        try {
            foreach (self::tumAnahtarlar() as $anahtar) {
                Cache::forget(self::sogumaCacheAnahtari($anahtar));
            }
            Cache::forget(self::IMLEC_ANAHTAR);
        } catch (\Throwable) {
        }
    }

    public static function geciciSogumaDurumuMu(int $status): bool
    {
        return in_array($status, [429, 503], true);
    }

    private static function sogumaCacheAnahtari(string $anahtar): string
    {
        return self::SOGUMA_ONEK.substr(hash('sha256', $anahtar), 0, 24);
    }
}
