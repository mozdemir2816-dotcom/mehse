<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Yasal Belge Saklama Süreleri & Silme Koruma Yardımcıları:
 * - Kişisel sağlık dosyaları & Biyolojik etkenler (İşyeri Hekimi Yön. m.9/2-c): 15 yıl
 * - Kanserojen / Mutajen / Asbest maruziyet kayıtları (KMM Yön. m.17, Asbest Yön.): 40 yıl
 */
class YasalSaklama
{
    public const SAGLIK_YIL = 15;

    public const CMR_YIL = 40;

    public static function yil(bool $cmrVeyaAsbest = false): int
    {
        return $cmrVeyaAsbest ? self::CMR_YIL : self::SAGLIK_YIL;
    }

    public static function bitisTarihi(Carbon $referansTarih, bool $cmrVeyaAsbest = false): Carbon
    {
        return $referansTarih->copy()->addYears(static::yil($cmrVeyaAsbest));
    }

    public static function saklamaSuresiDevamEdiyorMu(Carbon $referansTarih, bool $cmrVeyaAsbest = false): bool
    {
        return static::bitisTarihi($referansTarih, $cmrVeyaAsbest)->isFuture();
    }

    public static function etiket(Carbon $referansTarih, bool $cmrVeyaAsbest = false): string
    {
        $yil = static::yil($cmrVeyaAsbest);
        $bitis = static::bitisTarihi($referansTarih, $cmrVeyaAsbest)->format('d.m.Y');
        $dayanak = $cmrVeyaAsbest ? 'KMM Yön. m.17 / Asbest Yön.' : 'İşyeri Hekimi Yön. m.9/2-c';

        return "{$yil} yıl yasal saklama ({$dayanak}) · Bitiş: {$bitis}";
    }
}
