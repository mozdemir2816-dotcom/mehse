<?php

namespace App\Support;

/**
 * T.C. kimlik numarası ve vergi kimlik numarası (VKN) kontrol hanesi doğrulaması — site denetimi 22.11 madde 12
 * (11.12.2026): fatura bilgilerinde yalnız hane sayısı denetleniyordu ("11111111111" geçiyordu).
 * Yalnız biçim/algoritma denetimidir; numaranın gerçekten birine ait olduğunu (NVİ/GİB sorgusu) denetlemez.
 */
class KimlikNoDogrulayici
{
    public static function tcGecerli(?string $no): bool
    {
        $no = trim((string) $no);
        if (! preg_match('/^[1-9]\d{10}$/', $no)) {
            return false;
        }

        $d = array_map('intval', str_split($no));
        $tek = $d[0] + $d[2] + $d[4] + $d[6] + $d[8];
        $cift = $d[1] + $d[3] + $d[5] + $d[7];

        if (((($tek * 7) - $cift) % 10 + 10) % 10 !== $d[9]) {
            return false;
        }

        return array_sum(array_slice($d, 0, 10)) % 10 === $d[10];
    }

    public static function vknGecerli(?string $no): bool
    {
        $no = trim((string) $no);
        if (! preg_match('/^\d{10}$/', $no)) {
            return false;
        }

        $d = array_map('intval', str_split($no));
        $toplam = 0;
        for ($i = 0; $i < 9; $i++) {
            $tmp = ($d[$i] + 9 - $i) % 10;
            $deger = ($tmp * (2 ** (9 - $i))) % 9;
            if ($tmp !== 0 && $deger === 0) {
                $deger = 9;
            }
            $toplam += $deger;
        }

        return (10 - ($toplam % 10)) % 10 === $d[9];
    }

    /** Kurumsal faturada 10 hane VKN, şahıs şirketinde 11 hane TC; bireyselde yalnız TC. */
    public static function faturaNoGecerli(?string $no, bool $kurumsal): bool
    {
        $no = trim((string) $no);

        return strlen($no) === 10 ? ($kurumsal && static::vknGecerli($no)) : static::tcGecerli($no);
    }
}
