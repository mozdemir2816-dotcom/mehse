<?php

namespace App\Support;

/**
 * PDF künyesi için belge numarası: ÖNEK-YIL-SIRA (ör. ITT-2026-0042).
 * Veritabanına yeni sütun gerektirmez; kaydın kimliğinden ve yılından türetilir,
 * aynı kayıt için her zaman aynı numarayı verir (YillikPlan::belgeNo ile aynı biçim).
 */
class BelgeNo
{
    public static function uret(string $onek, mixed $tarih, int|string|null $sira): string
    {
        $yil = $tarih instanceof \DateTimeInterface ? (int) $tarih->format('Y') : (int) (is_numeric($tarih) ? $tarih : now()->year);

        return sprintf('%s-%d-%04d', $onek, $yil ?: now()->year, (int) ($sira ?: 1));
    }
}
