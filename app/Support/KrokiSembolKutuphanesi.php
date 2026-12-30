<?php

namespace App\Support;

/**
 * ISO 7010 & TS ISO 23601 yerel vektörel SVG sembol kütüphanesi.
 *
 * Tüm SVG dosyaları `public/assets/kroki-sembolleri/` altında yerel olarak
 * tutulur; dış CDN/URL çağrısı yapılmaz. Hem 2B/3B editörlerde, hem PNG/SVG
 * dışa aktarımda, hem de DomPDF çıktısında tek kaynaktan servis edilir.
 */
class KrokiSembolKutuphanesi
{
    public const KLASOR = 'assets/kroki-sembolleri';

    /** Standart ISO 7010 / TS ISO 23601 dosya kodları (62 yerel vektörel sembol). */
    public const KODLAR = [
        // Acil Çıkış ve İlk Yardım (ISO 7010 E Serisi — #008B45)
        'E001', 'E002', 'E007', 'E003', 'E004', 'E008', 'E009', 'E010', 'E011', 'E012', 'E013', 'E016', 'E017', 'E018', 'E019', 'E024', 'E026',
        // Yangınla Mücadele & Tesisat (ISO 7010 F Serisi & TS ISO 23601 — #B52221)
        'F001', 'F002', 'F003', 'F004', 'F005', 'F006', 'F007', 'F008', 'F009', 'F010', 'F011', 'F012', 'F013', 'F014', 'F015', 'F016', 'F017', 'F018',
        'PLAN_HYDRANT', 'PLAN_SIAMESE', 'PLAN_SPRINKLER', 'PLAN_FIRE_PUMP', 'PLAN_DETECTOR',
        // Tehlike, Özel Risk & Yasak (ISO 7010 W & P Serisi)
        'W001', 'W002', 'W003', 'W009', 'W012', 'W016', 'W017', 'W021', 'W023', 'W026', 'W029',
        'P020', 'P002', 'P003',
        // Plan Özel İşaretleri, Tesisat & Vaziyet (TS ISO 23601)
        'PLAN_YOU_ARE_HERE', 'PLAN_ARROW', 'PLAN_GAS_VALVE', 'PLAN_WATER_VALVE', 'PLAN_ELECTRIC_MAIN',
        'PLAN_EMERG_LIGHT', 'PLAN_GENERATOR', 'PLAN_WINDSOCK',
    ];

    /**
     * Geriye dönük uyumluluk haritası: eski 2B ve 3B sembol anahtarlarını
     * standart ISO 7010 / TS ISO 23601 SVG kodlarına eşler.
     *
     * @var array<string, string>
     */
    public const ESKI_HARITA = [
        // Eski 2B anahtarları
        'cikis' => 'E002',
        'cikis_sol' => 'E001',
        'cikis_sag' => 'E002',
        'toplanma' => 'E007',
        'merdiven' => 'F003',
        'ilkyardim' => 'E003',
        'sedye' => 'E013',
        'goz_dusu' => 'E011',
        'acil_dus' => 'E012',
        'aed' => 'E010',
        'engelli' => 'E026',
        'acil_telefon' => 'F006',
        'buradasiniz' => 'PLAN_YOU_ARE_HERE',
        'sondurucu' => 'F001',
        'co2' => 'F001',
        'kkt' => 'F001',
        'kopuk' => 'F001',
        'hidrant' => 'F002',
        'dis_hidrant' => 'PLAN_HYDRANT',
        'sprinkler' => 'PLAN_SPRINKLER',
        'yangin_kapisi' => 'F007',
        'acil_lamba' => 'PLAN_EMERG_LIGHT',
        'kum' => 'F004',
        'alarm' => 'F005',
        'siren' => 'F018',
        'elektrik' => 'W012',
        'parlayici' => 'W021',
        'patlayici' => 'W002',
        'zehirli' => 'W016',
        'biyolojik' => 'W009',
        'sigara' => 'P002',
        'acik_alev' => 'P003',
        'asansor' => 'P020',
        'elektrik_pano' => 'PLAN_ELECTRIC_MAIN',
        'gaz_vana' => 'PLAN_GAS_VALVE',
        'vana' => 'PLAN_GAS_VALVE',
        'su_vana' => 'PLAN_WATER_VALVE',
        // Eski 3B anahtarları
        'YOU' => 'PLAN_YOU_ARE_HERE',
        'KGV' => 'PLAN_GAS_VALVE',
        'KES' => 'PLAN_ELECTRIC_MAIN',
        'VANA' => 'PLAN_GAS_VALVE',
        'ELEKTRIK' => 'PLAN_ELECTRIC_MAIN',
        'DR' => 'PLAN_ARROW',
        'DD' => 'PLAN_ARROW',
        'DL' => 'PLAN_ARROW',
        'DU' => 'PLAN_ARROW',
    ];

    /** @var array<string, string> */
    private static array $onbellek = [];

    /** Verilen sembol anahtarını (yeni veya eski) standart SVG koduna çözer. */
    public static function svgKodu(string $tip): ?string
    {
        if (in_array($tip, self::KODLAR, true)) {
            return $tip;
        }

        return self::ESKI_HARITA[$tip] ?? null;
    }

    /** Yerel disk yolu (`public/assets/kroki-sembolleri/{KOD}.svg` veya cPanel `public_html` kökü). */
    public static function dosyaYolu(string $tip): ?string
    {
        $kod = self::svgKodu($tip);

        if ($kod === null) {
            return null;
        }

        $goreli = self::KLASOR.'/'.$kod.'.svg';
        $yol = public_path($goreli);
        if (is_file($yol)) {
            return $yol;
        }

        // cPanel düzeni (public_html/mehse-app): FTP kökündeki public_html/assets/... yedek yolu
        $kokYol = dirname(base_path()).DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $goreli);

        return is_file($kokYol) ? $kokYol : null;
    }

    /** Tarayıcıdan erişilebilir göreli asset URL'si. */
    public static function url(string $tip): ?string
    {
        $kod = self::svgKodu($tip);

        return $kod !== null ? asset(self::KLASOR.'/'.$kod.'.svg') : null;
    }

    /** Minify edilmiş ham `<svg ...>...</svg>` içeriğini döndürür. */
    public static function svgIcerik(string $tip): ?string
    {
        $kod = self::svgKodu($tip);

        if ($kod === null) {
            return null;
        }

        if (isset(self::$onbellek[$kod])) {
            return self::$onbellek[$kod];
        }

        $yol = self::dosyaYolu($kod);

        if ($yol === null) {
            return null;
        }

        $icerik = trim((string) file_get_contents($yol));

        return self::$onbellek[$kod] = $icerik;
    }

    /**
     * Üst bir `<svg>` içine gömülebilecek ortalanmış `<g transform="translate(...) scale(...)">`
     * öğesi döndürür. İç içe `<svg>` yerine saf `<g>` dönüşümü kullanıldığı için
     * tarayıcı, A4/A3/A0 vektör SVG ve DomPDF (php-svg-lib) motorlarında birebir ölçeklenir.
     */
    public static function icSvg(string $tip, float $boyut = 44.0): ?string
    {
        $ham = self::svgIcerik($tip);

        if ($ham === null) {
            return null;
        }

        $vx = 0.0;
        $vy = 0.0;
        $vw = 200.0;
        $vh = 200.0;

        if (preg_match('/viewBox="([^"]+)"/i', $ham, $m)) {
            $p = preg_split('/[\s,]+/', trim($m[1]));
            if (count($p) === 4) {
                $vx = (float) $p[0];
                $vy = (float) $p[1];
                $vw = max(1.0, (float) $p[2]);
                $vh = max(1.0, (float) $p[3]);
            }
        }

        $ic = preg_replace('/^<svg\b[^>]*>|<\/svg>\s*$/i', '', $ham);
        $olcek = $boyut / max($vw, $vh);
        $tx = round(-($vw * $olcek) / 2 - ($vx * $olcek), 3);
        $ty = round(-($vh * $olcek) / 2 - ($vy * $olcek), 3);
        $sc = round($olcek, 5);

        return sprintf('<g transform="translate(%s,%s) scale(%s)">%s</g>', $tx, $ty, $sc, $ic);
    }

    /** Base64 Data URI (`data:image/svg+xml;base64,...`) — iframe srcdoc Canvas & DomPDF uyumlu. */
    public static function dataUri(string $tip): ?string
    {
        $ham = self::svgIcerik($tip);

        return $ham !== null ? 'data:image/svg+xml;base64,'.base64_encode($ham) : null;
    }

    /** @return array<string, string> Tüm 21 standart kodun ham SVG içerikleri */
    public static function tumSvgIcerikleri(): array
    {
        $sonuc = [];
        foreach (self::KODLAR as $kod) {
            $svg = self::svgIcerik($kod);
            if ($svg !== null) {
                $sonuc[$kod] = $svg;
            }
        }

        return $sonuc;
    }

    /** @return array<string, string> Tüm 21 standart kodun base64 SVG Data URI'ları */
    public static function tumDataUriler(): array
    {
        $sonuc = [];
        foreach (self::KODLAR as $kod) {
            $uri = self::dataUri($kod);
            if ($uri !== null) {
                $sonuc[$kod] = $uri;
            }
        }

        return $sonuc;
    }

    /** @return array<string, string> Tüm 21 standart kodun yerel asset URL'leri */
    public static function tumUrller(): array
    {
        $sonuc = [];
        foreach (self::KODLAR as $kod) {
            $sonuc[$kod] = asset(self::KLASOR.'/'.$kod.'.svg');
        }

        return $sonuc;
    }
}
