<?php

namespace App\Support;

/**
 * HAP Yeni Yıl Sihirbazı (21.12.2026, kullanıcı onayıyla).
 *
 * Her Ocak'ta 1443 sayfalık planın tamamı yerine yalnız yıldan yıla değişen yerler güncellenir:
 * tarih/revizyon, sayısal göstergeler, yıllık istatistik paragrafları, kişi listeleri, ek tablolar,
 * eğitim-tatbikat planı. Prosedürler (SOP, İşAT, Olaya Özel Plan gövdeleri) kilitli kalır.
 * Word şablonu değişmez; tüm değişiklikler Word çıktısı üretilirken uygulanır.
 */
class HapYeniYilSihirbaziServisi
{
    /** Kontrol listesi adımları: kod => [ad, açıklama, ilgili sekme] */
    public const ADIMLAR = [
        'tarih' => [
            'ad' => 'Tarih ve revizyon',
            'aciklama' => 'Plan yılı, ana plan ve belge başlıklarının (İşAT/SOP) revizyon tarihi, 15 Ocak / 15 Şubat, KAISER ve personel sayım tarihi.',
            'sekme' => 'ayarlar',
        ],
        'gosterge' => [
            'ad' => 'Sayısal göstergeler',
            'aciklama' => 'Yatak, yoğun bakım, personel, stok günleri, jeneratör, telsiz, asansör, yangın tüpü… Bir kez girilir, planda geçtiği her yere basılır.',
            'sekme' => 'sihirbaz',
        ],
        'istatistik' => [
            'ad' => 'Yıllık istatistik paragrafları',
            'aciklama' => 'Bölüm 1 birim tanıtımlarındaki “… yılında … hasta” gibi geçen yıla ait cümleler.',
            'sekme' => 'sihirbaz',
        ],
        'kisi' => [
            'ad' => 'Kişi listeleri',
            'aciklama' => 'OYE (asil/yedek), birim sorumluları, komisyon, UMKE / afet timleri, geri çağırma rehberi.',
            'sekme' => 'oye',
        ],
        'tablo' => [
            'ad' => 'Ek tablolar',
            'aciklama' => 'EK 4 tabloları, 72 saat listeleri, ekipman ve ilaç listeleri (Word Tablo Takibi).',
            'sekme' => 'word',
        ],
        'egitim' => [
            'ad' => 'Eğitim ve tatbikat planı',
            'aciklama' => 'Form-44 yıllık plan, masa başı / saha tatbikat tarihleri (Ocak ilk haftası), Form-45/46 raporları.',
            'sekme' => 'ekipler',
        ],
    ];

    /**
     * Sayısal göstergeler: kod => [ad, grup, yol (veri içi nokta yolu), baz (şablondaki değer), kalıplar (şablonda geçtiği ifadeler)].
     * Değer baz ile aynıysa Word'e dokunulmaz.
     */
    public const GOSTERGELER = [
        'tescilli_yatak' => ['ad' => 'Tescilli toplam yatak', 'grup' => 'Yatak', 'yol' => 'yatak_ve_fiziki.tescilli_toplam_yatak', 'baz' => 1435, 'kaliplar' => ['1435', '1.435']],
        'klinik_yatak' => ['ad' => 'Klinik yatak', 'grup' => 'Yatak', 'yol' => 'yatak_ve_fiziki.klinik_yatak', 'baz' => 1190, 'kaliplar' => ['1190', '1.190']],
        'yogun_bakim' => ['ad' => 'Yoğun bakım yatağı', 'grup' => 'Yatak', 'yol' => 'yatak_ve_fiziki.yogun_bakim_yatak', 'baz' => 245, 'kaliplar' => ['245 yatak', '245 yoğun bakım', '245 Yoğun bakım', 'Yoğun Bakım Yatak Sayısı 245']],
        'cerrahi_yatak' => ['ad' => 'Cerrahi servis yatağı', 'grup' => 'Yatak', 'yol' => 'yatak_ve_fiziki.cerrahi_servis_yatak', 'baz' => 500, 'kaliplar' => ['500 cerrahi']],
        'dahili_yatak' => ['ad' => 'Dahili servis yatağı', 'grup' => 'Yatak', 'yol' => 'yatak_ve_fiziki.dahili_servis_yatak', 'baz' => 690, 'kaliplar' => ['690 dahili']],
        'izolasyon' => ['ad' => 'İzolasyon odası', 'grup' => 'Yatak', 'yol' => 'yatak_ve_fiziki.izolasyon_odasi', 'baz' => 53, 'kaliplar' => ['53 izolasyon', '53 adet izolasyon']],
        'poliklinik' => ['ad' => 'Poliklinik odası', 'grup' => 'Fiziki', 'yol' => 'yatak_ve_fiziki.poliklinik_oda_sayisi', 'baz' => 307, 'kaliplar' => ['307 poliklinik']],
        'ameliyathane' => ['ad' => 'Ameliyathane salonu', 'grup' => 'Fiziki', 'yol' => 'yatak_ve_fiziki.ameliyathane_salon_sayisi', 'baz' => 49, 'kaliplar' => ['49 ameliyathane']],
        'su_deposu' => ['ad' => 'Su deposu (m³)', 'grup' => 'Fiziki', 'yol' => 'yatak_ve_fiziki.su_deposu_m3', 'baz' => 5000, 'kaliplar' => ['5000 m3', '5000 m³', '5.000 m³']],
        'yangin_tupu' => ['ad' => 'Yangın tüpü', 'grup' => 'Fiziki', 'yol' => 'yatak_ve_fiziki.yangin_tupu_adet', 'baz' => 760, 'kaliplar' => ['760 adet yangın']],
        'asansor' => ['ad' => 'Asansör', 'grup' => 'Fiziki', 'yol' => 'yillik_gostergeler.asansor', 'baz' => 92, 'kaliplar' => ['92 adet asansör']],
        'jenerator' => ['ad' => 'Sabit jeneratör', 'grup' => 'Enerji ve iletişim', 'yol' => 'yillik_gostergeler.jenerator', 'baz' => 13, 'kaliplar' => ['13 adet jeneratör']],
        'telsiz' => ['ad' => 'Hastane içi telsiz', 'grup' => 'Enerji ve iletişim', 'yol' => 'yillik_gostergeler.telsiz', 'baz' => 50, 'kaliplar' => ['50 adet telsiz']],
        'personel_toplam' => ['ad' => 'Personel genel toplam', 'grup' => 'Personel', 'yol' => 'personel_ve_envanter.personel_genel_toplam', 'baz' => 7272, 'kaliplar' => ['7272', '7.272']],
        'kamu_personeli' => ['ad' => 'Kamu personeli', 'grup' => 'Personel', 'yol' => 'personel_ve_envanter.kamu_personeli_toplam', 'baz' => 4911, 'kaliplar' => ['4911', '4.911']],
        'firma_personeli' => ['ad' => 'Firma (hizmet alımı) personeli', 'grup' => 'Personel', 'yol' => 'personel_ve_envanter.iss_firma_personeli', 'baz' => 2361, 'kaliplar' => ['2361', '2.361']],
        'hekim' => ['ad' => 'Hekim toplam', 'grup' => 'Personel', 'yol' => 'personel_ve_envanter.hekim_toplam', 'baz' => 1357, 'kaliplar' => ['1357', '1.357']],
        'hekim_disi' => ['ad' => 'Hekim dışı sağlık personeli', 'grup' => 'Personel', 'yol' => 'personel_ve_envanter.hekim_disi_saglik_toplam', 'baz' => 2847, 'kaliplar' => ['2847', '2.847']],
        'ventilator' => ['ad' => 'Ventilatör', 'grup' => 'Tıbbi kaynak', 'yol' => 'personel_ve_envanter.ventilator_toplam_adet', 'baz' => 205, 'kaliplar' => ['205 adet ventilatör', '205 ventilatör']],
        'ilac_stok' => ['ad' => 'İlaç stoğu (gün)', 'grup' => 'Tıbbi kaynak', 'yol' => 'personel_ve_envanter.ilac_stok_gun', 'baz' => 130, 'kaliplar' => ['130 günlük ilaç', 'İlaç 130 günlük', '130 günlük İlaç']],
        'sarf_stok' => ['ad' => 'Tıbbi sarf stoğu (gün)', 'grup' => 'Tıbbi kaynak', 'yol' => 'personel_ve_envanter.tibbi_sarf_stok_gun', 'baz' => 93, 'kaliplar' => ['93 günlük tıbbi sarf', 'tıbbi malzeme ise 93 günlük', 'Tıbbi sarf malzeme 93 günlük']],
    ];

    public static function planYili(array $veri): string
    {
        $py = trim((string) ($veri['yillik_ayarlar']['plan_yili'] ?? '2027'));

        return $py !== '' ? $py : '2027';
    }

    /** Göstergenin veri içindeki değeri; girilmemişse şablondaki baz değer. */
    public static function deger(array $veri, string $kod): int
    {
        $g = self::GOSTERGELER[$kod];
        $v = data_get($veri, $g['yol']);

        return is_numeric($v) && (int) $v > 0 ? (int) $v : (int) $g['baz'];
    }

    /**
     * Word çıktısında uygulanacak gösterge değişiklikleri ([eski, yeni] çiftleri).
     *
     * @return list<array{0: string, 1: string}>
     */
    public static function gostergeDegisiklikleri(array $veri): array
    {
        $reps = [];
        foreach (self::GOSTERGELER as $kod => $g) {
            $yeni = self::deger($veri, $kod);
            $baz = (int) $g['baz'];
            if ($yeni === $baz) {
                continue;
            }
            $bazNoktali = number_format($baz, 0, ',', '.');
            $yeniNoktali = number_format($yeni, 0, ',', '.');
            foreach ($g['kaliplar'] as $kalip) {
                $hedef = str_contains($kalip, $bazNoktali) && $bazNoktali !== (string) $baz
                    ? str_replace($bazNoktali, $yeniNoktali, $kalip)
                    : str_replace((string) $baz, (string) $yeni, $kalip);
                $reps[] = [$kalip, $hedef];
            }
        }

        return $reps;
    }

    /**
     * Gösterge kartı satırları (şablonda kaç yerde geçtiği ve ilk örnek ile).
     *
     * @return list<array{kod: string, ad: string, grup: string, yol: string, baz: int, deger: int, degisti: bool, adet: int, ornek: string}>
     */
    public static function gostergeListesi(array $veri, string $sablonMetni = ''): array
    {
        $satirlar = [];
        foreach (self::GOSTERGELER as $kod => $g) {
            $adet = 0;
            $ornek = '';
            foreach ($g['kaliplar'] as $kalip) {
                $adet += $sablonMetni !== '' ? substr_count($sablonMetni, $kalip) : 0;
                if ($ornek === '' && $sablonMetni !== '' && ($p = mb_strpos($sablonMetni, $kalip, 0, 'UTF-8')) !== false) {
                    $bas = max(0, $p - 50);
                    $ornek = '…'.str_replace("\n", ' ', mb_substr($sablonMetni, $bas, mb_strlen($kalip, 'UTF-8') + 100, 'UTF-8')).'…';
                }
            }
            $deger = self::deger($veri, $kod);
            $satirlar[] = [
                'kod' => $kod,
                'ad' => $g['ad'],
                'grup' => $g['grup'],
                'yol' => $g['yol'],
                'baz' => (int) $g['baz'],
                'deger' => $deger,
                'degisti' => $deger !== (int) $g['baz'],
                'adet' => $adet,
                'ornek' => $ornek,
            ];
        }

        return $satirlar;
    }

    /**
     * Şablonda geçen yıla ait istatistik cümleleri içeren paragraflar (plan yılından önceki iki yıl).
     *
     * @return list<array{metin: string, yil: string}>
     */
    public static function istatistikParagraflari(string $sablonMetni, string $planYili): array
    {
        $py = (int) $planYili;
        $yillar = [(string) ($py - 1), (string) ($py - 2)];
        $sonuc = [];
        $gorulen = [];
        foreach (explode("\n", $sablonMetni) as $satir) {
            $satir = trim($satir);
            if (mb_strlen($satir, 'UTF-8') < 60 || isset($gorulen[$satir])) {
                continue;
            }
            foreach ($yillar as $y) {
                if (preg_match('/\b'.$y.'\s+(yıl|Yıl|YIL)/u', $satir) || preg_match('/\b'.$y.'\s+(verileri|verisi)/u', $satir)
                    || preg_match('/(Ocak|Şubat|Mart|Nisan|Mayıs|Haziran|Temmuz|Ağustos|Eylül|Ekim|Kasım|Aralık|ilk \d+ ay)\w*\s+'.$y.'\b/u', $satir)) {
                    $sonuc[] = ['metin' => $satir, 'yil' => $y];
                    $gorulen[$satir] = true;

                    break;
                }
            }
        }

        return $sonuc;
    }

    /** Sihirbaz kayıtları (plan yılına göre). @return array<string, array<string, string>> */
    public static function durum(array $veri): array
    {
        $kayit = (array) ($veri['yeni_yil_sihirbazi'][self::planYili($veri)] ?? []);
        $sonuc = [];
        foreach (self::ADIMLAR as $kod => $adim) {
            $k = (array) ($kayit[$kod] ?? []);
            $sonuc[$kod] = [
                'durum' => (string) ($k['durum'] ?? ''),
                'tarih' => (string) ($k['tarih'] ?? ''),
                'isleyen' => (string) ($k['isleyen'] ?? ''),
                'not' => (string) ($k['not'] ?? ''),
            ];
        }

        return $sonuc;
    }

    /** İşaretlenmemiş adımların adları. @return list<string> */
    public static function eksikAdimlar(array $veri): array
    {
        $eksik = [];
        foreach (self::durum($veri) as $kod => $d) {
            if ($d['durum'] === '') {
                $eksik[] = self::ADIMLAR[$kod]['ad'];
            }
        }

        return $eksik;
    }

    /**
     * Adımı "güncellendi" ya da "değişmedi" olarak işaretler; "güncellendi" Tablo 2'ye (Değişiklik ve
     * Güncelleme Kayıt Çizelgesi, Yönetmelik Md. 15) bir kez satır ekler. Boş durum işareti kaldırır.
     */
    public static function adimIsaretle(array $veri, string $adim, string $durum, string $isleyen, string $not = ''): array
    {
        if (! isset(self::ADIMLAR[$adim]) || ! in_array($durum, ['', 'guncellendi', 'degismedi'], true)) {
            return $veri;
        }
        $py = self::planYili($veri);
        $tarih = now()->timezone('Europe/Istanbul')->format('d.m.Y');

        if ($durum === '') {
            unset($veri['yeni_yil_sihirbazi'][$py][$adim]);

            return $veri;
        }

        $veri['yeni_yil_sihirbazi'][$py][$adim] = [
            'durum' => $durum,
            'tarih' => $tarih,
            'isleyen' => $isleyen,
            'not' => trim($not),
        ];

        if ($durum === 'guncellendi') {
            $konu = "HAP {$py} yıllık güncelleme: ".self::ADIMLAR[$adim]['ad'].(trim($not) !== '' ? ' — '.trim($not) : '');
            $liste = is_array($veri['degisiklik_kayitlari'] ?? null) ? $veri['degisiklik_kayitlari'] : [];
            $onek = "HAP {$py} yıllık güncelleme: ".self::ADIMLAR[$adim]['ad'];
            $var = false;
            foreach ($liste as $i => $satir) {
                if (str_starts_with((string) ($satir['konu'] ?? ''), $onek)) {
                    $liste[$i]['konu'] = $konu;
                    $liste[$i]['tarih'] = $tarih;
                    $liste[$i]['isleyen'] = $isleyen;
                    $var = true;
                }
            }
            if (! $var) {
                $liste[] = ['no' => count($liste) + 1, 'konu' => $konu, 'tarih' => $tarih, 'isleyen' => $isleyen];
            }
            $veri['degisiklik_kayitlari'] = $liste;
        }

        return $veri;
    }

    /**
     * Önizleme: Word üretilince uygulanacak bul-değiştir listesi ve şablonda kaç yerde geçtiği.
     * Kaynak: master veri + göstergeler + metin değişiklikleri + yazım düzeltme paketi.
     *
     * @return list<array{eski: string, yeni: string, adet: int, tur: string}>
     */
    public static function onizleme(array $veri, string $sablonMetni): array
    {
        $yazim = HapYonetimServisi::YAZIM_DUZELTMELERI;
        $satirlar = [];
        $gorulen = [];
        foreach (HapYonetimServisi::degistirmeListesiOku($veri) as [$eski, $yeni]) {
            $anahtar = $eski."\0".$yeni;
            if ($eski === '' || $eski === $yeni || isset($gorulen[$anahtar])) {
                continue;
            }
            $gorulen[$anahtar] = true;
            $adet = substr_count($sablonMetni, $eski);
            if ($adet === 0) {
                continue;
            }
            $satirlar[] = [
                'eski' => $eski,
                'yeni' => $yeni,
                'adet' => $adet,
                'tur' => isset($yazim[$eski]) && $yazim[$eski] === $yeni ? 'Yazım düzeltmesi' : 'Yıllık güncelleme',
            ];
        }
        usort($satirlar, fn (array $a, array $b) => [$a['tur'] === 'Yazım düzeltmesi', $a['eski']] <=> [$b['tur'] === 'Yazım düzeltmesi', $b['eski']]);

        return $satirlar;
    }

    /**
     * İstatistik paragrafı için yeni yıl metnini Word metin değişikliği olarak kaydeder (aynı eski metin varsa günceller;
     * yeni metin boşsa kaydı siler).
     *
     * @return array{durum: string, adet: int}
     */
    public static function istatistikKaydet(string $eski, string $yeni, string $isleyen, string $sablonMetni): array
    {
        $eski = trim($eski);
        $yeni = trim($yeni);
        $takip = HapWordTabloServisi::takipOku();
        $liste = $takip['metin_degisiklikleri'];
        foreach ($liste as $i => $md) {
            if ((string) ($md['eski'] ?? '') === $eski) {
                if ($yeni === '' || $yeni === $eski) {
                    unset($liste[$i]);
                    $takip['metin_degisiklikleri'] = array_values($liste);
                    HapWordTabloServisi::takipKaydet($takip);

                    return ['durum' => 'silindi', 'adet' => 0];
                }
                $liste[$i]['yeni'] = $yeni;
                $liste[$i]['aktif'] = true;
                $liste[$i]['tarih'] = now()->timezone('Europe/Istanbul')->format('d.m.Y');
                $liste[$i]['isleyen'] = $isleyen;
                $takip['metin_degisiklikleri'] = $liste;
                HapWordTabloServisi::takipKaydet($takip);

                return ['durum' => 'guncellendi', 'adet' => (int) ($liste[$i]['adet'] ?? 1)];
            }
        }
        if ($eski === '' || $yeni === '' || $yeni === $eski) {
            return ['durum' => 'yok', 'adet' => 0];
        }
        $adet = substr_count($sablonMetni, $eski);
        if ($adet === 0) {
            return ['durum' => 'bulunamadi', 'adet' => 0];
        }
        $liste[] = [
            'eski' => $eski,
            'yeni' => $yeni,
            'adet' => $adet,
            'aktif' => true,
            'tarih' => now()->timezone('Europe/Istanbul')->format('d.m.Y'),
            'isleyen' => $isleyen,
            'kaynak' => 'Yeni Yıl Sihirbazı',
        ];
        $takip['metin_degisiklikleri'] = $liste;
        HapWordTabloServisi::takipKaydet($takip);

        return ['durum' => 'eklendi', 'adet' => $adet];
    }

    /** Kayıtlı istatistik metinleri: eski => yeni. @return array<string, string> */
    public static function istatistikMetinleri(): array
    {
        $sonuc = [];
        foreach (HapWordTabloServisi::takipOku()['metin_degisiklikleri'] as $md) {
            $sonuc[(string) ($md['eski'] ?? '')] = (string) ($md['yeni'] ?? '');
        }

        return $sonuc;
    }
}
