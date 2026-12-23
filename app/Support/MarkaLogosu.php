<?php

namespace App\Support;

use App\Models\Firma;

/**
 * MEHSE resmî marka logosu ve sembolü (public/images/marka/) için merkezi yardımcı.
 * Evraklarda (PDF, Word, Excel) düz "MEHSE İSG" metni yerine mehse.com sol üstteki
 * resmî MEHSE logosu (mehse-logo.png) ve M sembolü (mehse-isaret.png) kullanılır.
 */
class MarkaLogosu
{
    private static ?string $logoUriOnbellek = null;

    private static ?string $sembolUriOnbellek = null;

    /** Tam yatay MEHSE logosu (mehse.com sol üst — koyu/renkli, beyaz zeminli evraklar için). */
    public static function logoYolu(): ?string
    {
        return self::dosyaBul('mehse-logo.png');
    }

    /** Kare MEHSE "M" sembolü (altbilgi, rozet, dar hücreler için). */
    public static function sembolYolu(): ?string
    {
        return self::dosyaBul('mehse-isaret.png');
    }

    /**
     * Yerel (public/), canlı paylaşımlı hosting (public_html/ = dirname(base_path())) ve
     * uygulama içi kaynak klasörü (resources/belge/marka/) yollarının hepsini sırayla dener.
     */
    private static function dosyaBul(string $dosya): ?string
    {
        $adaylar = [
            resource_path('belge/marka/'.$dosya),
            public_path('images/marka/'.$dosya),
            dirname(base_path()).DIRECTORY_SEPARATOR.'images'.DIRECTORY_SEPARATOR.'marka'.DIRECTORY_SEPARATOR.$dosya,
        ];

        if (! empty($_SERVER['DOCUMENT_ROOT'])) {
            $adaylar[] = rtrim((string) $_SERVER['DOCUMENT_ROOT'], '/\\').DIRECTORY_SEPARATOR.'images'.DIRECTORY_SEPARATOR.'marka'.DIRECTORY_SEPARATOR.$dosya;
        }

        foreach ($adaylar as $yol) {
            if (is_file($yol)) {
                return $yol;
            }
        }

        return null;
    }

    public static function logoDataUri(): ?string
    {
        if (self::$logoUriOnbellek !== null) {
            return self::$logoUriOnbellek;
        }

        $yol = self::logoYolu();

        return self::$logoUriOnbellek = $yol
            ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($yol))
            : null;
    }

    public static function sembolDataUri(): ?string
    {
        if (self::$sembolUriOnbellek !== null) {
            return self::$sembolUriOnbellek;
        }

        $yol = self::sembolYolu();

        return self::$sembolUriOnbellek = $yol
            ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($yol))
            : null;
    }

    /** Firma logosu varsa onun dosya yolunu, yoksa resmî MEHSE logosu yolunu döndürür. */
    public static function firmaVeyaMehseYolu(?Firma $firma): ?string
    {
        if ($firma?->logo) {
            $tam = storage_path('app/public/'.$firma->logo);
            if (is_file($tam)) {
                return $tam;
            }
        }

        return self::logoYolu();
    }

    /** Firma logosu varsa onun data URI'sini, yoksa resmî MEHSE logosu data URI'sini döndürür. */
    /** İşaret ile "MEHSE" yazısı arasında dikey ayraç olan logo (katılım formu üst şeridi). */
    public static function ayracliLogoDataUri(): ?string
    {
        $yol = self::dosyaBul('mehse-logo-ayracli.png');

        return $yol ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($yol)) : self::logoDataUri();
    }

    public static function firmaVeyaMehseDataUri(?Firma $firma): ?string
    {
        if ($firma?->logo) {
            $tam = storage_path('app/public/'.$firma->logo);
            if (is_file($tam)) {
                $ext = strtolower(pathinfo($tam, PATHINFO_EXTENSION));
                $mime = in_array($ext, ['jpg', 'jpeg'], true) ? 'image/jpeg' : 'image/png';

                return 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($tam));
            }
        }

        return self::logoDataUri();
    }
}
