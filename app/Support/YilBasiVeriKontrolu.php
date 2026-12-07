<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Her yıl elle güncellenmesi gereken yasal veriler eskidiyse bunu görünür kılar (denetim 07.12.2026, ISG6).
 * Rakam/tarih TAHMİN EDİLMEZ; yalnız "güncelleme gerekiyor" uyarısı üretilir.
 */
final class YilBasiVeriKontrolu
{
    /** İPC taban tutarlarının yılı, içinde bulunulan yıldan eskiyse true. */
    public static function ipcEskiMi(?Carbon $bugun = null): bool
    {
        $bugun ??= Carbon::today();

        return (int) config('isg.ipc_taban_tutarlar.yil', 0) < $bugun->year;
    }

    /** Dinî bayram günleri listesinde verilen yıla ait hiç tarih yoksa true. */
    public static function bayramEksikMi(int $yil): bool
    {
        foreach ((array) config('isg.resmi_tatiller', []) as $tarih) {
            if (str_starts_with((string) $tarih, $yil.'-')) {
                return false;
            }
        }

        return true;
    }

    /**
     * Bildirim Merkezi için uyarılar: İPC tutarları eskidiyse; 1 Kasım'dan itibaren bir sonraki yılın bayram
     * tarihleri yoksa (yıl dönümünde SGK 3 iş günü sayımı bayramı atlamaz).
     *
     * @return array<int, array{anahtar: string, baslik: string, aciklama: string}>
     */
    public static function uyarilar(?Carbon $bugun = null): array
    {
        $bugun ??= Carbon::today();
        $uyari = [];

        if (self::ipcEskiMi($bugun)) {
            $uyari[] = [
                'anahtar' => 'genel:ipc_tutar_eski:'.$bugun->year,
                'baslik' => $bugun->year.' İPC tutarlarını güncelleyin',
                'aciklama' => 'Ceza/Tebliğ hesabı '.config('isg.ipc_taban_tutarlar.yil').' tutarlarını kullanıyor. Yeniden değerleme tutarlarını resmî tebliğden config/isg.php içindeki ipc_taban_tutarlar bölümüne girin.',
            ];
        }

        $hedefYil = $bugun->month >= 11 ? $bugun->year + 1 : $bugun->year;
        if (self::bayramEksikMi($hedefYil)) {
            $uyari[] = [
                'anahtar' => 'genel:bayram_eksik:'.$hedefYil,
                'baslik' => $hedefYil.' dinî bayram tarihlerini ekleyin',
                'aciklama' => 'SGK 3 iş günü bildirim süresi hesabı için config/isg.php içindeki resmi_tatiller listesinde '.$hedefYil.' yılına ait tarih yok.',
            ];
        }

        return $uyari;
    }
}
