<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * [G5] KVKK m.6 Özel Nitelikli Sağlık Verisi — MySQL JSON Sütunu Uyumlu & Geriye Uyumlu Şifreli Dizi Cast'i.
 *
 * - Yeni / güncellenen dizileri geçerli JSON zarfı {"_kvkk_enc":"<AES-256>"} içinde saklar;
 *   bu sayede MySQL JSON sütunlarında (muayene_formlari.ek2, sistemik_muayene, tetkikler, saglik_gozetimleri.satirlar)
 *   şema değişikliği gerektirmeden çalışır.
 * - Mevcut düz JSON dizilerini geriye uyumlu biçimde şeffaf olarak okur.
 */
class KvkkSifreliDizi implements CastsAttributes
{
    private const ZARF_ANAHTARI = '_kvkk_enc';

    /** @return array<mixed>|null */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }

        $cozulmus = is_array($value) ? $value : json_decode((string) $value, true);
        if (! is_array($cozulmus)) {
            return null;
        }

        if (isset($cozulmus[self::ZARF_ANAHTARI]) && is_string($cozulmus[self::ZARF_ANAHTARI])) {
            try {
                $ham = Crypt::decryptString($cozulmus[self::ZARF_ANAHTARI]);
                $dizi = json_decode($ham, true);

                return is_array($dizi) ? $dizi : [];
            } catch (DecryptException) {
                return [];
            }
        }

        return $cozulmus;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        $dizi = is_array($value) ? $value : (json_decode((string) $value, true) ?? []);
        $json = json_encode($dizi, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return json_encode(
            [self::ZARF_ANAHTARI => Crypt::encryptString((string) $json)],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }
}
