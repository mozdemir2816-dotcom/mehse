<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * [G5] KVKK m.6 Özel Nitelikli Sağlık Verisi — Geriye Uyumlu Şifreli Metin Cast'i (TEXT sütunları için).
 *
 * - Yeni / güncellenen kayıtları AES-256 ile "enc::..." biçiminde şifreler.
 * - Canlı veritabanındaki mevcut düz-metin kayıtları DecryptException fırlatmadan okur.
 */
class KvkkSifreliMetin implements CastsAttributes
{
    private const ON_EK = 'enc::';

    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        $str = (string) $value;
        if (! str_starts_with($str, self::ON_EK)) {
            return $str;
        }

        try {
            return Crypt::decryptString(substr($str, strlen(self::ON_EK)));
        } catch (DecryptException) {
            return $str;
        }
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        $str = (string) $value;
        if (str_starts_with($str, self::ON_EK)) {
            return $str;
        }

        return self::ON_EK.Crypt::encryptString($str);
    }
}
