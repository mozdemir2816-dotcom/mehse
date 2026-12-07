<?php

namespace App\Support;

use Throwable;

/**
 * [M3] DomPDF ve toplu paket üretimlerinde yüksek çözünürlüklü telefon fotoğraflarını
 * (4–12 MB) belleği ve PHP süresini tüketmeden önce kontrollü boyuta indirger.
 *
 * - Görsel zaten küçükse (≤220 KB ve ≤$maxKenar px) orijinal yolu döndürür.
 * - Büyükse en uzun kenarı $maxKenar px olacak şekilde JPEG ($kalite%) olarak
 *   `storage/framework/cache/pdf-medya/` altında önbelleğe alır.
 * - GD eklentisi yoksa veya dosya bozuksa güvenli biçimde orijinal yola düşer.
 */
class PdfMedyaOptimize
{
    public const VARSAYILAN_MAX_KENAR = 1200;

    public const VARSAYILAN_KALITE = 78;

    public const ESK_BAYT = 225280; // 220 KB

    public static function yol(
        string $orijinalYol,
        int $maxKenar = self::VARSAYILAN_MAX_KENAR,
        int $kalite = self::VARSAYILAN_KALITE,
    ): string {
        if (! is_file($orijinalYol) || ! function_exists('imagecreatefromstring') || ! function_exists('imagejpeg')) {
            return $orijinalYol;
        }

        try {
            $boyut = @filesize($orijinalYol) ?: 0;
            $bilgi = @getimagesize($orijinalYol);
            if (! $bilgi || empty($bilgi[0]) || empty($bilgi[1])) {
                return $orijinalYol;
            }

            [$genislik, $yukseklik] = [(int) $bilgi[0], (int) $bilgi[1]];

            // Zaten hem küçük hem hedef piksel tavanının altındaysa dokunma
            if ($boyut <= self::ESK_BAYT && $genislik <= $maxKenar && $yukseklik <= $maxKenar) {
                return $orijinalYol;
            }

            $hedefDizin = storage_path('framework/cache/pdf-medya');
            if (! is_dir($hedefDizin)) {
                @mkdir($hedefDizin, 0775, true);
            }

            $anahtar = sha1($orijinalYol.'|'.(@filemtime($orijinalYol) ?: 0).'|'.$maxKenar.'|'.$kalite);
            $hedefYol = $hedefDizin.DIRECTORY_SEPARATOR.$anahtar.'.jpg';

            if (is_file($hedefYol) && filesize($hedefYol) > 0) {
                return $hedefYol;
            }

            $ham = @file_get_contents($orijinalYol);
            if ($ham === false) {
                return $orijinalYol;
            }

            $kaynak = @imagecreatefromstring($ham);
            if (! $kaynak) {
                return $orijinalYol;
            }

            $oran = min(1.0, $maxKenar / max($genislik, $yukseklik));
            $yeniW = max(1, (int) round($genislik * $oran));
            $yeniH = max(1, (int) round($yukseklik * $oran));

            $tuval = imagecreatetruecolor($yeniW, $yeniH);
            $beyaz = imagecolorallocate($tuval, 255, 255, 255);
            imagefill($tuval, 0, 0, $beyaz);
            imagecopyresampled($tuval, $kaynak, 0, 0, 0, 0, $yeniW, $yeniH, $genislik, $yukseklik);

            $yazildi = @imagejpeg($tuval, $hedefYol, max(40, min(95, $kalite)));
            imagedestroy($tuval);
            imagedestroy($kaynak);

            return ($yazildi && is_file($hedefYol) && filesize($hedefYol) > 0) ? $hedefYol : $orijinalYol;
        } catch (Throwable) {
            return $orijinalYol;
        }
    }
}
