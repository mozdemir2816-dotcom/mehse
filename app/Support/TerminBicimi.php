<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Throwable;

/**
 * Serbest metin termin alanı (ör. risk_maddeleri.termin: tarih ya da "Sürekli") — site denetimi 22.11 madde 11
 * (11.12.2026): "2026-10-22" biçimindeki tarih her yerde gg.aa.yyyy gösterilir; tarih olmayan metin aynen kalır.
 */
class TerminBicimi
{
    public static function goster(mixed $termin, string $bos = ''): string
    {
        if ($termin instanceof \DateTimeInterface) {
            return $termin->format('d.m.Y');
        }

        $metin = trim((string) $termin);
        if ($metin === '') {
            return $bos;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $metin)) {
            try {
                return Carbon::parse($metin)->format('d.m.Y');
            } catch (Throwable) {
                return $metin;
            }
        }

        return $metin;
    }
}
