<?php

namespace App\Support;

use App\Models\EkipmanAfisi;
use App\Models\IsEkipmani;

/**
 * Makine Güvenlik Kartı ve Afişleri için yerel TS EN ISO 7010 SVG piktogram kütüphanesi.
 *
 * Tüm SVG dosyaları `public/assets/iso7010-makine/{KOD}.svg` altında yerel olarak saklanır
 * (sıfır CDN/dış ağ bağımlılığı). DomPDF ile uyumlu base64 data URI üretir ve hem Türkçe
 * hem İngilizce standart etiketler sağlar.
 */
class Iso7010PiktogramKutuphanesi
{
    public const KLASOR = 'assets/iso7010-makine';

    /**
     * @var array<string, array{grup: 'kkd'|'uyari'|'yasak', tr: string, en: string}>
     */
    public const KODLAR = [
        // Zorunlu / Emredici (M — Mavi)
        'M002' => ['grup' => 'kkd', 'tr' => 'Talimatı oku', 'en' => 'Read manual'],
        'M003' => ['grup' => 'kkd', 'tr' => 'Kulak koruyucu', 'en' => 'Ear protection'],
        'M004' => ['grup' => 'kkd', 'tr' => 'Koruyucu gözlük', 'en' => 'Eye protection'],
        'M008' => ['grup' => 'kkd', 'tr' => 'İş ayakkabısı', 'en' => 'Safety footwear'],
        'M009' => ['grup' => 'kkd', 'tr' => 'İş eldiveni', 'en' => 'Protective gloves'],
        'M010' => ['grup' => 'kkd', 'tr' => 'İş elbisesi / önlük', 'en' => 'Protective clothing'],
        'M013' => ['grup' => 'kkd', 'tr' => 'Yüz siperi', 'en' => 'Face shield'],
        'M014' => ['grup' => 'kkd', 'tr' => 'Baret', 'en' => 'Head protection'],
        'M015' => ['grup' => 'kkd', 'tr' => 'Yüksek gör. yelek', 'en' => 'Hi-vis vest'],
        'M016' => ['grup' => 'kkd', 'tr' => 'Toz maskesi', 'en' => 'Dust mask'],
        'M018' => ['grup' => 'kkd', 'tr' => 'Emniyet kemeri', 'en' => 'Safety harness'],
        'M019' => ['grup' => 'kkd', 'tr' => 'Kaynak maskesi', 'en' => 'Welding mask'],
        'M020' => ['grup' => 'kkd', 'tr' => 'Araç emniyet kemeri', 'en' => 'Safety belt'],
        'M021' => ['grup' => 'kkd', 'tr' => 'Bakımda enerjiyi kes', 'en' => 'Lockout / Isolate'],

        // Uyarı (W — Sarı)
        'W001' => ['grup' => 'uyari', 'tr' => 'Genel uyarı', 'en' => 'General warning'],
        'W012' => ['grup' => 'uyari', 'tr' => 'Elektrik tehlikesi', 'en' => 'Electricity'],
        'W017' => ['grup' => 'uyari', 'tr' => 'Sıcak yüzey', 'en' => 'Hot surface'],
        'W021' => ['grup' => 'uyari', 'tr' => 'Yanıcı madde', 'en' => 'Flammable'],
        'W024' => ['grup' => 'uyari', 'tr' => 'El ezilme tehlikesi', 'en' => 'Hand crushing'],
        'W025' => ['grup' => 'uyari', 'tr' => 'Döner / hareketli parça', 'en' => 'Moving parts'],
        'W029' => ['grup' => 'uyari', 'tr' => 'Basınçlı kap / tüp', 'en' => 'Pressurized vessel'],

        // Yasak (P — Kırmızı)
        'P001' => ['grup' => 'yasak', 'tr' => 'Genel yasak', 'en' => 'Prohibited'],
        'P002' => ['grup' => 'yasak', 'tr' => 'Sigara içilmez', 'en' => 'No smoking'],
        'P003' => ['grup' => 'yasak', 'tr' => 'Açık alev yasak', 'en' => 'No open flame'],
        'P010' => ['grup' => 'yasak', 'tr' => 'Dokunmayınız', 'en' => 'Do not touch'],
        'P013' => ['grup' => 'yasak', 'tr' => 'Cep telefonu yasak', 'en' => 'No mobile phones'],
        'P017' => ['grup' => 'yasak', 'tr' => 'Yetkisiz giremez', 'en' => 'Authorized only'],
        'P024' => ['grup' => 'yasak', 'tr' => 'Eldivenle çalışılmaz', 'en' => 'No gloves'],
    ];

    /** @var array<string, string> */
    private static array $uriOnbellek = [];

    public static function dosyaYolu(string $kod): string
    {
        return public_path(self::KLASOR.'/'.strtoupper(trim($kod)).'.svg');
    }

    public static function svgIcerik(string $kod): ?string
    {
        $yol = static::dosyaYolu($kod);

        return is_file($yol) ? (string) file_get_contents($yol) : null;
    }

    public static function dataUri(string $kod): ?string
    {
        $kod = strtoupper(trim($kod));
        if (isset(static::$uriOnbellek[$kod])) {
            return static::$uriOnbellek[$kod];
        }

        $svg = static::svgIcerik($kod);
        if ($svg === null || $svg === '') {
            return null;
        }

        return static::$uriOnbellek[$kod] = 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /**
     * KKD adından (config('ekipman_afis.kkd')) ISO 7010 M-kodunu döndürür.
     */
    public static function kkdKodu(string $kkdAdi): ?string
    {
        $harita = config('ekipman_afis.kkd', []);
        if (isset($harita[$kkdAdi])) {
            return $harita[$kkdAdi];
        }

        $hedef = EkipmanKatalogu::norm($kkdAdi);
        foreach ($harita as $ad => $kod) {
            if (EkipmanKatalogu::norm($ad) === $hedef) {
                return $kod;
            }
        }

        return match (true) {
            str_contains($hedef, 'baret') => 'M014',
            str_contains($hedef, 'gozluk') => 'M004',
            str_contains($hedef, 'siper') => 'M013',
            str_contains($hedef, 'kaynak') => 'M019',
            str_contains($hedef, 'kulak') => 'M003',
            str_contains($hedef, 'maske') => 'M016',
            str_contains($hedef, 'eldiven') => 'M009',
            str_contains($hedef, 'ayakkabi') => 'M008',
            str_contains($hedef, 'yelek') => 'M015',
            str_contains($hedef, 'elbise') || str_contains($hedef, 'onluk') => 'M010',
            str_contains($hedef, 'arac') && str_contains($hedef, 'kemer') => 'M020',
            str_contains($hedef, 'kemer') => 'M018',
            default => null,
        };
    }

    /**
     * Dil seçeneğine göre ISO 7010 etiketini döndürür.
     */
    public static function etiket(string $kod, string $dil = 'tr', ?string $ozelTr = null): string
    {
        $kod = strtoupper(trim($kod));
        $kayit = self::KODLAR[$kod] ?? null;
        $tr = $ozelTr ?: ($kayit['tr'] ?? $kod);
        $en = $kayit['en'] ?? $tr;

        return match ($dil) {
            'en' => $en,
            'bi' => $tr === $en ? $tr : "{$tr} / {$en}",
            default => $tr,
        };
    }

    /**
     * Verilen ISO 7010 kod listesini blade'de doğrudan basılabilecek diziye çevirir.
     *
     * @param  array<int, string>  $kodlar
     * @param  array<string, string>  $ozelEtiketler  kod => özel Türkçe metin
     * @return array<int, array{kod: string, grup: string, etiket: string, uri: string}>
     */
    public static function ogeler(array $kodlar, string $dil = 'tr', array $ozelEtiketler = []): array
    {
        $sonuc = [];
        $goruldu = [];
        foreach ($kodlar as $kod) {
            $k = strtoupper(trim((string) $kod));
            if ($k === '' || isset($goruldu[$k])) {
                continue;
            }
            $uri = static::dataUri($k);
            if (! $uri) {
                continue;
            }
            $goruldu[$k] = true;
            $sonuc[] = [
                'kod' => $k,
                'grup' => self::KODLAR[$k]['grup'] ?? 'uyari',
                'etiket' => static::etiket($k, $dil, $ozelEtiketler[$k] ?? null),
                'uri' => $uri,
            ];
        }

        return $sonuc;
    }

    /**
     * KKD ad listesini (örn. ['Baret', 'İş eldiveni']) ISO 7010 SVG öğelerine dönüştürür.
     *
     * @param  array<int, string>  $kkdAdlari
     * @return array<int, array{kod: string, grup: string, etiket: string, uri: string}>
     */
    public static function kkdOgeleri(array $kkdAdlari, string $dil = 'tr'): array
    {
        $kodlar = [];
        $ozel = [];
        foreach ($kkdAdlari as $ad) {
            $kod = static::kkdKodu((string) $ad);
            if ($kod) {
                $kodlar[] = $kod;
                $ozel[$kod] = (string) $ad;
            }
        }

        return static::ogeler($kodlar, $dil, $ozel);
    }

    /**
     * Ekipman veya afiş profiline göre bağlamsal sarı uyarı (W) ve kırmızı yasak (P)
     * ISO 7010 piktogramlarını belirler.
     *
     * @return array{uyari: array<int, string>, yasak: array<int, string>, kkd: array<int, string>}
     */
    public static function ekipmanProfili(?IsEkipmani $e = null, ?EkipmanAfisi $afis = null, ?array $sablon = null): array
    {
        $uyari = $sablon['uyari'] ?? [];
        $yasak = $sablon['yasak'] ?? [];
        $kkd = $sablon['varsayilan_kkd'] ?? [];

        $metin = mb_strtolower(trim(implode(' ', array_filter([
            $e?->ekipman_adi,
            $e?->tip,
            $e?->kategori,
            $afis?->ad,
            $afis?->grup,
            $sablon['ad'] ?? null,
        ]))), 'UTF-8');

        $ek3 = $e ? (EkipmanEk3Meta::oku($e)['ek3_kalemi'] ?? '') : ($sablon['ek3'] ?? '');

        if (empty($uyari)) {
            $uyari = match (true) {
                str_contains($metin, 'torna') || str_contains($metin, 'matkap') || str_contains($metin, 'freze') || str_contains($metin, 'vals') || str_contains($metin, 'merdane') || str_contains($metin, 'testere') || str_contains($metin, 'planya') || str_contains($metin, 'hamur') || str_contains($metin, 'kıyma') || str_contains($metin, 'kiyma') => ['W025', 'W024', 'W012'],
                str_contains($metin, 'pres') || str_contains($metin, 'giyotin') || str_contains($metin, 'abkant') => ['W024', 'W012', 'W001'],
                $ek3 === 'T1_BASINCLI_KAP' || str_contains($metin, 'kazan') || str_contains($metin, 'kompres') || str_contains($metin, 'tank') || str_contains($metin, 'otoklav') || str_contains($metin, 'basınç') || str_contains($metin, 'basinc') => ['W029', 'W017', 'W012'],
                $ek3 === 'T3_ELEKTRIK_TOPRAKLAMA' || str_contains($metin, 'elektrik') || str_contains($metin, 'trafo') || str_contains($metin, 'pano') || str_contains($metin, 'jenerat') => ['W012', 'W001'],
                $ek3 === 'T3_YANGIN_TESISATI' || str_contains($metin, 'yangın') || str_contains($metin, 'yangin') || str_contains($metin, 'lpg') || str_contains($metin, 'boya') || str_contains($metin, 'fırın') || str_contains($metin, 'firin') => ['W021', 'W017', 'W001'],
                str_contains($metin, 'kaynak') || str_contains($metin, 'plazma') || str_contains($metin, 'şaloma') || str_contains($metin, 'saloma') => ['W017', 'W021', 'W012'],
                str_contains($ek3, 'T2_') || str_contains($metin, 'forklift') || str_contains($metin, 'vinç') || str_contains($metin, 'vinc') || str_contains($metin, 'platform') || str_contains($metin, 'manlift') => ['W001', 'W024'],
                default => ['W001', 'W012'],
            };
        }

        if (empty($yasak)) {
            $yasak = match (true) {
                str_contains($metin, 'torna') || str_contains($metin, 'sütunlu matkap') || str_contains($metin, 'sutunlu matkap') || str_contains($metin, 'freze') || str_contains($metin, 'planya') => ['P024', 'P010', 'P017'],
                $ek3 === 'T1_BASINCLI_KAP' || str_contains($metin, 'lpg') || str_contains($metin, 'gaz') || str_contains($metin, 'boya') => ['P002', 'P003', 'P017'],
                $ek3 === 'T3_ELEKTRIK_TOPRAKLAMA' || str_contains($metin, 'trafo') || str_contains($metin, 'pano') => ['P010', 'P017', 'P003'],
                str_contains($ek3, 'T2_') || str_contains($metin, 'forklift') || str_contains($metin, 'vinç') || str_contains($metin, 'vinc') => ['P013', 'P017'],
                default => ['P010', 'P017'],
            };
        }

        if (empty($kkd)) {
            $kkd = match (true) {
                $ek3 === 'T1_BASINCLI_KAP' => ['Koruyucu gözlük', 'Kulak koruyucu', 'İş ayakkabısı', 'İş eldiveni'],
                $ek3 === 'T3_ELEKTRIK_TOPRAKLAMA' => ['Koruyucu gözlük', 'İş eldiveni', 'İş ayakkabısı'],
                $ek3 === 'T3_YANGIN_TESISATI' => ['İş eldiveni', 'İş ayakkabısı', 'Yüksek görünürlüklü yelek'],
                str_contains($ek3, 'T2_') => ['Baret', 'İş ayakkabısı', 'Yüksek görünürlüklü yelek'],
                $ek3 === 'T4_TEZGAHLAR' => ['Koruyucu gözlük', 'Kulak koruyucu', 'İş ayakkabısı'],
                default => ['Koruyucu gözlük', 'İş ayakkabısı'],
            };
        }

        // Exproof ekipmanlarda ateş & sigara yasağı + yanıcı uyarı otomatik eklensin
        if ($e && (EkipmanEk3Meta::oku($e)['exproof'] ?? '') === 'evet') {
            $uyari = array_values(array_unique(array_merge(['W021'], $uyari)));
            $yasak = array_values(array_unique(array_merge(['P002', 'P003'], $yasak)));
        }

        return [
            'uyari' => array_slice(array_values(array_unique($uyari)), 0, 3),
            'yasak' => array_slice(array_values(array_unique($yasak)), 0, 3),
            'kkd' => array_values(array_unique($kkd)),
        ];
    }
}
