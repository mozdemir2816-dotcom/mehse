<?php

namespace App\Support;

use Illuminate\Support\Arr;

/**
 * [M4] Tembel yüklenen (lazy-loaded) İSG statik katalog ve şablon deposu.
 *
 * `config/isg.php` monolitini her HTTP isteğinde ve `bootstrap/cache/config.php`
 * içinde yüzlerce KB taşımak yerine büyük statik katalogları (`haftalik_ekipman_kontrol`,
 * `talimat`, `ceza_teblig`, `kroki` vb.) `resources/data/isg/{anahtar}.php` altında
 * yalnız ihtiyaç duyulduğunda OPcache üzerinden yükler.
 *
 * Dosyası ayrılmamış çekirdek anahtarlar için şeffaf biçimde `config('isg.*')`
 * değerine düşer.
 */
class IsgVerisi
{
    /** @var array<string, mixed> */
    private static array $onbellek = [];

    /**
     * Nokta notasyonuyla veri okur (ör. `haftalik_ekipman_kontrol.tipler`, `talimat.kategoriler`).
     */
    public static function al(string $yol, mixed $varsayilan = null): mixed
    {
        $parcalar = explode('.', $yol, 2);
        $kok = $parcalar[0];
        $alt = $parcalar[1] ?? null;

        if (! array_key_exists($kok, self::$onbellek)) {
            $dosya = resource_path("data/isg/{$kok}.php");

            if (is_file($dosya)) {
                self::$onbellek[$kok] = require $dosya;
            } else {
                return config("isg.{$yol}", $varsayilan);
            }
        }

        if ($alt === null) {
            return self::$onbellek[$kok];
        }

        return Arr::get(self::$onbellek[$kok], $alt, $varsayilan);
    }

    /**
     * Çalışma zamanında (ör. `OzelEkipmanTipleri`) yüklü diziye öğe ekler.
     */
    public static function ekle(string $yol, mixed $deger): void
    {
        $parcalar = explode('.', $yol, 2);
        $kok = $parcalar[0];
        $alt = $parcalar[1] ?? null;

        // Önce dosyayı önbelleğe yükle
        self::al($kok);

        if (! array_key_exists($kok, self::$onbellek)) {
            config()->push("isg.{$yol}", $deger);

            return;
        }

        if ($alt === null) {
            if (is_array(self::$onbellek[$kok])) {
                self::$onbellek[$kok][] = $deger;
            }

            return;
        }

        $mevcut = Arr::get(self::$onbellek[$kok], $alt, []);
        if (! is_array($mevcut)) {
            $mevcut = [];
        }
        $mevcut[] = $deger;
        Arr::set(self::$onbellek[$kok], $alt, $mevcut);
    }

    /**
     * Bellek içi önbelleği temizler (özellikle testlerde temiz başlangıç için).
     */
    public static function sifirla(?string $kok = null): void
    {
        if ($kok === null) {
            self::$onbellek = [];

            return;
        }

        unset(self::$onbellek[$kok]);
    }
}
