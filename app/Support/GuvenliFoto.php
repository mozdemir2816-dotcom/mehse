<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Saha, DÖF, olay ve tutanak fotoğraf yüklemeleri için merkezi sunucu doğrulaması
 * ve SHA-256 içerik tekilleştirme (aynı fotoğraf ikinci kez yüklendiğinde diskte
 * mükerrer kopya oluşturmaz, tekil hash yolunu yeniden kullanır).
 */
final class GuvenliFoto
{
    public const UZANTILAR = ['jpg', 'jpeg', 'png', 'webp'];

    public const MAX_BAYT = 10 * 1024 * 1024;

    public static function gecerliMi(mixed $dosya): bool
    {
        if (! $dosya instanceof UploadedFile || ! $dosya->isValid()) {
            return false;
        }

        $uzanti = strtolower($dosya->getClientOriginalExtension());
        $mime = strtolower((string) $dosya->getMimeType());

        return in_array($uzanti, self::UZANTILAR, true)
            && in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)
            && $dosya->getSize() <= self::MAX_BAYT;
    }

    /**
     * Güvenli fotoğrafı SHA-256 parmak iziyle tekilleştirerek kaydeder.
     * Aynı içerik ilgili klasörde zaten varsa mevcut yolu döndürür.
     */
    public static function yukle(mixed $dosya, string $klasor, string $disk = 'public'): ?string
    {
        if (! self::gecerliMi($dosya)) {
            return null;
        }

        /** @var UploadedFile $dosya */
        $gercekYol = $dosya->getRealPath();
        $uzanti = strtolower($dosya->getClientOriginalExtension());
        $temizKlasor = trim($klasor, '/');

        if ($gercekYol && is_readable($gercekYol)) {
            $hash = hash_file('sha256', $gercekYol);
            if ($hash !== false) {
                $dosyaAdi = 'sha256-'.$hash.'.'.$uzanti;
                $hedef = $temizKlasor.'/'.$dosyaAdi;

                if (Storage::disk($disk)->exists($hedef)) {
                    return $hedef;
                }

                return $dosya->storeAs($temizKlasor, $dosyaAdi, $disk);
            }
        }

        return $dosya->store($temizKlasor, $disk);
    }

    /** Kayıtlı fotoğrafın SHA-256 doğrulama özetini döndürür. */
    public static function sha256(string $yol, string $disk = 'public'): ?string
    {
        if (! Storage::disk($disk)->exists($yol)) {
            return null;
        }

        $tamYol = Storage::disk($disk)->path($yol);

        return is_readable($tamYol) ? (hash_file('sha256', $tamYol) ?: null) : null;
    }
}
