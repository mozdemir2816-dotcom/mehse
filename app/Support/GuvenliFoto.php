<?php

namespace App\Support;

use Filament\Notifications\Notification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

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

    /**
     * [O3 · 10.12.2026] Girişsiz (QR) formlardan gelen fotoğrafı GD ile yeniden kodlayarak kaydeder:
     * EXIF / GPS konumu, cihaz bilgisi ve fotoğrafa gömülü her türlü ek veri silinir (KVKK — anonim
     * bildirimin konumu ele vermemesi), görüntü dışı içerik (polyglot dosya) taşınamaz. Telefonun
     * yön (Orientation) bilgisi kayıttan önce uygulanır; uzun kenar en çok 2560 px'e küçültülür.
     * GD yoksa veya görüntü çözülemezse null döner (çağıran fotoğrafsız devam eder).
     */
    public static function konumsuzYukle(mixed $dosya, string $klasor, string $disk = 'public'): ?string
    {
        if (! self::gecerliMi($dosya) || ! function_exists('imagecreatefromstring')) {
            return null;
        }

        /** @var UploadedFile $dosya */
        $ham = @file_get_contents((string) $dosya->getRealPath());
        $gorsel = $ham !== false ? @imagecreatefromstring($ham) : false;
        if ($gorsel === false) {
            return null;
        }

        if (function_exists('exif_read_data') && strtolower((string) $dosya->getMimeType()) === 'image/jpeg') {
            $yon = (int) (@exif_read_data((string) $dosya->getRealPath())['Orientation'] ?? 1);
            $aci = match ($yon) {
                3 => 180,
                6 => -90,
                8 => 90,
                default => 0,
            };
            if ($aci !== 0 && ($donmus = imagerotate($gorsel, $aci, 0)) !== false) {
                imagedestroy($gorsel);
                $gorsel = $donmus;
            }
        }

        $g = imagesx($gorsel);
        $y = imagesy($gorsel);
        $uzun = max($g, $y);
        if ($uzun > 2560) {
            $oran = 2560 / $uzun;
            $kucuk = imagescale($gorsel, max(1, (int) round($g * $oran)), max(1, (int) round($y * $oran)));
            if ($kucuk !== false) {
                imagedestroy($gorsel);
                $gorsel = $kucuk;
            }
        }

        ob_start();
        imagejpeg($gorsel, null, 85);
        $jpeg = (string) ob_get_clean();
        imagedestroy($gorsel);

        if ($jpeg === '') {
            return null;
        }

        $hedef = trim($klasor, '/').'/'.Str::random(40).'.jpg';
        Storage::disk($disk)->put($hedef, $jpeg);

        return $hedef;
    }

    /**
     * Birden çok fotoğrafı kaydeder; kabul edilmeyen (HEIC, 10 MB üstü vb.) varsa kullanıcıyı uyarır.
     *
     * @param  array<int, mixed>  $dosyalar
     * @return array<int, string>
     */
    public static function cokluYukle(array $dosyalar, string $klasor): array
    {
        $yollar = [];
        $reddedilen = [];

        foreach ($dosyalar as $dosya) {
            if ($yol = self::yukle($dosya, $klasor)) {
                $yollar[] = $yol;
            } elseif ($dosya instanceof UploadedFile) {
                $reddedilen[] = $dosya->getClientOriginalName();
            }
        }

        if ($reddedilen !== []) {
            Notification::make()
                ->title(count($reddedilen).' fotoğraf kaydedilemedi')
                ->body('Yalnız JPG, PNG veya WEBP (en fazla 10 MB) kabul edilir: '.implode(', ', $reddedilen))
                ->warning()->persistent()->send();
        }

        return $yollar;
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
