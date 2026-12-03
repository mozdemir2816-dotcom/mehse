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
        $yol = public_path('images/marka/mehse-logo.png');

        return is_file($yol) ? $yol : null;
    }

    /** Kare MEHSE "M" sembolü (altbilgi, rozet, dar hücreler için). */
    public static function sembolYolu(): ?string
    {
        $yol = public_path('images/marka/mehse-isaret.png');

        return is_file($yol) ? $yol : null;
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
