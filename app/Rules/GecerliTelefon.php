<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Geçerli telefon numarası doğrulama kuralı:
 * - Yalnızca rakam, boşluk, +, parantez ve tire karakterlerine izin verir.
 * - Biçim karakterleri ayıklandıktan sonra en az 10 (ve en fazla 15) rakam bulunmasını zorunlu kılar.
 *   Böylece `((((((((((` veya `abc123` gibi geçersiz girdiler reddedilirken
 *   `+905321112233`, `0532 111 22 33`, `5300000000`, `(0532) 111-22-33` kabul edilir.
 */
class GecerliTelefon implements ValidationRule
{
    public const HATA_MESAJI = 'Geçerli bir telefon numarası girin (en az 10 rakam içermelidir; ör. 0532 111 22 33).';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $deger = trim((string) $value);

        if ($deger === '' || ! preg_match('/^[0-9+()\s\-]+$/', $deger)) {
            $fail(self::HATA_MESAJI);

            return;
        }

        $rakamlar = preg_replace('/\D/', '', $deger) ?? '';
        $uzunluk = strlen($rakamlar);

        if ($uzunluk < 10 || $uzunluk > 15) {
            $fail(self::HATA_MESAJI);
        }
    }
}
