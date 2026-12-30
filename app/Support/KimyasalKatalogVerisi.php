<?php

namespace App\Support;

use App\Models\KimyasalUrun;
use Illuminate\Support\Collection;

/**
 * Endüstriyel Kimyasal Kataloğu, CLP/KKDİK H-İfadesi Sözlüğü, 35+ Alanlı Detay
 * Okuyucu/Yazıcı ve Çapraz Depolama Uyumsuzluk Motoru.
 *
 * Tüm ek alanlar (EC No, UN No, Formül, GBF sürümü, H/P ifadeleri, KKD, ilk yardım,
 * birlikte depolanmamalı, yangın/patlama LEL-UEL-NFPA vb.) mevcut `kimyasal_urunler.ozet`
 * JSON sütununda saklanır — canlı veritabanında ek migration gerektirmez ve
 * `KimyasalOzetleri` ile %100 uyumludur.
 */
class KimyasalKatalogVerisi
{
    public const FIZIKSEL_HALLER = [
        '' => '-',
        'kati' => 'Katı',
        'sivi' => 'Sıvı',
        'gaz' => 'Gaz',
        'aerosol' => 'Aerosol',
        'toz' => 'Toz',
        'macun' => 'Macun/Jel',
    ];

    public const BIRIMLER = [
        '' => '-',
        'kg' => 'kg',
        'ton' => 'ton',
        'L' => 'L',
        'm3' => 'm³',
        'adet' => 'adet',
    ];

    public const SINYAL_KELIMELERI = [
        '' => '-',
        'Tehlike' => 'Tehlike',
        'Dikkat' => 'Dikkat',
    ];

    public const GHS_PIKTOGRAMLARI = [
        'ghs01' => ['kod' => 'GHS01', 'ad' => 'Patlayıcı'],
        'ghs02' => ['kod' => 'GHS02', 'ad' => 'Alevlenir'],
        'ghs03' => ['kod' => 'GHS03', 'ad' => 'Oksitleyici'],
        'ghs04' => ['kod' => 'GHS04', 'ad' => 'Basınçlı gaz'],
        'ghs05' => ['kod' => 'GHS05', 'ad' => 'Aşındırıcı'],
        'ghs06' => ['kod' => 'GHS06', 'ad' => 'Akut toksik'],
        'ghs07' => ['kod' => 'GHS07', 'ad' => 'Zararlı / tahriş edici'],
        'ghs08' => ['kod' => 'GHS08', 'ad' => 'Sağlığa ciddi zarar'],
        'ghs09' => ['kod' => 'GHS09', 'ad' => 'Çevreye zararlı'],
    ];

    /**
     * Dışa aktarım (İndir) 5 grup / 35 sütun tanımları.
     *
     * @return array<string, array<string, string>>
     */
    public static function ciktiSutunGruplari(): array
    {
        return [
            'Temel' => [
                'urun_adi' => 'Madde adı',
                'cas_no' => 'CAS No',
                'tedarikci' => 'Üretici / tedarikçi',
                'ec_no' => 'EC No',
                'sds_tarihi' => 'GBF tarihi',
                'gbf_surumu' => 'GBF sürümü',
                'kdu_ad_soyad' => 'KDU Ad Soyad (KKDİK m.27)',
                'kdu_sertifika_no' => 'KDU Sertifika No',
                'fiziksel_hal' => 'Fiziksel hâl',
                'formul' => 'Formül',
                'un_no' => 'UN No',
            ],
            'Kullanım ve depolama' => [
                'miktar_sayi' => 'Miktar',
                'birim' => 'Birim',
                'kullanim_alani' => 'Kullanım amacı / süreci',
                'depolama_yeri' => 'Depolama yeri',
                'depolama' => 'Depolama koşulu',
                'uyumsuz' => 'Birlikte depolanmamalı',
            ],
            'Zararlılık' => [
                'sinyal_kelime' => 'Sinyal kelimesi',
                'ghs' => 'Piktogramlar (GHS)',
                'h_ifadeleri' => 'H ifadeleri',
                'p_ifadeleri' => 'P ifadeleri',
                'zararlilik_sinifi' => 'Zararlılık sınıfı',
                'uyarilar' => 'Uyarılar (otomatik)',
            ],
            'Korunma' => [
                'maruziyet' => 'Maruziyet sınır değeri',
                'kkd' => 'Gerekli KKD',
                'ilk_yardim' => 'İlk yardım notu',
                'dokulme' => 'Döküntü / sızıntı müdahalesi',
                'kanserojenlik' => 'Kanserojenlik',
                'sorumlu' => 'Sorumlu',
                'sds_durumu' => 'GBF PDF Dosyası',
                'veri_kaynagi' => 'Veri kaynağı',
            ],
            'Yangın ve patlama' => [
                'parlama_noktasi' => 'Parlama noktası',
                'lel' => 'LEL (%)',
                'uel' => 'UEL (%)',
                'otoyanma' => 'Otoyanma sıcaklığı',
                'buhar_yogunlugu' => 'Buhar yoğunluğu',
                'nfpa' => 'NFPA',
                'yangin' => 'Yangın söndürme',
            ],
        ];
    }

    /** @return array<int, string> */
    public static function varsayilanCiktiSutunlari(): array
    {
        return [
            'urun_adi', 'cas_no', 'fiziksel_hal', 'miktar_sayi', 'birim',
            'depolama_yeri', 'sinyal_kelime', 'ghs', 'h_ifadeleri', 'kkd',
            'uyumsuz', 'sds_tarihi', 'sds_durumu', 'uyarilar',
        ];
    }

    /** CLP / KKDİK Türkçe H-ifadeleri sözlüğü. */
    public static function hSozlugu(): array
    {
        return [
            'H200' => 'Kararsız patlayıcı.',
            'H201' => 'Patlayıcı; kütle patlama tehlikesi.',
            'H220' => 'Çok kolay alevlenir gaz.',
            'H221' => 'Alevlenir gaz.',
            'H222' => 'Çok kolay alevlenir aerosol.',
            'H223' => 'Alevlenir aerosol.',
            'H224' => 'Çok kolay alevlenir sıvı ve buhar.',
            'H225' => 'Kolay alevlenir sıvı ve buhar.',
            'H226' => 'Alevlenir sıvı ve buhar.',
            'H228' => 'Alevlenir katı.',
            'H229' => 'Basınçlı kap: Isıtılırsa patlayabilir.',
            'H270' => 'Yangına yol açabilir veya yangını şiddetlendirebilir; oksitleyici.',
            'H271' => 'Yangına veya patlamaya yol açabilir; güçlü oksitleyici.',
            'H272' => 'Yangını şiddetlendirebilir; oksitleyici.',
            'H280' => 'Basınçlı gaz içerir; ısıtıldığında patlayabilir.',
            'H281' => 'Soğutulmuş gaz içerir; kriyojenik yanıklara veya yaralanmalara yol açabilir.',
            'H290' => 'Metalleri aşındırabilir.',
            'H300' => 'Yutulması hâlinde öldürücüdür.',
            'H301' => 'Yutulması hâlinde toksiktir.',
            'H302' => 'Yutulması hâlinde zararlıdır.',
            'H304' => 'Solunum yoluna nüfuzu ve yutulması hâlinde öldürücüdür.',
            'H310' => 'Cilt ile teması hâlinde öldürücüdür.',
            'H311' => 'Cilt ile teması hâlinde toksiktir.',
            'H312' => 'Cilt ile teması hâlinde zararlıdır.',
            'H314' => 'Ciddi cilt yanıklarına ve göz hasarına yol açar.',
            'H315' => 'Cilt tahrişine yol açar.',
            'H317' => 'Alerjik cilt reaksiyonlarına yol açabilir.',
            'H318' => 'Ciddi göz hasarına yol açar.',
            'H319' => 'Ciddi göz tahrişine yol açar.',
            'H330' => 'Solunması hâlinde öldürücüdür.',
            'H331' => 'Solunması hâlinde toksiktir.',
            'H332' => 'Solunması hâlinde zararlıdır.',
            'H334' => 'Solunması hâlinde nefes alma zorlukları, astım veya alerji belirtilerine yol açabilir.',
            'H335' => 'Solunum yolu tahrişine yol açabilir.',
            'H336' => 'Rehavete veya baş dönmesine yol açabilir.',
            'H340' => 'Genetik hasara yol açabilir (Mutajen).',
            'H341' => 'Genetik hasara yol açma şüphesi var.',
            'H350' => 'Kansere yol açabilir (Kanserojen).',
            'H351' => 'Kansere yol açma şüphesi var.',
            'H360' => 'Doğmamış çocukta hasara yol açabilir veya üremeye zarar verebilir.',
            'H361' => 'Doğmamış çocukta hasara yol açma veya üremeye zarar verme şüphesi var.',
            'H370' => 'Organlarda hasara yol açar.',
            'H371' => 'Organlarda hasara yol açabilir.',
            'H372' => 'Uzun süreli veya tekrarlı maruz kalma sonucu organlarda hasara yol açar.',
            'H373' => 'Uzun süreli veya tekrarlı maruz kalma sonucu organlarda hasara yol açabilir.',
            'H400' => 'Sucul ortamda çok toksiktir.',
            'H410' => 'Sucul ortamda uzun süre kalıcı, çok toksik etki.',
            'H411' => 'Sucul ortamda uzun süre kalıcı, toksik etki.',
            'H412' => 'Sucul ortamda uzun süre kalıcı, zararlı etki.',
            'H413' => 'Sucul ortamda uzun süre kalıcı, zararlı etki yapabilir.',
            'EUH031' => 'Asitlerle temasında toksik gaz çıkarır.',
            'EUH066' => 'Tekrarlı maruziyette ciltte kuruluğa ve çatlaklara neden olabilir.',
        ];
    }

    /**
     * "H225, H319, H336" dizesini çözümlenmiş H kodu + Türkçe açıklaması dizisine çevirir.
     *
     * @return array<int, array{kod: string, aciklama: string}>
     */
    public static function hKodlariniCoz(?string $metin): array
    {
        if (blank($metin)) {
            return [];
        }

        preg_match_all('/(?:EU)?H\d{3}[a-zA-Z]*/i', (string) $metin, $eslesmeler);
        $sozluk = static::hSozlugu();
        $sonuc = [];
        $gorulen = [];

        foreach ($eslesmeler[0] ?? [] as $ham) {
            $kod = strtoupper($ham);
            if (isset($gorulen[$kod])) {
                continue;
            }
            $gorulen[$kod] = true;
            $ana = preg_replace('/[a-zA-Z]+$/', '', $kod) ?: $kod;
            $sonuc[] = [
                'kod' => $kod,
                'aciklama' => $sozluk[$kod] ?? ($sozluk[$ana] ?? 'KKDİK / CLP zararlılık ifadesi'),
            ];
        }

        return $sonuc;
    }

    /**
     * Bir `KimyasalUrun` kaydındaki tüm 35+ teknik alanı okur (standart kolon + `ozet` JSON).
     *
     * @return array<string, mixed>
     */
    public static function detayOku(KimyasalUrun $u): array
    {
        $o = is_array($u->ozet) ? $u->ozet : [];
        $ilkYardimMetin = '';
        if (is_array($o['ilk_yardim'] ?? null)) {
            $parcalar = [];
            foreach (['soluma' => 'Solunum', 'cilt' => 'Deri', 'goz' => 'Göz', 'yutma' => 'Yutma'] as $k => $etiket) {
                if (filled($o['ilk_yardim'][$k] ?? null)) {
                    $parcalar[] = "{$etiket}: {$o['ilk_yardim'][$k]}";
                }
            }
            $ilkYardimMetin = implode("\n", $parcalar);
        } elseif (is_string($o['ilk_yardim'] ?? null)) {
            $ilkYardimMetin = $o['ilk_yardim'];
        }

        $kkdMetin = is_array($o['kkd'] ?? null)
            ? implode(', ', array_filter($o['kkd']))
            : (string) ($o['kkd'] ?? '');

        $hMetin = (string) ($o['h_ifadeleri'] ?? '');
        if ($hMetin === '' && is_array($o['tehlikeler'] ?? null)) {
            $hMetin = implode(', ', array_filter($o['tehlikeler']));
        }

        $pMetin = (string) ($o['p_ifadeleri'] ?? '');
        if ($pMetin === '' && is_array($o['onlemler'] ?? null)) {
            $pMetin = implode(', ', array_filter($o['onlemler']));
        }

        // Miktar + Birim ayrıştır ("200 L" → miktar_sayi: "200", birim: "L")
        $miktarSayi = (string) ($o['miktar_sayi'] ?? '');
        $birim = (string) ($o['birim'] ?? '');
        if ($miktarSayi === '' && filled($u->miktar)) {
            if (preg_match('/^([\d.,]+)\s*(kg|ton|l|lt|m3|m³|adet)?/iu', trim((string) $u->miktar), $m)) {
                $miktarSayi = $m[1];
                $b = mb_strtolower($m[2] ?? '', 'UTF-8');
                $birim = match ($b) {
                    'l', 'lt' => 'L',
                    'm3', 'm³' => 'm3',
                    'kg', 'ton', 'adet' => $b,
                    default => '',
                };
            } else {
                $miktarSayi = (string) $u->miktar;
            }
        }

        return [
            'ec_no' => (string) ($o['ec_no'] ?? ''),
            'gbf_surumu' => (string) ($o['gbf_surumu'] ?? ''),
            'kdu_ad_soyad' => (string) ($o['kdu_ad_soyad'] ?? ''),
            'kdu_sertifika_no' => (string) ($o['kdu_sertifika_no'] ?? ''),
            'kdu_gecerlilik' => (string) ($o['kdu_gecerlilik'] ?? ''),
            'turkce_gbf_uygun' => (bool) ($o['turkce_gbf_uygun'] ?? false),
            'formul' => (string) ($o['formul'] ?? ''),
            'un_no' => (string) ($o['un_no'] ?? ''),
            'miktar_sayi' => $miktarSayi,
            'birim' => $birim,
            'depolama_yeri' => (string) ($o['depolama_yeri'] ?? ''),
            'lgk_sinifi' => (string) ($o['lgk_sinifi'] ?? ''),
            'uyumsuz' => (string) ($o['uyumsuz'] ?? ''),
            'sinyal_kelime' => (string) ($o['sinyal_kelime'] ?? ''),
            'h_ifadeleri' => $hMetin,
            'p_ifadeleri' => $pMetin,
            'zararlilik_sinifi' => (string) ($o['zararlilik_sinifi'] ?? ''),
            'maruziyet' => (string) ($o['maruziyet'] ?? ''),
            'kkd' => $kkdMetin,
            'ilk_yardim' => $ilkYardimMetin,
            'dokulme' => (string) ($o['dokulme'] ?? ''),
            'kanserojenlik' => (string) ($o['kanserojenlik'] ?? ''),
            'sorumlu' => (string) ($o['sorumlu'] ?? ''),
            'veri_kaynagi' => (string) ($o['veri_kaynagi'] ?? ''),
            'kaynak_notu' => (string) ($o['kaynak_notu'] ?? ''),
            'parlama_noktasi' => (string) ($o['parlama_noktasi'] ?? ''),
            'lel' => (string) ($o['lel'] ?? ''),
            'uel' => (string) ($o['uel'] ?? ''),
            'otoyanma' => (string) ($o['otoyanma'] ?? ''),
            'buhar_yogunlugu' => (string) ($o['buhar_yogunlugu'] ?? ''),
            'nfpa' => (string) ($o['nfpa'] ?? ''),
            'yangin' => (string) ($o['yangin'] ?? ''),
        ];
    }

    /**
     * Ek teknik alanları mevcut `ozet` JSON'ıyla kayıpsız birleştirir.
     *
     * @param  array<string, mixed>  $mevcutOzet
     * @param  array<string, mixed>  $yeni
     * @return array<string, mixed>
     */
    public static function ozetBirlestir(array $mevcutOzet, array $yeni): array
    {
        $temiz = $mevcutOzet;
        foreach ($yeni as $k => $v) {
            if (is_string($v)) {
                $temiz[$k] = trim($v);
            } else {
                $temiz[$k] = $v;
            }
        }

        return $temiz;
    }

    /**
     * Satır bazlı otomatik İSG uyarıları hesaplar.
     *
     * @return array<int, array{metin: string, renk: 'danger'|'warning'|'info'}>
     */
    public static function uyarilar(KimyasalUrun $u, ?array $detay = null): array
    {
        $d = $detay ?? static::detayOku($u);
        $uyarilar = [];
        $ghs = $u->ghsKodlari();
        $h = strtoupper((string) ($d['h_ifadeleri'] ?? ''));

        if (preg_match('/H3(40|50|60)/', $h) || str_contains(mb_strtolower((string) ($d['kanserojenlik'] ?? ''), 'UTF-8'), 'grup 1')) {
            $uyarilar[] = ['metin' => 'CMR / Kanserojen', 'renk' => 'danger'];
        }
        if (in_array('ghs06', $ghs, true) || preg_match('/H3(00|10|30)/', $h)) {
            $uyarilar[] = ['metin' => 'Akut Toksik', 'renk' => 'danger'];
        }
        if (in_array('ghs01', $ghs, true) || in_array('ghs02', $ghs, true)) {
            $uyarilar[] = ['metin' => 'PKD / ATEX Kontrol', 'renk' => 'warning'];
        }
        if (! $u->sdsVarMi()) {
            $uyarilar[] = ['metin' => 'GBF PDF eksik', 'renk' => 'warning'];
        }
        if (! $u->sds_tarihi) {
            $uyarilar[] = ['metin' => 'GBF tarihi yok', 'renk' => 'info'];
        }
        if ($u->gozdenGecirmeDurumu() === 'gecikmis') {
            $uyarilar[] = ['metin' => 'Gözden geçirme gecikmiş', 'renk' => 'danger'];
        }

        return $uyarilar;
    }

    /**
     * Firmanın tüm kimyasalları arasında çapraz depolama uyumsuzluklarını otomatik tarar!
     * (İSG Studio'da bulunmayan MEHSE güvenlik motoru.)
     *
     * @param  Collection<int, KimyasalUrun>  $urunler
     * @return array<int, array{baslik: string, aciklama: string, maddeler: array<int, string>, seviye: 'danger'|'warning'}>
     */
    public static function depolamaUyumsuzluklari(Collection $urunler): array
    {
        if ($urunler->count() < 2) {
            return [];
        }

        $asitler = [];
        $bazlar = [];
        $hipokloritler = [];
        $oksitleyiciler = [];
        $alevlenirler = [];
        $siyanurSulfur = [];
        $patlayicilar = [];
        $oksijenTupleri = [];
        $yaniciGazlar = [];

        foreach ($urunler as $u) {
            $d = static::detayOku($u);
            $metin = mb_strtolower($u->urun_adi.' '.$u->cas_no.' '.$d['uyumsuz'].' '.$d['zararlilik_sinifi'], 'UTF-8');
            $ghs = $u->ghsKodlari();

            if (preg_match('/asit|tuz ruhu|kezzap|zaç|7647-01-0|7664-93-9|7697-37-2|7664-38-2/u', $metin)) {
                $asitler[] = $u->urun_adi;
            }
            if (preg_match('/hidroksit|kostik|amonyak|kireç|1310-73-2|1310-58-3|1336-21-6/u', $metin)) {
                $bazlar[] = $u->urun_adi;
            }
            if (preg_match('/hipoklorit|çamaşır suyu|camasir suyu|7681-52-9|7778-54-3/u', $metin)) {
                $hipokloritler[] = $u->urun_adi;
            }
            if (in_array('ghs03', $ghs, true) || str_contains($metin, 'oksitleyici') || str_contains($metin, 'peroksit')) {
                $oksitleyiciler[] = $u->urun_adi;
            }
            if (in_array('ghs02', $ghs, true)) {
                $alevlenirler[] = $u->urun_adi;
            }
            if (preg_match('/siyanür|siyanur|sülfür|sulfur|143-33-9|151-50-8|7783-06-4/u', $metin)) {
                $siyanurSulfur[] = $u->urun_adi;
            }
            if (in_array('ghs01', $ghs, true) || str_contains($metin, 'patlayıcı')) {
                $patlayicilar[] = $u->urun_adi;
            }
            if (in_array('ghs04', $ghs, true) && preg_match('/oksijen|7782-44-7/u', $metin)) {
                $oksijenTupleri[] = $u->urun_adi;
            }
            if (in_array('ghs04', $ghs, true) && in_array('ghs02', $ghs, true)) {
                $yaniciGazlar[] = $u->urun_adi;
            }
        }

        $cakismalar = [];

        if ($asitler && $hipokloritler) {
            $cakismalar[] = [
                'baslik' => 'KRİTİK UYUMSUZLUK: Asit + Hipoklorit (Çamaşır Suyu) → Zehirli Klor Gazı!',
                'aciklama' => 'Asitler ile sodyum/kalsiyum hipoklorit temas ettiğinde ölümcül klor (Cl₂) gazı açığa çıkar. Kesinlikle ayrı bölmelerde ve ayrı taşma havuzlarında depolanmalıdır.',
                'maddeler' => array_values(array_unique(array_merge($asitler, $hipokloritler))),
                'seviye' => 'danger',
            ];
        }

        if ($asitler && $siyanurSulfur) {
            $cakismalar[] = [
                'baslik' => 'ÖLÜMCÜL GAZ RİSKİ: Asit + Siyanür / Sülfür → HCN / H₂S Gazı!',
                'aciklama' => 'Asitler siyanür veya sülfür tuzlarıyla temas ettiğinde saniyeler içinde ölümcül hidrojen siyanür (HCN) veya hidrojen sülfür (H₂S) gazı çıkarır. Çift kilitli ayrı depolar zorunludur.',
                'maddeler' => array_values(array_unique(array_merge($asitler, $siyanurSulfur))),
                'seviye' => 'danger',
            ];
        }

        if ($patlayicilar && ($alevlenirler || $oksitleyiciler)) {
            $cakismalar[] = [
                'baslik' => 'PATLAMA RİSKİ: Patlayıcı (GHS01) + Alevlenir / Oksitleyici',
                'aciklama' => 'Patlayıcı maddeler diğer tüm yanıcı, oksitleyici ve ısı kaynaklarından bağımsız patlayıcı deposunda izole edilmelidir.',
                'maddeler' => array_values(array_unique(array_merge($patlayicilar, $alevlenirler, $oksitleyiciler))),
                'seviye' => 'danger',
            ];
        }

        if ($oksijenTupleri && $yaniciGazlar) {
            $cakismalar[] = [
                'baslik' => 'TÜP DEPOLAMA AYRIMI: Oksijen Tüpü + Yanıcı Gaz Tüpü (≥6 m Ayrım)',
                'aciklama' => 'Basınçlı oksijen tüpleri ile asetilen/LPG/hidrojen gibi yanıcı gaz tüpleri arasında en az 6 metre mesafe veya en az 1,5 m yüksekliğinde yangına dayanıklı bölme duvarı bulunmalıdır.',
                'maddeler' => array_values(array_unique(array_merge($oksijenTupleri, $yaniciGazlar))),
                'seviye' => 'danger',
            ];
        }

        if ($oksitleyiciler && $alevlenirler) {
            $cakismalar[] = [
                'baslik' => 'YANGIN / PATLAMA RİSKİ: Oksitleyici (GHS03) + Alevlenir (GHS02)',
                'aciklama' => 'Oksitleyici maddeler (oksijen, nitrik asit, hidrojen peroksit) alevlenir sıvı/gazlarla aynı dolapta veya yakın mesafede tutulursa kendiliğinden tutuşma ve patlama riski doğurur.',
                'maddeler' => array_values(array_unique(array_merge($oksitleyiciler, $alevlenirler))),
                'seviye' => 'danger',
            ];
        }

        if ($asitler && $bazlar) {
            $cakismalar[] = [
                'baslik' => 'DEPOLAMA AYRIMI GEREKLİ: Kuvvetli Asit + Kuvvetli Baz',
                'aciklama' => 'Asitler ve bazlar temas hâlinde şiddetli ekzotermik tepkime ve sıçrama oluşturur; ayrı raflarda ve bağımsız %110 kapasiteli sızdırmazlık/taşma havuzlarında saklanmalı, yakınında acil göz duşu bulunmalıdır.',
                'maddeler' => array_values(array_unique(array_merge($asitler, $bazlar))),
                'seviye' => 'warning',
            ];
        }

        // Aynı depo / dolap adını paylaşan uyumsuz maddeleri önceliklendirerek not düş
        $depoHarita = [];
        foreach ($urunler as $u) {
            $depo = trim((string) ($u->depolama ?? ''));
            if ($depo !== '') {
                $depoHarita[$u->urun_adi] = mb_strtolower($depo, 'UTF-8');
            }
        }
        foreach ($cakismalar as &$c) {
            $depolar = collect($c['maddeler'] ?? [])->map(fn ($ad) => $depoHarita[$ad] ?? null)->filter()->countBy();
            $ayniDepo = $depolar->filter(fn ($adet) => $adet >= 2)->keys()->all();
            if ($ayniDepo !== []) {
                $c['ayni_depo'] = true;
                $c['baslik'] = '[AYNI DEPO] '.$c['baslik'];
            }
        }
        unset($c);

        return $cakismalar;
    }

    /**
     * KKDİK Yönetmeliği Ek-2 uyarınca 16 bölümlük GBF tamlık ve KDU (Kimyasal Değerlendirme Uzmanı) doğrulaması.
     *
     * @return array{mevcut_bolum: int, toplam_bolum: int, eksik_bolumler: array<int, int>, kdu_var_mi: bool, tam_mi: bool}
     */
    public static function kkdikEk2Kontrol(?string $gbfMetin): array
    {
        $metin = mb_strtolower((string) $gbfMetin, 'UTF-8');
        $eksik = [];
        for ($i = 1; $i <= 16; $i++) {
            $bulundu = preg_match('/(?:bölüm|bolum|section|kısım|kisim)\s*'.$i.'\b/u', $metin) === 1
                || preg_match('/(^|\n)\s*'.$i.'\.\s+[a-zçğıöşü]/u', $metin) === 1;
            if (! $bulundu) {
                $eksik[] = $i;
            }
        }
        $kdu = preg_match('/kdu|kimyasal değerlendirme uzmanı|gbf sertifika|sertifika no/u', $metin) === 1;

        return [
            'mevcut_bolum' => 16 - count($eksik),
            'toplam_bolum' => 16,
            'eksik_bolumler' => $eksik,
            'kdu_var_mi' => $kdu,
            'tam_mi' => $eksik === [] && $kdu,
        ];
    }

    /**
     * Firmanın aktif kimyasalları için N×N Depolama Uyumluluk Matrisi üretir.
     * Her hücre: 'kendi' | 'uyumlu' | 'ayri' | 'yasak'
     *
     * @param  Collection<int, KimyasalUrun>  $urunler
     * @return array{maddeler: array<int, array{ad: string, depo: string, sinif: string}>, hucreler: array<int, array<int, string>>}
     */
    public static function depolamaMatrisi(Collection $urunler): array
    {
        $liste = $urunler->values();
        $sinifla = function (KimyasalUrun $u): string {
            $d = static::detayOku($u);
            $metin = mb_strtolower($u->urun_adi.' '.$u->cas_no.' '.$d['zararlilik_sinifi'], 'UTF-8');
            $ghs = $u->ghsKodlari();

            return match (true) {
                in_array('ghs01', $ghs, true) => 'patlayici',
                preg_match('/siyanür|siyanur|sülfür|sulfur|143-33-9|7783-06-4/u', $metin) === 1 => 'siyanur',
                preg_match('/hipoklorit|çamaşır suyu|7681-52-9|7778-54-3/u', $metin) === 1 => 'hipoklorit',
                in_array('ghs03', $ghs, true) || str_contains($metin, 'oksitleyici') => 'oksitleyici',
                in_array('ghs02', $ghs, true) => 'alevlenir',
                preg_match('/asit|7647-01-0|7664-93-9|7697-37-2|7664-38-2/u', $metin) === 1 => 'asit',
                preg_match('/hidroksit|kostik|amonyak|1310-73-2|1310-58-3/u', $metin) === 1 => 'baz',
                in_array('ghs06', $ghs, true) => 'toksik',
                default => 'genel',
            };
        };

        $yasakCiftler = [
            ['asit', 'hipoklorit'],
            ['asit', 'siyanur'],
            ['oksitleyici', 'alevlenir'],
            ['patlayici', 'alevlenir'],
            ['patlayici', 'oksitleyici'],
            ['patlayici', 'asit'],
            ['patlayici', 'baz'],
        ];
        $ayriCiftler = [
            ['asit', 'baz'],
            ['oksitleyici', 'asit'],
            ['alevlenir', 'toksik'],
            ['hipoklorit', 'alevlenir'],
        ];

        $ciftVar = static function (string $a, string $b, array $liste): bool {
            foreach ($liste as [$x, $y]) {
                if (($a === $x && $b === $y) || ($a === $y && $b === $x)) {
                    return true;
                }
            }

            return false;
        };

        $maddeler = [];
        $siniflar = [];
        foreach ($liste as $u) {
            $d = static::detayOku($u);
            $s = $sinifla($u);
            $siniflar[] = $s;
            $maddeler[] = [
                'ad' => (string) $u->urun_adi,
                'depo' => (string) ($d['depolama_yeri'] ?: 'Belirtilmedi'),
                'sinif' => $s,
            ];
        }

        $hucreler = [];
        $n = count($siniflar);
        for ($i = 0; $i < $n; $i++) {
            for ($j = 0; $j < $n; $j++) {
                if ($i === $j) {
                    $hucreler[$i][$j] = 'kendi';
                } elseif ($ciftVar($siniflar[$i], $siniflar[$j], $yasakCiftler)) {
                    $hucreler[$i][$j] = 'yasak';
                } elseif ($ciftVar($siniflar[$i], $siniflar[$j], $ayriCiftler)) {
                    $hucreler[$i][$j] = 'ayri';
                } else {
                    $hucreler[$i][$j] = 'uyumlu';
                }
            }
        }

        return ['maddeler' => $maddeler, 'hucreler' => $hucreler];
    }

    /**
     * BEKRA (Büyük Endüstriyel Kazaların Önlenmesi Hk. Yön. — Seveso III) Ek-1
     * eşik analizi: firmanın kayıtlı kimyasal stoklarını (kg/ton/L) alt ve üst
     * seviye tonaj eşikleriyle karşılaştırır.
     *
     * @param  Collection<int, KimyasalUrun>  $urunler
     * @return array{seviye: 'ust'|'alt'|'yaklasan'|'kapsam_disi', etiket: string, kalemler: array<int, array{madde: string, ton: float, alt_esik: float, ust_esik: float, oran_alt: float}>}
     */
    public static function bekraAnalizi(Collection $urunler): array
    {
        // BEKRA Yönetmeliği (RG 02.03.2019 / 30702) Ek-1:
        // [CAS => [alt_esik_ton, ust_esik_ton, grup ('H' | 'P' | 'E')]]
        $esikler = [
            '7782-50-5' => [10.0, 25.0, 'H'],      // Klor
            '74-86-2' => [5.0, 50.0, 'P'],         // Asetilen
            '50-00-0' => [5.0, 50.0, 'H'],         // Formaldehit
            '1333-74-0' => [5.0, 50.0, 'P'],       // Hidrojen
            '7647-01-0' => [25.0, 250.0, 'H'],     // HCl
            '68476-85-7' => [50.0, 200.0, 'P'],    // LPG
            '74-98-6' => [50.0, 200.0, 'P'],       // Propan
            '106-97-8' => [50.0, 200.0, 'P'],      // Bütan
            '1336-21-6' => [50.0, 200.0, 'H'],     // Amonyak
            '7782-44-7' => [200.0, 2000.0, 'P'],   // Oksijen
            '67-56-1' => [500.0, 5000.0, 'H'],     // Metanol
            '86290-81-5' => [2500.0, 25000.0, 'P'], // Benzin
            '68334-30-5' => [2500.0, 25000.0, 'P'], // Motorin
        ];

        // Ek-1 Not 4: Toplama kuralı Sağlık (H), Fiziksel (P) ve Çevre (E) grupları için AYRI AYRI uygulanır.
        $gruplar = [
            'H' => ['alt' => 0.0, 'ust' => 0.0],
            'P' => ['alt' => 0.0, 'ust' => 0.0],
            'E' => ['alt' => 0.0, 'ust' => 0.0],
        ];
        $kalemler = [];

        foreach ($urunler as $u) {
            $d = static::detayOku($u);
            $sayi = (float) str_replace(',', '.', preg_replace('/[^0-9.,]/', '', (string) ($d['miktar_sayi'] ?? '')) ?: '0');
            if ($sayi <= 0) {
                continue;
            }

            $birim = mb_strtolower((string) ($d['birim'] ?? ''), 'UTF-8');
            $ton = match ($birim) {
                'ton' => $sayi,
                'kg', 'l' => $sayi / 1000.0,
                default => 0.0,
            };
            if ($ton <= 0) {
                continue;
            }

            $cas = trim((string) $u->cas_no);
            $ghs = $u->ghsKodlari();
            $hMetin = mb_strtoupper((string) ($u->h_kodlari ?? '').' '.(string) ($d['h_ifadeleri'] ?? ''), 'UTF-8');
            $fiziksel = mb_strtolower((string) ($d['fiziksel_hal'] ?? '').' '.(string) ($u->urun_adi ?? ''), 'UTF-8');

            $eslesmeler = [];
            if (isset($esikler[$cas])) {
                $eslesmeler[] = $esikler[$cas];
            } else {
                if (in_array('ghs06', $ghs, true)) {
                    $eslesmeler[] = [5.0, 20.0, 'H']; // H1/H2 Akut Toksik
                }
                if (in_array('ghs01', $ghs, true)) {
                    $eslesmeler[] = [10.0, 50.0, 'P']; // P1a Patlayıcı
                } elseif (in_array('ghs03', $ghs, true)) {
                    $eslesmeler[] = [50.0, 200.0, 'P']; // P8 Oksitleyici
                } elseif (in_array('ghs02', $ghs, true)) {
                    $gazMi = in_array('ghs04', $ghs, true)
                        || str_contains($fiziksel, 'gaz')
                        || str_contains($hMetin, 'H220')
                        || str_contains($hMetin, 'H221');
                    $eslesmeler[] = $gazMi
                        ? [10.0, 50.0, 'P']       // P2 Alevlenir Gazlar
                        : [5000.0, 50000.0, 'P']; // P5c Alevlenir Sıvılar
                }
                if (in_array('ghs09', $ghs, true)) {
                    $e1Mi = str_contains($hMetin, 'H400') || str_contains($hMetin, 'H410');
                    $eslesmeler[] = $e1Mi
                        ? [100.0, 200.0, 'E']  // E1 Sucul Ortam Akut 1 / Kronik 1
                        : [200.0, 500.0, 'E']; // E2 Sucul Ortam Kronik 2
                }
            }

            foreach ($eslesmeler as [$alt, $ust, $grup]) {
                $oranAlt = $ton / $alt;
                $oranUst = $ton / $ust;
                $gruplar[$grup]['alt'] += $oranAlt;
                $gruplar[$grup]['ust'] += $oranUst;

                if ($oranAlt >= 0.1) {
                    $kalemler[] = [
                        'madde' => $u->urun_adi,
                        'grup' => $grup,
                        'ton' => round($ton, 3),
                        'alt_esik' => $alt,
                        'ust_esik' => $ust,
                        'oran_alt' => round($oranAlt * 100, 1),
                    ];
                }
            }
        }

        $maxUstOran = max($gruplar['H']['ust'], $gruplar['P']['ust'], $gruplar['E']['ust']);
        $maxAltOran = max($gruplar['H']['alt'], $gruplar['P']['alt'], $gruplar['E']['alt']);

        if ($maxUstOran >= 1.0) {
            return ['seviye' => 'ust', 'etiket' => 'ÜST SEVİYELİ BEKRA KURULUŞU — Güvenlik Raporu, BÖP ve Dahili Acil Durum Planı ZORUNLU!', 'kalemler' => $kalemler, 'gruplar' => $gruplar];
        }
        if ($maxAltOran >= 1.0) {
            return ['seviye' => 'alt', 'etiket' => 'ALT SEVİYELİ BEKRA KURULUŞU — Büyük Kaza Önleme Politikası (BÖP) & BEKRA Bildirimi ZORUNLU!', 'kalemler' => $kalemler, 'gruplar' => $gruplar];
        }
        if ($maxAltOran >= 0.5) {
            return ['seviye' => 'yaklasan', 'etiket' => 'BEKRA Eşiği Yaklaşıyor (%'.round($maxAltOran * 100).' — stok artışı yakından izlenmelidir)', 'kalemler' => $kalemler, 'gruplar' => $gruplar];
        }

        return ['seviye' => 'kapsam_disi', 'etiket' => 'BEKRA Kapsam Dışı', 'kalemler' => $kalemler, 'gruplar' => $gruplar];
    }

    /**
     * Yerleşik zengin Türkçe + İngilizce + Gündelik Ad Kimyasal Kataloğu.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function katalog(): array
    {
        return [
            [
                'ad' => 'Aseton', 'en_ad' => 'Acetone', 'gundelik' => 'dimetil keton, propanon, oje çıkarıcı',
                'cas' => '67-64-1', 'ec' => '200-662-2', 'formul' => 'C3H6O', 'un' => '1090', 'hal' => 'sivi',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs02', 'ghs07'],
                'h_ifadeleri' => 'H225, H319, H336, EUH066', 'p_ifadeleri' => 'P210, P233, P240, P280, P305+P351+P338',
                'zararlilik_sinifi' => 'Alevlenir sıvı Kat. 2; Göz tahrişi Kat. 2; BHOT Tek Mrz. Kat. 3',
                'depolama' => 'Serin, iyi havalandırılan, patlama korumalı yanıcı sıvı dolabında; topraklı kapta.',
                'uyumsuz' => 'Kuvvetli oksitleyiciler, nitrik/sülfürik asit karışımları, kloroform + bazlar',
                'maruziyet' => 'TWA 500 ppm (1210 mg/m³) — Kimyasal Maddeler Yön. Ek-1',
                'kkd' => 'Solunum: A tipi (AX) organik buhar filtresi; El: Butil kauçuk eldiven; Göz: Kimyasal sıçrama gözlüğü',
                'ilk_yardim' => "Solunum: Temiz havaya çıkarın.\nDeri: Bol suyla yıkayın.\nGöz: En az 15 dk bol suyla yıkayın.\nYutma: Kusturmayın, 114 UZEM / 112 arayın.",
                'dokulme' => 'Ateşleme kaynaklarını kesin; kıvılcımsız alet ve inert emici (vermikülit/kum) ile toplayın; kanalizasyona vermeyin.',
                'kanserojenlik' => 'Sınıflandırılmamış', 'parlama_noktasi' => '-20 °C', 'lel' => '2.5', 'uel' => '12.8',
                'otoyanma' => '465 °C', 'buhar_yogunlugu' => '2.0 (hava=1)', 'nfpa' => 'S:1 Y:3 R:0',
                'yangin' => 'Alkol dirençli köpük, CO₂, kuru kimyevi toz. Su jeti kullanmayın.',
                'kaynak_notu' => 'ICSC 0087 (ILO/WHO) · ECHA CLP uyumlaştırılmış sınıflandırma.',
            ],
            [
                'ad' => 'Hidroklorik Asit (%32-37)', 'en_ad' => 'Hydrochloric Acid', 'gundelik' => 'tuz ruhu, hidroklorik, HCl',
                'cas' => '7647-01-0', 'ec' => '231-595-7', 'formul' => 'HCl', 'un' => '1789', 'hal' => 'sivi',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs05', 'ghs07'],
                'h_ifadeleri' => 'H290, H314, H335', 'p_ifadeleri' => 'P260, P280, P301+P330+P331, P303+P361+P353, P305+P351+P338',
                'zararlilik_sinifi' => 'Metalleri aşındırıcı Kat. 1; Cilt aşındırma Kat. 1B; BHOT Tek Mrz. Kat. 3',
                'depolama' => 'Asit dayanımlı HDPE kapta, havalandırmalı asit dolabında ve sızdırmaz taşma havuzu içinde.',
                'uyumsuz' => 'Kuvvetli bazlar, sodyum hipoklorit (çamaşır suyu → zehirli klor gazı!), aktif metaller (hidrojen gazı), siyanürler',
                'maruziyet' => 'TWA 5 ppm (8 mg/m³) · STEL 10 ppm (15 mg/m³)',
                'kkd' => 'Solunum: E tipi asit gazı filtresi; El: Neopren/nitril kimyasal eldiven; Göz: Tam kapalı gözlük + yüz siperi; Asit önlüğü',
                'ilk_yardim' => "Solunum: Temiz havaya çıkarın, tıbbi destek alın.\nDeri: Kirli giysiyi çıkarın, en az 20 dk bol suyla yıkayın.\nGöz: 20 dk göz duşu.\nYutma: Kusturmayın, su içirin, 112 arayın.",
                'dokulme' => 'Asit nötralize edici (sodyum bikarbonat / soda külü) ile kontrollü nötralize edip emiciyle toplayın.',
                'kanserojenlik' => 'IARC Grup 3', 'parlama_noktasi' => 'Yanıcı değil', 'lel' => '-', 'uel' => '-',
                'otoyanma' => '-', 'buhar_yogunlugu' => '1.27 (HCl gazı)', 'nfpa' => 'S:3 Y:0 R:1',
                'yangin' => 'Kendisi yanmaz; çevre yangınında su sisi ile kapları soğutun (HCl dumanına karşı SCBA).',
                'kaynak_notu' => 'ICSC 0163 (ILO/WHO) · Metallerle temasta yanıcı H₂ gazı üretir.',
            ],
            [
                'ad' => 'Sülfürik Asit (%96-98)', 'en_ad' => 'Sulfuric Acid', 'gundelik' => 'zaç yağı, akü asidi, H2SO4',
                'cas' => '7664-93-9', 'ec' => '231-639-5', 'formul' => 'H2SO4', 'un' => '1830', 'hal' => 'sivi',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs05'],
                'h_ifadeleri' => 'H290, H314', 'p_ifadeleri' => 'P260, P280, P301+P330+P331, P303+P361+P353, P305+P351+P338, P310',
                'zararlilik_sinifi' => 'Cilt aşındırma Kat. 1A; Metalleri aşındırıcı Kat. 1',
                'depolama' => 'Asit dolabında, taşma havuzu içinde; sudan ve organik maddelerden ayrı.',
                'uyumsuz' => 'Su (asla asidin üzerine su dökmeyin!), bazlar, organik/yanıcı maddeler, hipoklorit, metaller',
                'maruziyet' => 'TWA 0.05 mg/m³ (torasik fraksiyon, sis)',
                'kkd' => 'Solunum: P3 + E filtre; El: Viton/Butil asit eldiveni; Göz: Kimyasal gözlük + tam yüz siperi; Asit tulumu',
                'ilk_yardim' => "Solunum: Temiz hava, acil tıbbi yardım.\nDeri: Bol suyla en az 20 dk yıkayın.\nGöz: 20 dk göz duşu + acil göz hekimi.\nYutma: Kusturmayın, 112.",
                'dokulme' => 'Su sıkmayın! Kuru kum/soda külü ile çevreleyip yetkili atık ekibince toplayın.',
                'kanserojenlik' => 'IARC Grup 1 (kuvvetli inorganik asit sisi)', 'parlama_noktasi' => 'Yanıcı değil', 'lel' => '-', 'uel' => '-',
                'otoyanma' => '-', 'buhar_yogunlugu' => '3.4', 'nfpa' => 'S:3 Y:0 R:2 W',
                'yangin' => 'Kuru kimyevi toz veya CO₂ kullanın; doğrudan asit havuzuna su sıkmayın.',
                'kaynak_notu' => 'ICSC 0362 (ILO/WHO) · Suyla şiddetli ekzotermik tepkime verir.',
            ],
            [
                'ad' => 'Nitrik Asit (%65)', 'en_ad' => 'Nitric Acid', 'gundelik' => 'kezzap, HNO3',
                'cas' => '7697-37-2', 'ec' => '231-714-2', 'formul' => 'HNO3', 'un' => '2031', 'hal' => 'sivi',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs03', 'ghs05', 'ghs06'],
                'h_ifadeleri' => 'H272, H290, H314, H331', 'p_ifadeleri' => 'P220, P260, P280, P305+P351+P338, P310',
                'zararlilik_sinifi' => 'Oksitleyici sıvı Kat. 2; Cilt aşındırma Kat. 1A; Akut toksisite (solunum) Kat. 3',
                'depolama' => 'Oksitleyici/asit uyumlu ayrı dolapta, ışıktan ve tüm organik/yanıcı maddelerden uzakta.',
                'uyumsuz' => 'Organik maddeler, solventler, ahşap/kağıt, bazlar, metaller, indirgeyiciler',
                'maruziyet' => 'STEL 1 ppm (2.6 mg/m³)',
                'kkd' => 'Solunum: NO-P3 / SCBA; El: Viton/Butil eldiven; Göz: Tam yüz siperi + kimyasal gözlük',
                'ilk_yardim' => "Solunum: Temiz hava, gecikmeli akciğer ödemi riski için 24 saat tıbbi gözlem.\nDeri/Göz: 20 dk bol su.",
                'dokulme' => 'Organik emici (talaş/bez) KULLANMAYIN (tutuşur)! Yalnız mineral/inert emici kullanın.',
                'kanserojenlik' => 'Sınıflandırılmamış', 'parlama_noktasi' => 'Yanıcı değil (güçlü oksitleyici)', 'lel' => '-', 'uel' => '-',
                'otoyanma' => '-', 'buhar_yogunlugu' => '2.2', 'nfpa' => 'S:4 Y:0 R:0 OX',
                'yangin' => 'Bol su sisi ile soğutun; kahverengi NOx dumanına karşı bağımsız solunum cihazı kullanın.',
                'kaynak_notu' => 'ICSC 0183 (ILO/WHO) · Güçlü oksitleyici — organik maddeleri tutuşturabilir.',
            ],
            [
                'ad' => 'Sodyum Hidroksit (Kostik Soda)', 'en_ad' => 'Sodium Hydroxide', 'gundelik' => 'kostik, sud kostik, lavabo açıcı, NaOH',
                'cas' => '1310-73-2', 'ec' => '215-185-5', 'formul' => 'NaOH', 'un' => '1823', 'hal' => 'kati',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs05'],
                'h_ifadeleri' => 'H290, H314', 'p_ifadeleri' => 'P260, P280, P301+P330+P331, P303+P361+P353, P305+P351+P338, P310',
                'zararlilik_sinifi' => 'Cilt aşındırma Kat. 1A; Metalleri aşındırıcı Kat. 1',
                'depolama' => 'Kuru, ağzı sıkı kapalı plastik/çelik kapta; asitlerden ve nemden uzak.',
                'uyumsuz' => 'Kuvvetli asitler, alüminyum, çinko, kalay (yanıcı H₂ gazı çıkar!), organik halojenler',
                'maruziyet' => 'STEL / Tavan 2 mg/m³ (NIOSH/ACGIH)',
                'kkd' => 'Solunum: P2/P3 toz maskesi; El: Nitril/neopren eldiven; Göz: Kapalı kimyasal gözlük + yüz siperi',
                'ilk_yardim' => "Deri/Göz: Sabunsu kayganlık gidene kadar en az 20-30 dk bol suyla yıkayın.\nYutma: Kusturmayın, 112.",
                'dokulme' => 'Toz kaldırmadan kuru süpürün, kapalı etikete alın; kalıntıyı bol suyla yıkayın.',
                'kanserojenlik' => 'Sınıflandırılmamış', 'parlama_noktasi' => 'Yanıcı değil', 'lel' => '-', 'uel' => '-',
                'otoyanma' => '-', 'buhar_yogunlugu' => '-', 'nfpa' => 'S:3 Y:0 R:1',
                'yangin' => 'Kendisi yanmaz; çevre yangınına uygun söndürücü kullanın.',
                'kaynak_notu' => 'ICSC 0360 (ILO/WHO) · Suyla çözünürken yüksek ısı açığa çıkarır.',
            ],
            [
                'ad' => 'Sodyum Hipoklorit (%5-15)', 'en_ad' => 'Sodium Hypochlorite', 'gundelik' => 'çamaşır suyu, klor, hipoklorit, NaOCl',
                'cas' => '7681-52-9', 'ec' => '231-668-3', 'formul' => 'NaOCl', 'un' => '1791', 'hal' => 'sivi',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs05', 'ghs09'],
                'h_ifadeleri' => 'H314, H400, EUH031', 'p_ifadeleri' => 'P260, P273, P280, P305+P351+P338, P310',
                'zararlilik_sinifi' => 'Cilt aşındırma Kat. 1B; Sucul akut Kat. 1; Asitle toksik gaz',
                'depolama' => 'Serin (<25 °C), güneş ışığından uzak, havalandırmalı yerde; asitlerden tamamen ayrı.',
                'uyumsuz' => 'TÜM ASİTLER (tuz ruhu vb. ile zehirli klor gazı!), amonyak (kloramin gazı!), organik maddeler',
                'maruziyet' => 'Klor gazı için STEL 0.5 ppm (1.5 mg/m³)',
                'kkd' => 'Solunum: B-E tipi gaz filtresi (yoğun maruziyette); El: Nitril/PVC eldiven; Göz: Kimyasal gözlük',
                'ilk_yardim' => "Solunum: Temiz hava.\nDeri/Göz: 15 dk bol suyla yıkayın.\nYutma: Kusturmayın, 114 UZEM.",
                'dokulme' => 'İnert emici ile toplayın; asitli temizleyicilerle asla karıştırmayın; su kaynaklarına vermeyin.',
                'kanserojenlik' => 'IARC Grup 3', 'parlama_noktasi' => 'Yanıcı değil', 'lel' => '-', 'uel' => '-',
                'otoyanma' => '-', 'buhar_yogunlugu' => '-', 'nfpa' => 'S:3 Y:0 R:1 OX',
                'yangin' => 'Su sisi ile kapları soğutun (ısıtılınca O₂ ve Cl₂ gazı salabilir).',
                'kaynak_notu' => 'ICSC 1119 · EUH031: Asitlerle temasta ölümcül klor gazı oluşur.',
            ],
            [
                'ad' => 'Toluen', 'en_ad' => 'Toluene', 'gundelik' => 'toluol, metilbenzen, tiner bileşeni',
                'cas' => '108-88-3', 'ec' => '203-625-9', 'formul' => 'C7H8', 'un' => '1294', 'hal' => 'sivi',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs02', 'ghs07', 'ghs08'],
                'h_ifadeleri' => 'H225, H304, H315, H336, H361d, H373', 'p_ifadeleri' => 'P210, P260, P280, P301+P310, P331',
                'zararlilik_sinifi' => 'Alevlenir sıvı Kat. 2; Üreme toks. Kat. 2; BHOT Tekrarlı Kat. 2; Aspirasyon Kat. 1',
                'depolama' => 'Yanıcı sıvı dolabında, topraklı/exproof ortamda, ısı ve kıvılcımdan uzak.',
                'uyumsuz' => 'Kuvvetli oksitleyiciler, nitrik/sülfürik asit',
                'maruziyet' => 'TWA 50 ppm (192 mg/m³) · STEL 100 ppm (384 mg/m³) · Deri işareti',
                'kkd' => 'Solunum: A2 organik buhar maskesi; El: Viton/PVA eldiven; Göz: Kimyasal gözlük; Antistatik ayakkabı',
                'ilk_yardim' => "Solunum: Temiz hava.\nDeri: Su ve sabunla yıkayın.\nYutma: ASLA kusturmayın (aspirasyon riski!), 112.",
                'dokulme' => 'Ateşleme kaynaklarını kapatın; kıvılcımsız malzeme ve emici pedle toplayın.',
                'kanserojenlik' => 'IARC Grup 3 (Üreme toksisitesi şüphesi H361d)', 'parlama_noktasi' => '4 °C', 'lel' => '1.1', 'uel' => '7.1',
                'otoyanma' => '480 °C', 'buhar_yogunlugu' => '3.1', 'nfpa' => 'S:2 Y:3 R:0',
                'yangin' => 'Köpük, CO₂, kuru kimyevi toz. Su jeti yangını yayar.',
                'kaynak_notu' => 'ICSC 0078 (ILO/WHO) · Deriden emilir, hamile çalışanlar için kısıtlı.',
            ],
            [
                'ad' => 'Ksilen (Karışım İzomerler)', 'en_ad' => 'Xylene', 'gundelik' => 'ksilol, boya inceltici, tiner',
                'cas' => '1330-20-7', 'ec' => '215-535-7', 'formul' => 'C8H10', 'un' => '1307', 'hal' => 'sivi',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs02', 'ghs07', 'ghs08'],
                'h_ifadeleri' => 'H226, H304, H312, H315, H319, H332, H335, H373', 'p_ifadeleri' => 'P210, P260, P280, P301+P310, P331',
                'zararlilik_sinifi' => 'Alevlenir sıvı Kat. 3; Akut toks. Kat. 4; Aspirasyon Kat. 1',
                'depolama' => 'Yanıcı sıvı dolabında, iyi havalandırılan serin alanda.',
                'uyumsuz' => 'Kuvvetli oksitleyiciler, kuvvetli asitler',
                'maruziyet' => 'TWA 50 ppm (221 mg/m³) · STEL 100 ppm (442 mg/m³) · Deri',
                'kkd' => 'Solunum: A2 organik buhar filtresi; El: Viton/nitril eldiven; Göz: Kimyasal gözlük',
                'ilk_yardim' => "Solunum: Temiz hava.\nDeri: Sabunlu su.\nYutma: Kusturmayın (akciğer aspirasyonu), 112.",
                'dokulme' => 'Kıvılcım kaynaklarını kesin, inert emiciyle toplayın.',
                'kanserojenlik' => 'IARC Grup 3', 'parlama_noktasi' => '25 °C', 'lel' => '1.0', 'uel' => '7.0',
                'otoyanma' => '463 °C', 'buhar_yogunlugu' => '3.7', 'nfpa' => 'S:2 Y:3 R:0',
                'yangin' => 'Köpük, CO₂, kuru toz.',
                'kaynak_notu' => 'ICSC 0084 (ILO/WHO).',
            ],
            [
                'ad' => 'Selülozik / Sentetik Tiner', 'en_ad' => 'Paint Thinner (Solvent Blend)', 'gundelik' => 'tiner, boya tineri, solvent',
                'cas' => '64742-89-8', 'ec' => '265-192-2', 'formul' => 'Karışım', 'un' => '1263', 'hal' => 'sivi',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs02', 'ghs07', 'ghs08'],
                'h_ifadeleri' => 'H225, H304, H315, H319, H336, H373', 'p_ifadeleri' => 'P210, P240, P280, P301+P310, P331',
                'zararlilik_sinifi' => 'Alevlenir sıvı Kat. 2; Aspirasyon Kat. 1; BHOT Tek/Tekrarlı',
                'depolama' => 'Topraklı yanıcı sıvı dolabında; ateşleme ve statik elektrikten uzak.',
                'uyumsuz' => 'Oksitleyiciler, kuvvetli asitler, kaynak kıvılcımları',
                'maruziyet' => 'Bileşen bazlı (Toluen/Ksilen sınır değerleri — ürüne özgü GBF kontrol edilmeli)',
                'kkd' => 'Solunum: A2 organik buhar maskesi; El: Nitril/Viton eldiven; Göz: Kimyasal gözlük',
                'ilk_yardim' => "Solunum: Temiz hava.\nYutma: Kusturmayın, 112.",
                'dokulme' => 'Ateşleme kaynaklarını kesin; kıvılcımsız alet ve emici pedle toplayın.',
                'kanserojenlik' => 'Ürün GBF kontrol edilmeli', 'parlama_noktasi' => '< 21 °C', 'lel' => '1.1', 'uel' => '7.5',
                'otoyanma' => '~450 °C', 'buhar_yogunlugu' => '> 3 (havadan ağır)', 'nfpa' => 'S:2 Y:3 R:0',
                'yangin' => 'Köpük, CO₂, kuru kimyevi toz.',
                'kaynak_notu' => 'Ticari karışım — kesin H/P ve sınır değerler için tedarikçi GBF’si esas alınmalıdır.',
            ],
            [
                'ad' => 'Etanol (Etil Alkol)', 'en_ad' => 'Ethanol', 'gundelik' => 'alkol, ispirto, dezenfektan alkolü',
                'cas' => '64-17-5', 'ec' => '200-578-6', 'formul' => 'C2H5OH', 'un' => '1170', 'hal' => 'sivi',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs02', 'ghs07'],
                'h_ifadeleri' => 'H225, H319', 'p_ifadeleri' => 'P210, P233, P280, P305+P351+P338',
                'zararlilik_sinifi' => 'Alevlenir sıvı Kat. 2; Göz tahrişi Kat. 2',
                'depolama' => 'Serin, iyi havalandırılan yanıcı sıvı dolabında; kıvılcım kaynaklarından uzak.',
                'uyumsuz' => 'Kuvvetli oksitleyiciler, nitrik asit, peroksitler, alkali metaller',
                'maruziyet' => 'STEL 1000 ppm (ACGIH)',
                'kkd' => 'El: Butil/nitril eldiven; Göz: Koruyucu gözlük; Yoğun buharda A tipi maske',
                'ilk_yardim' => "Göz: 15 dk bol suyla yıkayın.\nSolunum: Temiz hava.",
                'dokulme' => 'Ateşleme kaynaklarını kesin, inert emici ile toplayın.',
                'kanserojenlik' => 'Sınıflandırılmamış (mesleki solunum)', 'parlama_noktasi' => '13 °C', 'lel' => '3.3', 'uel' => '19.0',
                'otoyanma' => '363 °C', 'buhar_yogunlugu' => '1.6', 'nfpa' => 'S:2 Y:3 R:0',
                'yangin' => 'Alkol dirençli köpük, CO₂, kuru toz.',
                'kaynak_notu' => 'ICSC 0044 (ILO/WHO).',
            ],
            [
                'ad' => 'İzopropil Alkol (2-Propanol)', 'en_ad' => 'Isopropyl Alcohol (IPA)', 'gundelik' => 'IPA, izopropanol, elektronik temizleyici',
                'cas' => '67-63-0', 'ec' => '200-661-7', 'formul' => 'C3H8O', 'un' => '1219', 'hal' => 'sivi',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs02', 'ghs07'],
                'h_ifadeleri' => 'H225, H319, H336', 'p_ifadeleri' => 'P210, P233, P280, P305+P351+P338',
                'zararlilik_sinifi' => 'Alevlenir sıvı Kat. 2; Göz tahrişi Kat. 2; BHOT Tek Mrz. Kat. 3',
                'depolama' => 'Yanıcı sıvı dolabında, serin ve iyi havalandırılan ortamda.',
                'uyumsuz' => 'Kuvvetli oksitleyiciler, kuvvetli asitler, alüminyum',
                'maruziyet' => 'TWA 200 ppm · STEL 400 ppm (ACGIH)',
                'kkd' => 'El: Nitril eldiven; Göz: Kimyasal gözlük; Buhar yoğunluğunda A tipi filtre',
                'ilk_yardim' => "Göz: 15 dk bol su.\nSolunum: Temiz hava.\nYutma: Kusturmayın, 114 UZEM.",
                'dokulme' => 'Kıvılcım kaynaklarını kesin, inert emiciyle toplayın.',
                'kanserojenlik' => 'IARC Grup 3', 'parlama_noktasi' => '12 °C', 'lel' => '2.0', 'uel' => '12.7',
                'otoyanma' => '399 °C', 'buhar_yogunlugu' => '2.1', 'nfpa' => 'S:1 Y:3 R:0',
                'yangin' => 'Alkol dirençli köpük, CO₂, kuru toz.',
                'kaynak_notu' => 'ICSC 0554 (ILO/WHO).',
            ],
            [
                'ad' => 'Metanol (Metil Alkol)', 'en_ad' => 'Methanol', 'gundelik' => 'odun ruhu, metil alkol',
                'cas' => '67-56-1', 'ec' => '200-659-6', 'formul' => 'CH3OH', 'un' => '1230', 'hal' => 'sivi',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs02', 'ghs06', 'ghs08'],
                'h_ifadeleri' => 'H225, H301, H311, H331, H370', 'p_ifadeleri' => 'P210, P260, P280, P301+P310, P308+P311',
                'zararlilik_sinifi' => 'Alevlenir sıvı Kat. 2; Akut toks. Kat. 3; BHOT Tek Mrz. Kat. 1 (görme siniri)',
                'depolama' => 'Kilitli yanıcı/toksik dolapta, topraklı kapta, serin ve havalandırılan yerde.',
                'uyumsuz' => 'Oksitleyiciler, kuvvetli asitler, alkali metaller',
                'maruziyet' => 'TWA 200 ppm (260 mg/m³) · Deri işareti',
                'kkd' => 'Solunum: AX organik buhar filtresi / SCBA; El: Butil eldiven; Göz: Kapalı gözlük',
                'ilk_yardim' => "HER MARUZİYETTE ACİL TIBBİ MÜDAHALE (körlük/ölüm riski)! 112 ve 114 UZEM'i derhal arayın.",
                'dokulme' => 'Ateşleme kaynaklarını kesin, alanı boşaltın, solunum korumasıyla inert emiciyle toplayın.',
                'kanserojenlik' => 'Sınıflandırılmamış', 'parlama_noktasi' => '11 °C', 'lel' => '6.0', 'uel' => '36.0',
                'otoyanma' => '455 °C', 'buhar_yogunlugu' => '1.1', 'nfpa' => 'S:1 Y:3 R:0',
                'yangin' => 'Alkol dirençli köpük, CO₂, kuru toz (alevi gündüz görünmez olabilir!).',
                'kaynak_notu' => 'ICSC 0057 (ILO/WHO) · Deriden hızla emilir; alevi renksizdir.',
            ],
            [
                'ad' => 'Benzin (Kurşunsuz)', 'en_ad' => 'Gasoline / Petrol', 'gundelik' => 'benzin, akaryakıt, yakıt',
                'cas' => '86290-81-5', 'ec' => '289-220-8', 'formul' => 'C4-C12 Hidrokarbon', 'un' => '1203', 'hal' => 'sivi',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs02', 'ghs07', 'ghs08', 'ghs09'],
                'h_ifadeleri' => 'H224, H304, H315, H336, H340, H350, H361fd, H411', 'p_ifadeleri' => 'P201, P210, P240, P273, P280, P301+P310, P331',
                'zararlilik_sinifi' => 'Çok kolay alevlenir sıvı Kat. 1; Kanserojen Kat. 1B; Mutajen Kat. 1B; Sucul kronik Kat. 2',
                'depolama' => 'ATEX uyumlu yakıt tankı veya sertifikalı topraklı bidonda; statik elektriğe karşı topraklı.',
                'uyumsuz' => 'Kuvvetli oksitleyiciler, ısı/kıvılcım/açık alev',
                'maruziyet' => 'Benzen içeriği nedeniyle ≤ 1 ppm (3.25 mg/m³) benzen sınırı izlenmelidir',
                'kkd' => 'Solunum: A2 organik buhar maskesi; El: Nitril/Viton; Göz: Koruyucu gözlük; Antistatik iş elbisesi',
                'ilk_yardim' => "Solunum: Temiz hava.\nYutma: ASLA kusturmayın, 112.",
                'dokulme' => 'Ateşleme kaynaklarını kesin; yağ emici sosis/ped ile çevreleyin; toprağa ve kanala vermeyin.',
                'kanserojenlik' => 'Kanserojen Kat. 1B (H350) · IARC Grup 2B / Benzen Grup 1', 'parlama_noktasi' => '-43 °C', 'lel' => '1.4', 'uel' => '7.6',
                'otoyanma' => '280 °C', 'buhar_yogunlugu' => '3-4 (havadan ağır)', 'nfpa' => 'S:1 Y:3 R:0',
                'yangin' => 'Köpük, CO₂, kuru kimyevi toz. Su jeti kullanmayın.',
                'kaynak_notu' => 'CMR madde (H350/H340) — Kanserojen ve Mutajen Maddeler Yönetmeliği kapsamına dikkat.',
            ],
            [
                'ad' => 'Motorin (Dizel Yakıt)', 'en_ad' => 'Diesel Fuel', 'gundelik' => 'mazot, dizel, akaryakıt',
                'cas' => '68334-30-5', 'ec' => '269-822-7', 'formul' => 'C10-C22 Hidrokarbon', 'un' => '1202', 'hal' => 'sivi',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs02', 'ghs07', 'ghs08', 'ghs09'],
                'h_ifadeleri' => 'H226, H304, H315, H332, H351, H373, H411', 'p_ifadeleri' => 'P210, P273, P280, P301+P310, P331',
                'zararlilik_sinifi' => 'Alevlenir sıvı Kat. 3; Aspirasyon Kat. 1; Kanserojen Kat. 2; Sucul kronik Kat. 2',
                'depolama' => 'Çift cidarlı veya taşma havuzlu yakıt tankında, ateş kaynaklarından uzak.',
                'uyumsuz' => 'Kuvvetli oksitleyiciler',
                'maruziyet' => 'TWA 100 mg/m³ (ACGIH — toplam hidrokarbon)',
                'kkd' => 'El: Nitril eldiven; Göz: Koruyucu gözlük; Sıçrama riskinde iş önlüğü',
                'ilk_yardim' => "Deri: Sabun ve bol su.\nYutma: Kusturmayın, 112.",
                'dokulme' => 'Yağ/yakıt emici ped ve bariyer ile çevreleyip tehlikeli atık olarak bertaraf edin.',
                'kanserojenlik' => 'Kanserojen Kat. 2 (H351)', 'parlama_noktasi' => '> 55 °C', 'lel' => '0.6', 'uel' => '6.5',
                'otoyanma' => '225 °C', 'buhar_yogunlugu' => '> 4', 'nfpa' => 'S:1 Y:2 R:0',
                'yangin' => 'Köpük, kuru kimyevi toz, CO₂, su sisi.',
                'kaynak_notu' => 'ICSC 1561 · Taşma havuzu ve topraklama gereklidir.',
            ],
            [
                'ad' => 'Amonyak Çözeltisi (%25)', 'en_ad' => 'Ammonia Solution 25%', 'gundelik' => 'amonyak, NH3, amonyum hidroksit',
                'cas' => '1336-21-6', 'ec' => '215-647-6', 'formul' => 'NH4OH', 'un' => '2672', 'hal' => 'sivi',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs05', 'ghs07', 'ghs09'],
                'h_ifadeleri' => 'H314, H335, H400', 'p_ifadeleri' => 'P260, P273, P280, P305+P351+P338, P310',
                'zararlilik_sinifi' => 'Cilt aşındırma Kat. 1B; BHOT Tek Mrz. Kat. 3; Sucul akut Kat. 1',
                'depolama' => 'Serin (<25 °C), iyi havalandırılan yerde, baz dolabında; kapak basınç tahliyeli.',
                'uyumsuz' => 'Asitler, sodyum hipoklorit (zehirli kloramin gazı!), halojenler, bakır/çinko',
                'maruziyet' => 'TWA 20 ppm (14 mg/m³) · STEL 50 ppm (36 mg/m³)',
                'kkd' => 'Solunum: K tipi amonyak filtresi; El: Butil/neopren eldiven; Göz: Kapalı gözlük + yüz siperi',
                'ilk_yardim' => "Solunum: Temiz hava.\nGöz/Deri: En az 20 dk bol suyla yıkayın, tıbbi yardım alın.",
                'dokulme' => 'Buharı su sisiyle bastırın, seyreltip kontrollü toplayın; su kaynaklarına vermeyin.',
                'kanserojenlik' => 'Sınıflandırılmamış', 'parlama_noktasi' => 'Yanıcı değil (buharı kapalıda patlayıcı olabilir)', 'lel' => '15.0', 'uel' => '28.0',
                'otoyanma' => '651 °C', 'buhar_yogunlugu' => '0.6 (NH3)', 'nfpa' => 'S:3 Y:1 R:0',
                'yangin' => 'Su sisi ile kapları soğutun.',
                'kaynak_notu' => 'ICSC 0215 (ILO/WHO).',
            ],
            [
                'ad' => 'Hidrojen Peroksit (%35)', 'en_ad' => 'Hydrogen Peroxide 35%', 'gundelik' => 'oksijenli su, perhidrol, H2O2',
                'cas' => '7722-84-1', 'ec' => '231-765-0', 'formul' => 'H2O2', 'un' => '2014', 'hal' => 'sivi',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs03', 'ghs05', 'ghs07'],
                'h_ifadeleri' => 'H272, H302, H314, H332, H335', 'p_ifadeleri' => 'P220, P280, P305+P351+P338, P310',
                'zararlilik_sinifi' => 'Oksitleyici sıvı Kat. 2; Cilt aşındırma Kat. 1B; Akut toks. Kat. 4',
                'depolama' => 'Havalandırmalı kapaklı orijinal HDPE bidonda, serin ve ışıktan uzak; oksitleyici bölümünde.',
                'uyumsuz' => 'Yanıcı/organik maddeler, ağır metaller, bazlar, indirgeyiciler, aseton (patlayıcı peroksit!)',
                'maruziyet' => 'TWA 1 ppm (1.4 mg/m³)',
                'kkd' => 'El: Nitril/neopren eldiven; Göz: Kimyasal gözlük + yüz siperi; Kimyasal önlük',
                'ilk_yardim' => "Deri/Göz: Derhal bol suyla en az 15 dk yıkayın.\nYutma: Kusturmayın, bol su, 112.",
                'dokulme' => 'Bol suyla seyreltin; organik emici (talaş/kağıt) ASLA kullanmayın (tutuşur)!',
                'kanserojenlik' => 'IARC Grup 3', 'parlama_noktasi' => 'Yanıcı değil (oksitleyici)', 'lel' => '-', 'uel' => '-',
                'otoyanma' => '-', 'buhar_yogunlugu' => '-', 'nfpa' => 'S:3 Y:0 R:1 OX',
                'yangin' => 'Yalnız bol su / su sisi kullanın.',
                'kaynak_notu' => 'ICSC 0164 · Kirlendiğinde O₂ açığa çıkararak kabı patlatabilir.',
            ],
            [
                'ad' => 'Asetilen (Çözünmüş Gaz)', 'en_ad' => 'Acetylene', 'gundelik' => 'kaynak gazı, oksiasetilen, C2H2',
                'cas' => '74-86-2', 'ec' => '200-816-9', 'formul' => 'C2H2', 'un' => '1001', 'hal' => 'gaz',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs02', 'ghs04'],
                'h_ifadeleri' => 'H220, H230, H280', 'p_ifadeleri' => 'P210, P377, P381, P403',
                'zararlilik_sinifi' => 'Çok kolay alevlenir gaz Kat. 1; Basınçlı gaz (çözünmüş)',
                'depolama' => 'Tüpler DİK konumda, zincirle sabit, güneşten uzak, açık/iyi havalandırmalı tüp kafesinde; Oksijenden en az 6 m (veya yangın duvarı) ayrı!',
                'uyumsuz' => 'Oksijen tüpleri (6 m mesafe!), klor, bakır (>%65 bakırlı alaşımlar — patlayıcı asetilür!), gümüş',
                'maruziyet' => 'Basit boğucu (ortam O₂ ≥ %19.5 olmalı)',
                'kkd' => 'Alev geri tepme valfi zorunlu; Kaynak gözlüğü, deri eldiven, yanmaz önlük, çelik burunlu ayakkabı',
                'ilk_yardim' => "Solunum: Temiz havaya çıkarın, nefes yoksa suni solunum, 112.",
                'dokulme' => 'Tüm ateşleme kaynaklarını kesin, vanayı kapatın, alanı boşaltıp havalandırın.',
                'kanserojenlik' => 'Sınıflandırılmamış', 'parlama_noktasi' => 'Gaz', 'lel' => '2.3', 'uel' => '100.0',
                'otoyanma' => '305 °C', 'buhar_yogunlugu' => '0.9 (havadan hafif)', 'nfpa' => 'S:0 Y:4 R:3',
                'yangin' => 'Gaz akışı kesilmeden alevi söndürmeyin! Tüp ısındıysa alanı 300 m boşaltın ve uzaktan suyla soğutun.',
                'kaynak_notu' => 'ICSC 0089 · Tüp asla yatay kullanılmaz; alev geri tepme emniyeti şarttır.',
            ],
            [
                'ad' => 'Oksijen (Sıkıştırılmış Gaz)', 'en_ad' => 'Oxygen (Compressed)', 'gundelik' => 'oksijen tüpü, O2',
                'cas' => '7782-44-7', 'ec' => '231-956-9', 'formul' => 'O2', 'un' => '1072', 'hal' => 'gaz',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs03', 'ghs04'],
                'h_ifadeleri' => 'H270, H280', 'p_ifadeleri' => 'P220, P244, P370+P376, P403',
                'zararlilik_sinifi' => 'Oksitleyici gaz Kat. 1; Basınçlı gaz',
                'depolama' => 'Tüpler dik ve zincirli; yanıcı gazlardan (asetilen, LPG) en az 6 m ayrı; YAĞ ve GRESTEN kesinlikle uzak!',
                'uyumsuz' => 'Yağ ve gres (vana/manometrede yağ kendiliğinden patlar!), asetilen, LPG, tüm yanıcı maddeler',
                'maruziyet' => 'Oksijen zenginleşmesi (>%23.5) şiddetli yangın riski yaratır',
                'kkd' => 'Yağsız temiz iş eldiveni, çelik burunlu ayakkabı',
                'ilk_yardim' => "Yüksek konsantrasyonda maruziyette normal havaya çıkarın.",
                'dokulme' => 'Vanayı kapatın, alanı havalandırın; kesinlikle sigara/kıvılcım yaklaştırmayın.',
                'kanserojenlik' => 'Sınıflandırılmamış', 'parlama_noktasi' => 'Yanıcı değil (şiddetli oksitleyici)', 'lel' => '-', 'uel' => '-',
                'otoyanma' => '-', 'buhar_yogunlugu' => '1.1', 'nfpa' => 'S:0 Y:0 R:0 OX',
                'yangin' => 'Oksijen vanasını kapatın, tüpleri su sisiyle soğutun.',
                'kaynak_notu' => 'ICSC 0138 · Vana ve regülatöre ASLA yağlı elle dokunmayın.',
            ],
            [
                'ad' => 'LPG (Propan - Bütan)', 'en_ad' => 'Liquefied Petroleum Gas', 'gundelik' => 'tüp gaz, propan, bütan, sanayi tüpü',
                'cas' => '68476-85-7', 'ec' => '270-704-2', 'formul' => 'C3H8 / C4H10', 'un' => '1965', 'hal' => 'gaz',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs02', 'ghs04'],
                'h_ifadeleri' => 'H220, H280', 'p_ifadeleri' => 'P210, P377, P381, P410+P403',
                'zararlilik_sinifi' => 'Çok kolay alevlenir gaz Kat. 1; Basınçlı gaz (sıvılaştırılmış)',
                'depolama' => 'Zemin kotunda veya üstünde (ASLA bodrumda değil!), açık havada tel kafeste, dik ve zincirli.',
                'uyumsuz' => 'Oksijen ve oksitleyiciler, ateşleme kaynakları, çukur/bodrum alanlar',
                'maruziyet' => 'TWA 1000 ppm (ACGIH/OSHA)',
                'kkd' => 'Soğuk yanığına karşı kriyojenik/deri eldiven, antistatik ayakkabı, gaz dedektörü',
                'ilk_yardim' => "Solunum: Temiz hava.\nSıvı temasında soğuk yanığı: Ilık suyla (ovmadan) ısıtın.",
                'dokulme' => 'LPG havadan ağırdır, zeminde birikir! Elektrik düğmesine dokunmayın, vanayı kapatın, zeminden havalandırın.',
                'kanserojenlik' => '1,3-Bütadien <%0.1 ise kanserojen değil', 'parlama_noktasi' => '-104 °C', 'lel' => '1.8', 'uel' => '9.5',
                'otoyanma' => '410 °C', 'buhar_yogunlugu' => '1.5-2.0 (havadan ağır)', 'nfpa' => 'S:1 Y:4 R:0',
                'yangin' => 'Gaz akışı kesilmeden alevi söndürmeyin; tüpleri bol suyla soğutun (BLEVE riski).',
                'kaynak_notu' => 'PKD (Patlamadan Korunma Dokümanı) zorunludur.',
            ],
            [
                'ad' => 'Portland Çimento', 'en_ad' => 'Portland Cement', 'gundelik' => 'çimento, harç, beton tozu',
                'cas' => '65997-15-1', 'ec' => '266-043-4', 'formul' => 'Kalsiyum silikatlar', 'un' => '-', 'hal' => 'toz',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs05', 'ghs07'],
                'h_ifadeleri' => 'H315, H317, H318, H335', 'p_ifadeleri' => 'P261, P280, P302+P352, P305+P351+P338, P310',
                'zararlilik_sinifi' => 'Ciddi göz hasarı Kat. 1; Cilt tahrişi Kat. 2; Cilt hassaslaştırma Kat. 1 (Cr VI)',
                'depolama' => 'Kuru, nemden korunmuş, kapalı torba veya siloda.',
                'uyumsuz' => 'Asitler, amonyum tuzları, alüminyum tozu',
                'maruziyet' => 'Solunabilir toz 5 mg/m³ · Toplam toz 10 mg/m³ (Kristal silika kontrolü)',
                'kkd' => 'Solunum: FFP2/FFP3 toz maskesi; El: Alkali dayanımlı nitril eldiven; Göz: Toz geçirmez gözlük; Uzun kollu iş elbisesi',
                'ilk_yardim' => "Göz: Ovmadan 15 dk bol suyla yıkayın.\nDeri: Islak çimentoyu kurumadan bol su ve nötr sabunla yıkayın.",
                'dokulme' => 'Kuru süpürmeyin (toz kaldırır); HEPA vakumla veya hafif nemlendirerek toplayın.',
                'kanserojenlik' => 'İçerdiği kristal silika oranına göre izlenir', 'parlama_noktasi' => 'Yanıcı değil', 'lel' => '-', 'uel' => '-',
                'otoyanma' => '-', 'buhar_yogunlugu' => '-', 'nfpa' => 'S:2 Y:0 R:0',
                'yangin' => 'Yanmaz.',
                'kaynak_notu' => 'Islak harç pH ~12-13 olduğundan ciddi kimyasal yanık (çimento yanığı) yapar.',
            ],
            [
                'ad' => 'Epoksi Reçine (Bisfenol A)', 'en_ad' => 'Epoxy Resin (BADGE)', 'gundelik' => 'epoksi, zemin kaplama, iki bileşenli yapıştırıcı',
                'cas' => '25068-38-6', 'ec' => '500-033-5', 'formul' => '(C18H21ClO3)n', 'un' => '3082', 'hal' => 'sivi',
                'sinyal' => 'Dikkat', 'ghs' => ['ghs07', 'ghs09'],
                'h_ifadeleri' => 'H315, H317, H319, H411', 'p_ifadeleri' => 'P261, P273, P280, P302+P352, P333+P313',
                'zararlilik_sinifi' => 'Cilt hassaslaştırma Kat. 1; Cilt/göz tahrişi Kat. 2; Sucul kronik Kat. 2',
                'depolama' => 'Orijinal kapalı kabında, 10-30 °C arası, sertleştiriciden (amin) ayrı rafta.',
                'uyumsuz' => 'Kuvvetli asitler, bazlar, oksitleyiciler, kontrolsüz amin sertleştirici karışımı (ekzotermik ısı!)',
                'maruziyet' => 'Cilt temasından kaçının (alerjik dermatit riski yüksektir)',
                'kkd' => 'El: Kalın nitril eldiven (lateks kullanmayın!); Göz: Koruyucu gözlük; Kapalı alanda A2 filtre',
                'ilk_yardim' => "Deri: Solventle değil özel el temizleyici ve sabunlu suyla yıkayın.\nGöz: 15 dk bol su.",
                'dokulme' => 'Kum/emici ile toplayıp tehlikeli atık kabına alın; kanala vermeyin.',
                'kanserojenlik' => 'Sınıflandırılmamış', 'parlama_noktasi' => '> 150 °C', 'lel' => '-', 'uel' => '-',
                'otoyanma' => '-', 'buhar_yogunlugu' => '-', 'nfpa' => 'S:2 Y:1 R:0',
                'yangin' => 'Köpük, CO₂, kuru kimyevi toz.',
                'kaynak_notu' => 'Sertleştirici (B bileşeni — poliamin) genellikle GHS05 aşındırıcıdır; ayrıca envantere eklenmelidir.',
            ],
            [
                'ad' => 'Solvent Bazlı Boya / Astar', 'en_ad' => 'Solvent-Based Paint', 'gundelik' => 'sentetik boya, antipas, son kat boya, yağlı boya',
                'cas' => '', 'ec' => '', 'formul' => 'Karışım', 'un' => '1263', 'hal' => 'sivi',
                'sinyal' => 'Dikkat', 'ghs' => ['ghs02', 'ghs07', 'ghs08'],
                'h_ifadeleri' => 'H226, H315, H317, H336, H373', 'p_ifadeleri' => 'P210, P260, P280, P370+P378',
                'zararlilik_sinifi' => 'Alevlenir sıvı Kat. 3; BHOT Tek/Tekrarlı; Cilt hassaslaştırma',
                'depolama' => 'Serin, havalandırmalı boya deposunda, sızdırmazlık tavasında, ateş kaynaklarından uzak.',
                'uyumsuz' => 'Oksitleyiciler, kuvvetli asit/bazlar, kaynak işleri',
                'maruziyet' => 'Boya kabini havalandırması zorunlu (ürün GBF esas alınır)',
                'kkd' => 'Solunum: A2P2 boya maskesi; El: Nitril eldiven; Göz: Koruyucu gözlük; Boya tulumu',
                'ilk_yardim' => "Solunum: Temiz hava.\nDeri: Sabun ve su (tinerle yıkamayın!).",
                'dokulme' => 'Emici ped/kumla toplayıp kapalı metal atık kutusuna alın (yağlı bezler kendiliğinden tutuşabilir!).',
                'kanserojenlik' => 'Ürün GBF kontrol edilmeli', 'parlama_noktasi' => '23-40 °C', 'lel' => '0.8', 'uel' => '7.0',
                'otoyanma' => '> 250 °C', 'buhar_yogunlugu' => '> 3', 'nfpa' => 'S:2 Y:3 R:0',
                'yangin' => 'Köpük, CO₂, kuru toz.',
                'kaynak_notu' => 'Boyalı üstübü/bezler kendiliğinden tutuşma riski nedeniyle kapaklı metal atık kutusunda biriktirilmelidir.',
            ],
            [
                'ad' => 'Fosforik Asit (%85)', 'en_ad' => 'Phosphoric Acid', 'gundelik' => 'pas sökücü asit, H3PO4',
                'cas' => '7664-38-2', 'ec' => '231-633-2', 'formul' => 'H3PO4', 'un' => '1805', 'hal' => 'sivi',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs05'],
                'h_ifadeleri' => 'H290, H314', 'p_ifadeleri' => 'P280, P301+P330+P331, P303+P361+P353, P305+P351+P338',
                'zararlilik_sinifi' => 'Cilt aşındırma Kat. 1B; Metalleri aşındırıcı Kat. 1',
                'depolama' => 'Asit dolabında, taşma havuzu içinde.',
                'uyumsuz' => 'Kuvvetli bazlar, aktif metaller, sodyum hipoklorit',
                'maruziyet' => 'TWA 1 mg/m³ · STEL 2 mg/m³',
                'kkd' => 'El: Nitril/neopren eldiven; Göz: Kimyasal gözlük + yüz siperi; Asit önlüğü',
                'ilk_yardim' => "Deri/Göz: 20 dk bol suyla yıkayın.\nYutma: Kusturmayın, 112.",
                'dokulme' => 'Soda külü ile nötralize edip emici ile toplayın.',
                'kanserojenlik' => 'Sınıflandırılmamış', 'parlama_noktasi' => 'Yanıcı değil', 'lel' => '-', 'uel' => '-',
                'otoyanma' => '-', 'buhar_yogunlugu' => '-', 'nfpa' => 'S:3 Y:0 R:0',
                'yangin' => 'Yanmaz; çevre yangınında su sisi kullanın.',
                'kaynak_notu' => 'ICSC 1008 (ILO/WHO).',
            ],
            [
                'ad' => 'Potasyum Hidroksit (Potas Kostik)', 'en_ad' => 'Potassium Hydroxide', 'gundelik' => 'potas kostik, KOH',
                'cas' => '1310-58-3', 'ec' => '215-181-3', 'formul' => 'KOH', 'un' => '1813', 'hal' => 'kati',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs05', 'ghs07'],
                'h_ifadeleri' => 'H290, H302, H314', 'p_ifadeleri' => 'P260, P280, P305+P351+P338, P310',
                'zararlilik_sinifi' => 'Cilt aşındırma Kat. 1A; Akut toks. (oral) Kat. 4',
                'depolama' => 'Kuru, kapalı kapta; asitlerden ve nemden uzak.',
                'uyumsuz' => 'Asitler, alüminyum, çinko, nem',
                'maruziyet' => 'Tavan 2 mg/m³ (ACGIH)',
                'kkd' => 'Solunum: P2 toz maskesi; El: Nitril eldiven; Göz: Kapalı gözlük + yüz siperi',
                'ilk_yardim' => "Deri/Göz: 20 dk bol su.\nYutma: Kusturmayın, 112.",
                'dokulme' => 'Kuru toplayın, asit kullanmadan kontrollü temizleyin.',
                'kanserojenlik' => 'Sınıflandırılmamış', 'parlama_noktasi' => 'Yanıcı değil', 'lel' => '-', 'uel' => '-',
                'otoyanma' => '-', 'buhar_yogunlugu' => '-', 'nfpa' => 'S:3 Y:0 R:1',
                'yangin' => 'Yanmaz.',
                'kaynak_notu' => 'ICSC 0357 (ILO/WHO).',
            ],
            [
                'ad' => 'Antifriz (Etilen Glikol)', 'en_ad' => 'Ethylene Glycol', 'gundelik' => 'antifriz, soğutma sıvısı, glikol',
                'cas' => '107-21-1', 'ec' => '203-473-3', 'formul' => 'C2H6O2', 'un' => '-', 'hal' => 'sivi',
                'sinyal' => 'Dikkat', 'ghs' => ['ghs07', 'ghs08'],
                'h_ifadeleri' => 'H302, H373', 'p_ifadeleri' => 'P260, P264, P301+P312',
                'zararlilik_sinifi' => 'Akut toks. (oral) Kat. 4; BHOT Tekrarlı Kat. 2 (böbrek)',
                'depolama' => 'Orijinal etiketli kapta, gıda/içeceklerden kesinlikle ayrı (tatlımsı tadı nedeniyle yanlışlıkla içilme riski!).',
                'uyumsuz' => 'Kuvvetli oksitleyiciler, kuvvetli asitler',
                'maruziyet' => 'TWA 20 ppm (52 mg/m³) · STEL 40 ppm (104 mg/m³)',
                'kkd' => 'El: Nitril eldiven; Göz: Koruyucu gözlük',
                'ilk_yardim' => "Yutma: Böbrek yetmezliği riski — acil 112 / 114 UZEM!\nDeri/Göz: Bol su.",
                'dokulme' => 'Emici ile toplayın; kanalizasyona vermeyin.',
                'kanserojenlik' => 'Sınıflandırılmamış', 'parlama_noktasi' => '111 °C', 'lel' => '3.2', 'uel' => '15.3',
                'otoyanma' => '398 °C', 'buhar_yogunlugu' => '2.1', 'nfpa' => 'S:2 Y:1 R:0',
                'yangin' => 'Alkol dirençli köpük, su sisi, CO₂, kuru toz.',
                'kaynak_notu' => 'ICSC 0270 · ASLA pet su şişesine aktarılmamalıdır!',
            ],
            [
                'ad' => 'Argon (Sıkıştırılmış Gaz)', 'en_ad' => 'Argon (Compressed)', 'gundelik' => 'TIG kaynak gazı, koruyucu gaz, Ar',
                'cas' => '7440-37-1', 'ec' => '231-147-0', 'formul' => 'Ar', 'un' => '1006', 'hal' => 'gaz',
                'sinyal' => 'Dikkat', 'ghs' => ['ghs04'],
                'h_ifadeleri' => 'H280', 'p_ifadeleri' => 'P410+P403',
                'zararlilik_sinifi' => 'Basınçlı gaz; Basit boğucu (oksijen yetersizliği)',
                'depolama' => 'Tüpler dik, zincirli, başlığı takılı, iyi havalandırılan alanda.',
                'uyumsuz' => 'İnert gaz — ancak kapalı alanda oksijenin yerini alarak sessiz boğulmaya yol açar!',
                'maruziyet' => 'Ortam O₂ ≥ %19.5 olmalıdır',
                'kkd' => 'Kapalı alanda O₂ dedektörü; Tüp taşırken çelik burunlu ayakkabı ve eldiven',
                'ilk_yardim' => "Solunum: Kurtarıcı önce kendi güvenliğini (SCBA) sağlamalı; kazazedeyi temiz havaya çıkarın, 112.",
                'dokulme' => 'Vanayı kapatın, kapalı alanı zorunlu havalandırın.',
                'kanserojenlik' => 'Yok', 'parlama_noktasi' => 'Yanıcı değil', 'lel' => '-', 'uel' => '-',
                'otoyanma' => '-', 'buhar_yogunlugu' => '1.38 (havadan ağır)', 'nfpa' => 'S:0 Y:0 R:0 SA',
                'yangin' => 'Yanmaz; ısıya maruz tüpleri suyla soğutun.',
                'kaynak_notu' => 'ICSC 0154 · Havadan ağır, kokusuzdur; çukur ve tank içlerinde ölümcül boğulma riski.',
            ],
            [
                'ad' => 'Karbondioksit (Sıkıştırılmış Gaz)', 'en_ad' => 'Carbon Dioxide', 'gundelik' => 'CO2, gazaltı kaynak gazı, MAG gazı',
                'cas' => '124-38-9', 'ec' => '204-696-9', 'formul' => 'CO2', 'un' => '1013', 'hal' => 'gaz',
                'sinyal' => 'Dikkat', 'ghs' => ['ghs04'],
                'h_ifadeleri' => 'H280', 'p_ifadeleri' => 'P410+P403',
                'zararlilik_sinifi' => 'Basınçlı gaz (sıvılaştırılmış); Boğucu',
                'depolama' => 'Tüpler dik, zincirli, <50 °C, iyi havalandırılan alanda.',
                'uyumsuz' => 'Kapalı alanlarda birikme (havadan ağır)',
                'maruziyet' => 'TWA 5000 ppm (9000 mg/m³)',
                'kkd' => 'Deri eldiven (soğuk yanığına karşı), kapalı alanda CO₂/O₂ ölçer',
                'ilk_yardim' => "Solunum: Temiz hava, nefes yoksa suni solunum, 112.",
                'dokulme' => 'Vanayı kapatın, zeminden havalandırın.',
                'kanserojenlik' => 'Yok', 'parlama_noktasi' => 'Yanıcı değil', 'lel' => '-', 'uel' => '-',
                'otoyanma' => '-', 'buhar_yogunlugu' => '1.53 (havadan ağır)', 'nfpa' => 'S:2 Y:0 R:0 SA',
                'yangin' => 'Kendisi söndürücüdür; ısınan tüpleri suyla soğutun.',
                'kaynak_notu' => 'ICSC 0021.',
            ],
            [
                'ad' => 'Azot (Sıkıştırılmış Gaz)', 'en_ad' => 'Nitrogen (Compressed)', 'gundelik' => 'nitrojen, N2',
                'cas' => '7727-37-9', 'ec' => '231-783-9', 'formul' => 'N2', 'un' => '1066', 'hal' => 'gaz',
                'sinyal' => 'Dikkat', 'ghs' => ['ghs04'],
                'h_ifadeleri' => 'H280', 'p_ifadeleri' => 'P410+P403',
                'zararlilik_sinifi' => 'Basınçlı gaz; Basit boğucu',
                'depolama' => 'Tüpler dik, zincirli, iyi havalandırılan yerde.',
                'uyumsuz' => 'Kapalı alanda oksijen eksilmesi riski',
                'maruziyet' => 'Ortam O₂ ≥ %19.5',
                'kkd' => 'Kapalı alanda O₂ dedektörü, iş eldiveni, çelik burunlu ayakkabı',
                'ilk_yardim' => "Solunum: Temiz hava, 112.",
                'dokulme' => 'Vanayı kapatın, havalandırın.',
                'kanserojenlik' => 'Yok', 'parlama_noktasi' => 'Yanıcı değil', 'lel' => '-', 'uel' => '-',
                'otoyanma' => '-', 'buhar_yogunlugu' => '0.97', 'nfpa' => 'S:0 Y:0 R:0 SA',
                'yangin' => 'Yanmaz; ısınan tüpleri suyla soğutun.',
                'kaynak_notu' => 'ICSC 1198.',
            ],
            [
                'ad' => 'Poliüretan Köpük (MDI Aerosol)', 'en_ad' => 'Polyurethane Foam (MDI)', 'gundelik' => 'PU köpük, montaj köpüğü, izosiyanat',
                'cas' => '9016-87-9', 'ec' => '618-498-9', 'formul' => 'MDI Karışımı', 'un' => '1950', 'hal' => 'aerosol',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs02', 'ghs07', 'ghs08'],
                'h_ifadeleri' => 'H222, H229, H315, H317, H319, H332, H334, H335, H351, H373', 'p_ifadeleri' => 'P210, P251, P260, P280, P304+P340, P342+P311',
                'zararlilik_sinifi' => 'Çok kolay alevlenir aerosol Kat. 1; Solunum hassaslaştırma Kat. 1 (mesleki astım!); Kanserojen Kat. 2',
                'depolama' => 'Serin (<25 °C), güneş ışığından uzak, dik konumda; ateşten uzak.',
                'uyumsuz' => 'Su/nem (kürleşir, CO₂ basıncı oluşturur), alkoller, aminler, ısı >50 °C',
                'maruziyet' => 'MDI TWA 0.005 ppm (0.05 mg/m³) — 24.08.2023 AB/KKDİK diizosiyanat eğitimi!',
                'kkd' => 'Solunum: A2P2 maske (kapalı alanda); El: Nitril eldiven; Göz: Koruyucu gözlük',
                'ilk_yardim' => "Solunum: Temiz hava, astım belirtisinde acil 112.\nGöz: 15 dk su.",
                'dokulme' => 'Kürleşmesini bekleyip mekanik olarak kazıyıp tehlikeli atığa atın.',
                'kanserojenlik' => 'Kanserojen Kat. 2 (H351)', 'parlama_noktasi' => 'Aerosol (itici gaz)', 'lel' => '1.5', 'uel' => '11.0',
                'otoyanma' => '> 200 °C', 'buhar_yogunlugu' => '> 1', 'nfpa' => 'S:2 Y:4 R:1',
                'yangin' => 'CO₂, kuru kimyevi toz, köpük; ısınan kutular patlar.',
                'kaynak_notu' => 'Diizosiyanat (MDI) içerir — solunum hassaslaşması (mesleki astım) riski.',
            ],
            [
                'ad' => 'Fren ve Balata Temizleyici Sprey', 'en_ad' => 'Brake Cleaner Aerosol', 'gundelik' => 'balata spreyi, yağ çözücü sprey, heptan',
                'cas' => '64742-49-0', 'ec' => '265-151-9', 'formul' => 'Hidrokarbon + İtici', 'un' => '1950', 'hal' => 'aerosol',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs02', 'ghs07', 'ghs09'],
                'h_ifadeleri' => 'H222, H229, H315, H336, H411', 'p_ifadeleri' => 'P210, P211, P251, P273, P280',
                'zararlilik_sinifi' => 'Çok kolay alevlenir aerosol Kat. 1; Cilt tahrişi Kat. 2; BHOT Tek Mrz. Kat. 3; Sucul kronik Kat. 2',
                'depolama' => 'Serin (<50 °C), güneşten ve kaynak/taşlama kıvılcımlarından uzak.',
                'uyumsuz' => 'Açık alev, sıcak motor/egzoz yüzeyi, oksitleyiciler',
                'maruziyet' => 'İyi havalandırma zorunlu',
                'kkd' => 'El: Nitril eldiven; Göz: Koruyucu gözlük; Kapalı alanda A2 maske',
                'ilk_yardim' => "Solunum: Temiz hava.\nGöz: 15 dk su.",
                'dokulme' => 'Ateş kaynaklarını kesin, emici pedle toplayın.',
                'kanserojenlik' => 'n-Hekzan içeriği GBF’den kontrol edilmeli', 'parlama_noktasi' => '< 0 °C', 'lel' => '1.0', 'uel' => '8.5',
                'otoyanma' => '> 200 °C', 'buhar_yogunlugu' => '> 2', 'nfpa' => 'S:1 Y:4 R:0',
                'yangin' => 'CO₂, kuru toz, köpük.',
                'kaynak_notu' => 'Sıcak yüzeye veya kıvılcım yakınında ASLA sıkılmamalıdır.',
            ],
            [
                'ad' => 'Hidrolik Yağ / Makine Yağı', 'en_ad' => 'Hydraulic / Lubricating Oil', 'gundelik' => 'hidrolik yağ, motor yağı, gres, şanzıman yağı',
                'cas' => '64742-54-7', 'ec' => '265-157-1', 'formul' => 'Mineral Yağ', 'un' => '-', 'hal' => 'sivi',
                'sinyal' => 'Dikkat', 'ghs' => ['ghs08', 'ghs09'],
                'h_ifadeleri' => 'H304, H412', 'p_ifadeleri' => 'P273, P280, P301+P310, P331',
                'zararlilik_sinifi' => 'Aspirasyon Kat. 1 (düşük viskozitede); Sucul kronik Kat. 3',
                'depolama' => 'Varil/bidonlar taşma tavası (ikincil muhafaza) üzerinde, kapalı ve etiketli.',
                'uyumsuz' => 'Kuvvetli oksitleyiciler, yüksek ısı',
                'maruziyet' => 'Yağ sisi TWA 5 mg/m³ (ACGIH)',
                'kkd' => 'El: Nitril yağ eldiveni; Göz: Koruyucu gözlük (basınçlı hatlarda yüz siperi)',
                'ilk_yardim' => "Deri: Sabunlu su (yüksek basınçlı yağ enjeksiyonu ACİL CERRAHİ durumdur!).\nYutma: Kusturmayın.",
                'dokulme' => 'Yağ emici ped/granül ile toplayın; kayma tehlikesi işareti koyun; atık yağ olarak bertaraf edin.',
                'kanserojenlik' => 'DMSO ekstrakt <%3 ise kanserojen değil (kullanılmış motor yağı kanserojendir!)', 'parlama_noktasi' => '> 180 °C', 'lel' => '0.6', 'uel' => '6.5',
                'otoyanma' => '> 300 °C', 'buhar_yogunlugu' => '> 5', 'nfpa' => 'S:1 Y:1 R:0',
                'yangin' => 'Köpük, kuru kimyevi toz, CO₂, su sisi (su jeti kullanmayın).',
                'kaynak_notu' => 'Atık yağlar Atık Yağların Yönetimi Yönetmeliği kapsamında lisanslı firmaya verilir.',
            ],
            [
                'ad' => 'Sönmemiş / Sönmüş Kireç (Kalsiyum Hidroksit)', 'en_ad' => 'Calcium Hydroxide (Slaked Lime)', 'gundelik' => 'kireç, sönmüş kireç, Ca(OH)2',
                'cas' => '1305-62-0', 'ec' => '215-137-3', 'formul' => 'Ca(OH)2', 'un' => '-', 'hal' => 'toz',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs05', 'ghs07'],
                'h_ifadeleri' => 'H315, H318, H335', 'p_ifadeleri' => 'P261, P280, P305+P351+P338, P310',
                'zararlilik_sinifi' => 'Ciddi göz hasarı Kat. 1; Cilt/solunum tahrişi',
                'depolama' => 'Kuru, nemden uzak kapalı torbalarda.',
                'uyumsuz' => 'Kuvvetli asitler, maleik anhidrit, nitro bileşikleri',
                'maruziyet' => 'TWA 1 mg/m³ (solunabilir) · STEL 4 mg/m³',
                'kkd' => 'Solunum: FFP2 toz maskesi; El: Nitril eldiven; Göz: Kapalı toz gözlüğü',
                'ilk_yardim' => "Göz: En az 20 dk bol suyla yıkayın, acil göz hekimi.\nDeri: Kuru fırçalayıp bol suyla yıkayın.",
                'dokulme' => 'Toz kaldırmadan vakumlayarak kuru toplayın.',
                'kanserojenlik' => 'Sınıflandırılmamış', 'parlama_noktasi' => 'Yanıcı değil', 'lel' => '-', 'uel' => '-',
                'otoyanma' => '-', 'buhar_yogunlugu' => '-', 'nfpa' => 'S:3 Y:0 R:0',
                'yangin' => 'Yanmaz.',
                'kaynak_notu' => 'ICSC 0408 (ILO/WHO).',
            ],
            [
                'ad' => 'Formaldehit (%37 Çözelti)', 'en_ad' => 'Formaldehyde Solution 37%', 'gundelik' => 'formalin, metanal',
                'cas' => '50-00-0', 'ec' => '200-001-8', 'formul' => 'HCHO', 'un' => '1198', 'hal' => 'sivi',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs05', 'ghs06', 'ghs08'],
                'h_ifadeleri' => 'H301, H311, H314, H317, H331, H341, H350', 'p_ifadeleri' => 'P201, P260, P280, P305+P351+P338, P308+P313',
                'zararlilik_sinifi' => 'Kanserojen Kat. 1B; Mutajen Kat. 2; Akut toks. Kat. 3; Cilt aşındırma Kat. 1B',
                'depolama' => '15-25 °C (soğukta polimerize olur), kilitli toksik dolapta, iyi havalandırmalı.',
                'uyumsuz' => 'Kuvvetli oksitleyiciler, asitler, bazlar, fenol, üre',
                'maruziyet' => 'TWA 0.3 ppm (0.37 mg/m³) · STEL 0.6 ppm (0.74 mg/m³)',
                'kkd' => 'Solunum: B2-P3 / Formaldehit özel filtresi; El: Butil/nitril eldiven; Göz: Kapalı gözlük + yüz siperi',
                'ilk_yardim' => "Solunum: Temiz hava, tıbbi yardım.\nDeri/Göz: 20 dk bol su.\nYutma: Kusturmayın, 112.",
                'dokulme' => 'Solunum korumasıyla emici ile toplayıp sızdırmaz kaba alın.',
                'kanserojenlik' => 'Kanserojen Kat. 1B (H350) · IARC Grup 1', 'parlama_noktasi' => '60 °C', 'lel' => '7.0', 'uel' => '73.0',
                'otoyanma' => '424 °C', 'buhar_yogunlugu' => '1.08', 'nfpa' => 'S:3 Y:2 R:0',
                'yangin' => 'Alkol dirençli köpük, CO₂, kuru toz, su sisi.',
                'kaynak_notu' => 'ICSC 0695 · CMR (Kanserojen) madde — ikame önceliği ve özel sağlık gözetimi gerektirir.',
            ],
            [
                'ad' => 'Benzen', 'en_ad' => 'Benzene', 'gundelik' => 'benzol, C6H6',
                'cas' => '71-43-2', 'ec' => '200-753-7', 'formul' => 'C6H6', 'un' => '1114', 'hal' => 'sivi',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs02', 'ghs07', 'ghs08'],
                'h_ifadeleri' => 'H225, H304, H315, H319, H340, H350, H372', 'p_ifadeleri' => 'P201, P210, P280, P301+P310, P308+P313, P331',
                'zararlilik_sinifi' => 'Alevlenir sıvı Kat. 2; Kanserojen Kat. 1A; Mutajen Kat. 1B; BHOT Tekrarlı Kat. 1',
                'depolama' => 'Kapalı sistemde, kilitli ATEX yanıcı/CMR dolabında.',
                'uyumsuz' => 'Kuvvetli oksitleyiciler, halojenler, nitrik asit',
                'maruziyet' => 'TWA 1 ppm (3.25 mg/m³) — Kanserojen/Mutajen Yön. Ek-3 · Deri',
                'kkd' => 'Solunum: Kapalı sistem / SCBA; El: Viton eldiven; Göz: Kimyasal gözlük',
                'ilk_yardim' => "Solunum: Temiz hava, acil tıbbi destek.\nYutma: Kusturmayın, 112.",
                'dokulme' => 'Alanı boşaltın, ateşleme kaynaklarını kesin, SCBA ile inert emici kullanarak toplayın.',
                'kanserojenlik' => 'Kanserojen Kat. 1A (H350) · IARC Grup 1 (Lösemi)', 'parlama_noktasi' => '-11 °C', 'lel' => '1.2', 'uel' => '7.8',
                'otoyanma' => '498 °C', 'buhar_yogunlugu' => '2.8', 'nfpa' => 'S:2 Y:3 R:0',
                'yangin' => 'Köpük, CO₂, kuru toz.',
                'kaynak_notu' => 'ICSC 0015 · Kesin kanserojen (Grup 1) — mümkünse derhal daha güvenli ikame madde kullanılmalıdır.',
            ],
            [
                'ad' => 'Asetik Asit (Glasiyal >%90)', 'en_ad' => 'Acetic Acid (Glacial)', 'gundelik' => 'sirke ruhu, etanoik asit, CH3COOH',
                'cas' => '64-19-7', 'ec' => '200-580-7', 'formul' => 'CH3COOH', 'un' => '2789', 'hal' => 'sivi',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs02', 'ghs05'],
                'h_ifadeleri' => 'H226, H314', 'p_ifadeleri' => 'P210, P280, P305+P351+P338, P310',
                'zararlilik_sinifi' => 'Alevlenir sıvı Kat. 3; Cilt aşındırma Kat. 1A',
                'depolama' => '>17 °C (donmaması için), asit dolabında ve kıvılcımdan uzak.',
                'uyumsuz' => 'Kuvvetli oksitleyiciler, kromik asit, nitrik asit, bazlar, peroksitler',
                'maruziyet' => 'TWA 10 ppm (25 mg/m³) · STEL 20 ppm (50 mg/m³)',
                'kkd' => 'Solunum: E tipi filtre; El: Butil/neopren eldiven; Göz: Kimyasal gözlük + yüz siperi',
                'ilk_yardim' => "Deri/Göz: 20 dk bol suyla yıkayın.\nYutma: Kusturmayın, 112.",
                'dokulme' => 'Ateşleme kaynaklarını kesin, soda külüyle nötralize edip emiciyle toplayın.',
                'kanserojenlik' => 'Sınıflandırılmamış', 'parlama_noktasi' => '39 °C', 'lel' => '4.0', 'uel' => '19.9',
                'otoyanma' => '463 °C', 'buhar_yogunlugu' => '2.1', 'nfpa' => 'S:3 Y:2 R:0',
                'yangin' => 'Alkol dirençli köpük, CO₂, kuru toz, su sisi.',
                'kaynak_notu' => 'ICSC 0363 (ILO/WHO).',
            ],
            [
                'ad' => 'Metal İşleme Kesme Yağı (Bor Yağı)', 'en_ad' => 'Metalworking Cutting Fluid', 'gundelik' => 'bor yağı, kesme sıvısı, CNC soğutma sıvısı',
                'cas' => '', 'ec' => '', 'formul' => 'Emülsiyon Karışımı', 'un' => '-', 'hal' => 'sivi',
                'sinyal' => 'Dikkat', 'ghs' => ['ghs07'],
                'h_ifadeleri' => 'H315, H317, H319', 'p_ifadeleri' => 'P280, P302+P352, P305+P351+P338',
                'zararlilik_sinifi' => 'Cilt/göz tahrişi Kat. 2; Cilt hassaslaştırma Kat. 1',
                'depolama' => '5-35 °C arası, kapalı varilde, taşma tavası üzerinde.',
                'uyumsuz' => 'Kuvvetli oksitleyiciler, asitler',
                'maruziyet' => 'Yağ buharı / sisi TWA 5 mg/m³ (CNC sis aspiratörü önerilir)',
                'kkd' => 'El: Nitril eldiven; Göz: Koruyucu gözlük; Cilt koruyucu bariyer krem',
                'ilk_yardim' => "Deri: Sabunlu su.\nGöz: 15 dk bol su.",
                'dokulme' => 'Yağ emici ped ile toplayın; kayma riskine karşı zemini temizleyin; tehlikeli atık (12 01 09*).',
                'kanserojenlik' => 'Nitrit + amin karışımı nitrozamin oluşturabilir — biyosit/pH düzenli izlenmeli', 'parlama_noktasi' => '> 150 °C', 'lel' => '-', 'uel' => '-',
                'otoyanma' => '-', 'buhar_yogunlugu' => '-', 'nfpa' => 'S:1 Y:1 R:0',
                'yangin' => 'Köpük, kuru toz, CO₂.',
                'kaynak_notu' => 'Dermatit ve bakteriyel üreme riskine karşı düzenli pH/bakteri kontrolü yapılmalıdır.',
            ],
            [
                'ad' => 'Silikon Mastik (Asetoksi)', 'en_ad' => 'Silicone Sealant (Acetoxy)', 'gundelik' => 'silikon, mastik, derz dolgusu',
                'cas' => '', 'ec' => '', 'formul' => 'Polisiloksan Karışım', 'un' => '-', 'hal' => 'macun',
                'sinyal' => 'Dikkat', 'ghs' => ['ghs07'],
                'h_ifadeleri' => 'H315, H319', 'p_ifadeleri' => 'P261, P280, P305+P351+P338',
                'zararlilik_sinifi' => 'Göz/cilt tahrişi (kürleşirken asetik asit buharı çıkarır)',
                'depolama' => 'Serin, kuru yerde, kapalı kartuşta.',
                'uyumsuz' => 'Kuvvetli oksitleyiciler, nem (erken kürleşme)',
                'maruziyet' => 'Kürleşme sırasında iyi havalandırma (asetik asit buharı)',
                'kkd' => 'El: Nitril eldiven; Göz: Koruyucu gözlük',
                'ilk_yardim' => "Göz: 15 dk bol su.\nDeri: Kağıt havluyla silip sabunlu suyla yıkayın.",
                'dokulme' => 'Kürleşmesini bekleyip mekanik kazıyarak atığa alın.',
                'kanserojenlik' => 'Sınıflandırılmamış', 'parlama_noktasi' => '> 100 °C', 'lel' => '-', 'uel' => '-',
                'otoyanma' => '-', 'buhar_yogunlugu' => '-', 'nfpa' => 'S:1 Y:1 R:0',
                'yangin' => 'CO₂, kuru toz, köpük.',
                'kaynak_notu' => 'İnşaat ve montaj işlerinde yaygın; kapalı alanlarda havalandırma sağlanmalıdır.',
            ],
            [
                'ad' => 'Pas Sökücü / Yağlayıcı Sprey (WD-40 tipi)', 'en_ad' => 'Penetrating Oil / Rust Remover Aerosol', 'gundelik' => 'pas sökücü, WD40, yağlayıcı sprey',
                'cas' => '64742-47-8', 'ec' => '265-149-8', 'formul' => 'Hidrokarbon + CO2', 'un' => '1950', 'hal' => 'aerosol',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs02', 'ghs07'],
                'h_ifadeleri' => 'H222, H229, H336, EUH066', 'p_ifadeleri' => 'P210, P211, P251, P280',
                'zararlilik_sinifi' => 'Çok kolay alevlenir aerosol Kat. 1; BHOT Tek Mrz. Kat. 3',
                'depolama' => 'Serin (<50 °C), güneş ve ateş kaynaklarından uzak.',
                'uyumsuz' => 'Açık alev, sıcak yüzeyler, oksitleyiciler',
                'maruziyet' => 'İyi havalandırma',
                'kkd' => 'El: Nitril eldiven; Göz: Koruyucu gözlük',
                'ilk_yardim' => "Göz: 15 dk su.\nSolunum: Temiz hava.",
                'dokulme' => 'Emici pedle toplayın.',
                'kanserojenlik' => 'Sınıflandırılmamış', 'parlama_noktasi' => '47 °C (sıvı) / Aerosol', 'lel' => '0.6', 'uel' => '8.0',
                'otoyanma' => '> 200 °C', 'buhar_yogunlugu' => '> 1', 'nfpa' => 'S:1 Y:4 R:0',
                'yangin' => 'CO₂, kuru toz, köpük.',
                'kaynak_notu' => 'Basınçlı aerosol kutusu delinmemeli ve yakılmamalıdır.',
            ],
            [
                'ad' => 'Nikotin Sülfat', 'en_ad' => 'Nicotine Sulfate', 'gundelik' => 'nikotin sülfat, insektisit',
                'cas' => '65-30-5', 'ec' => '200-606-7', 'formul' => 'C20H28N4.H2SO4', 'un' => '1658', 'hal' => 'kati',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs06', 'ghs09'],
                'h_ifadeleri' => 'H300, H310, H330, H411', 'p_ifadeleri' => 'P260, P273, P280, P301+P310, P302+P352',
                'zararlilik_sinifi' => 'Akut toksisite (oral/dermal/solunum) Kat. 1-2; Sucul kronik Kat. 2',
                'depolama' => 'Kilitli zehir/toksik madde dolabında, gıda ve yemlerden kesinlikle ayrı, karanlık ve serin yerde.',
                'uyumsuz' => 'Kuvvetli oksitleyiciler, kuvvetli asitler, bazlar',
                'maruziyet' => 'Nikotin için TWA 0.5 mg/m³ · Deri işareti (cilt teması ölümcül!)',
                'kkd' => 'Solunum: P3 + A filtre / SCBA; El: Butil/nitril çift kat eldiven; Göz: Kapalı gözlük; Kimyasal tulum',
                'ilk_yardim' => "ACİL ZEHİRLENME! Deri temasını derhal bol suyla yıkayın, kirli giysiyi çıkarın, 112 ve 114 UZEM'i arayın.",
                'dokulme' => 'Toz kaldırmadan tam KKD ile emici/vakumla toplayıp kapalı tehlikeli atık kabına alın.',
                'kanserojenlik' => 'Sınıflandırılmamış', 'parlama_noktasi' => 'Yanıcı (yüksek sıcaklıkta toksik NOx/SOx)', 'lel' => '-', 'uel' => '-',
                'otoyanma' => '-', 'buhar_yogunlugu' => '-', 'nfpa' => 'S:4 Y:1 R:0',
                'yangin' => 'Su sisi, köpük, kuru toz; SCBA zorunlu.',
                'kaynak_notu' => 'ICSC 0520 (ILO/WHO) · Deriden hızla emilerek ölümcül zehirlenmeye yol açar.',
            ],
            [
                'ad' => 'Klor Gazı', 'en_ad' => 'Chlorine', 'gundelik' => 'klor tüpü, dezenfeksiyon kloru, Cl2',
                'cas' => '7782-50-5', 'ec' => '231-959-5', 'formul' => 'Cl2', 'un' => '1017', 'hal' => 'gaz',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs03', 'ghs04', 'ghs05', 'ghs06', 'ghs09'],
                'h_ifadeleri' => 'H270, H280, H315, H319, H330, H335, H400', 'p_ifadeleri' => 'P220, P260, P273, P280, P304+P340, P310',
                'zararlilik_sinifi' => 'Oksitleyici gaz Kat. 1; Akut toks. (solunum) Kat. 2; Sucul akut Kat. 1',
                'depolama' => 'Özel klor odasında, gaz dedektörü ve nötralizasyon (scrubber) sistemli, dik ve sabit.',
                'uyumsuz' => 'Amonyak, hidrojen, hidrokarbonlar, asetilen, yanıcı maddeler, nem (HCl oluşturur)',
                'maruziyet' => 'STEL 0.5 ppm (1.5 mg/m³)',
                'kkd' => 'Acil müdahalede SCBA + gaz geçirmez kimyasal tulum zorunlu',
                'ilk_yardim' => "Solunum: Temiz hava, 24 saat akciğer ödemi gözlemi, acil 112.",
                'dokulme' => 'Klor alarmını çalın, rüzgar üstüne tahliye edin; yalnızca SCBA’lı acil ekip müdahale edebilir.',
                'kanserojenlik' => 'Sınıflandırılmamış', 'parlama_noktasi' => 'Yanıcı değil (güçlü oksitleyici)', 'lel' => '-', 'uel' => '-',
                'otoyanma' => '-', 'buhar_yogunlugu' => '2.5 (havadan ağır)', 'nfpa' => 'S:4 Y:0 R:0 OX',
                'yangin' => 'Su sisi ile sızıntı olmayan tüpleri soğutun; sızıntıya doğrudan su sıkmayın.',
                'kaynak_notu' => 'ICSC 0126 · BEKRA / Büyük Endüstriyel Kazalar kapsamında eşik miktar takibi gerektirir.',
            ],
            [
                'ad' => 'Ağır Yağ Çözücü (Alkali Deterjan)', 'en_ad' => 'Alkaline Heavy Degreaser', 'gundelik' => 'yağ çözücü, mutfak/zemin yağ sökücü, alkali temizleyici',
                'cas' => '', 'ec' => '', 'formul' => 'NaOH/KOH + Yüzey Aktif', 'un' => '1760', 'hal' => 'sivi',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs05'],
                'h_ifadeleri' => 'H290, H314', 'p_ifadeleri' => 'P280, P303+P361+P353, P305+P351+P338, P310',
                'zararlilik_sinifi' => 'Cilt aşındırma Kat. 1B; Ciddi göz hasarı Kat. 1',
                'depolama' => 'Orijinal kilitli kapaklı bidonda, asitli temizleyicilerden ayrı.',
                'uyumsuz' => 'Asitli temizleyiciler (kireç çözücü, tuz ruhu), alüminyum yüzeyler',
                'maruziyet' => 'Bileşime göre (genellikle NaOH/KOH)',
                'kkd' => 'El: Nitril/PVC kimyasal eldiven; Göz: Koruyucu gözlük; Püskürtmede maske',
                'ilk_yardim' => "Göz/Deri: 15-20 dk bol su.\nYutma: Kusturmayın, 114 UZEM.",
                'dokulme' => 'Bol suyla seyreltip emici ile toplayın; kaygan zemini işaretleyin.',
                'kanserojenlik' => 'Sınıflandırılmamış', 'parlama_noktasi' => 'Yanıcı değil', 'lel' => '-', 'uel' => '-',
                'otoyanma' => '-', 'buhar_yogunlugu' => '-', 'nfpa' => 'S:3 Y:0 R:0',
                'yangin' => 'Yanmaz.',
                'kaynak_notu' => 'Kesin oranlar için ürün GBF’si esas alınmalıdır.',
            ],
            [
                'ad' => 'Kireç Çözücü (Asidik Temizleyici)', 'en_ad' => 'Acidic Descaler', 'gundelik' => 'kireç çözücü, porçöz tipi, nitrik/fosforik temizleyici',
                'cas' => '', 'ec' => '', 'formul' => 'Asit Karışımı', 'un' => '3264', 'hal' => 'sivi',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs05', 'ghs07'],
                'h_ifadeleri' => 'H290, H314, H335', 'p_ifadeleri' => 'P260, P280, P305+P351+P338, P310',
                'zararlilik_sinifi' => 'Cilt aşındırma Kat. 1B; Solunum yolu tahrişi',
                'depolama' => 'Asit rafında, çamaşır suyundan KESİNLİKLE ayrı!',
                'uyumsuz' => 'Çamaşır suyu / hipoklorit (zehirli klor gazı!), alkali yağ çözücüler',
                'maruziyet' => 'Kapalı banyo/WC alanlarında havalandırma zorunlu',
                'kkd' => 'El: Nitril eldiven; Göz: Koruyucu gözlük; Kapalı alanda E tipi maske',
                'ilk_yardim' => "Solunum: Temiz hava.\nGöz/Deri: 15 dk bol su.",
                'dokulme' => 'Bol suyla seyreltin veya soda külüyle nötralize edin.',
                'kanserojenlik' => 'Sınıflandırılmamış', 'parlama_noktasi' => 'Yanıcı değil', 'lel' => '-', 'uel' => '-',
                'otoyanma' => '-', 'buhar_yogunlugu' => '-', 'nfpa' => 'S:3 Y:0 R:0',
                'yangin' => 'Yanmaz.',
                'kaynak_notu' => 'Temizlik personeline asit + çamaşır suyu karıştırmama eğitimi verilmelidir.',
            ],
            [
                'ad' => 'Etil Asetat', 'en_ad' => 'Ethyl Acetate', 'gundelik' => 'etil asetat, matbaa/ambalaj solventi',
                'cas' => '141-78-6', 'ec' => '205-500-4', 'formul' => 'C4H8O2', 'un' => '1173', 'hal' => 'sivi',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs02', 'ghs07'],
                'h_ifadeleri' => 'H225, H319, H336, EUH066', 'p_ifadeleri' => 'P210, P240, P280, P305+P351+P338',
                'zararlilik_sinifi' => 'Alevlenir sıvı Kat. 2; Göz tahrişi Kat. 2; BHOT Tek Mrz. Kat. 3',
                'depolama' => 'Topraklı yanıcı sıvı dolabında, ısı ve kıvılcımdan uzak.',
                'uyumsuz' => 'Kuvvetli oksitleyiciler, kuvvetli asitler ve bazlar',
                'maruziyet' => 'TWA 200 ppm (734 mg/m³) · STEL 400 ppm (1468 mg/m³)',
                'kkd' => 'Solunum: A2 organik buhar maskesi; El: Butil eldiven; Göz: Kimyasal gözlük',
                'ilk_yardim' => "Solunum: Temiz hava.\nGöz: 15 dk bol su.",
                'dokulme' => 'Ateşleme kaynaklarını kesin, inert emici ile toplayın.',
                'kanserojenlik' => 'Sınıflandırılmamış', 'parlama_noktasi' => '-4 °C', 'lel' => '2.0', 'uel' => '11.5',
                'otoyanma' => '427 °C', 'buhar_yogunlugu' => '3.0', 'nfpa' => 'S:1 Y:3 R:0',
                'yangin' => 'Alkol dirençli köpük, CO₂, kuru toz.',
                'kaynak_notu' => 'ICSC 0367 (ILO/WHO).',
            ],
            [
                'ad' => 'Metil Etil Keton (MEK)', 'en_ad' => 'Methyl Ethyl Ketone (Butanone)', 'gundelik' => 'MEK, bütanon, yapıştırıcı solventi',
                'cas' => '78-93-3', 'ec' => '201-159-0', 'formul' => 'C4H8O', 'un' => '1193', 'hal' => 'sivi',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs02', 'ghs07'],
                'h_ifadeleri' => 'H225, H319, H336, EUH066', 'p_ifadeleri' => 'P210, P240, P280, P305+P351+P338',
                'zararlilik_sinifi' => 'Alevlenir sıvı Kat. 2; Göz tahrişi Kat. 2; BHOT Tek Mrz. Kat. 3',
                'depolama' => 'Topraklı yanıcı sıvı dolabında, serin ve havalandırmalı.',
                'uyumsuz' => 'Kuvvetli oksitleyiciler, kuvvetli asitler, aminler, hidrojen peroksit',
                'maruziyet' => 'TWA 200 ppm (600 mg/m³) · STEL 300 ppm (900 mg/m³)',
                'kkd' => 'Solunum: A2 organik buhar maskesi; El: Butil eldiven; Göz: Kimyasal gözlük',
                'ilk_yardim' => "Solunum: Temiz hava.\nGöz: 15 dk su.",
                'dokulme' => 'Kıvılcım kaynaklarını kesin, inert emici ile toplayın.',
                'kanserojenlik' => 'Sınıflandırılmamış', 'parlama_noktasi' => '-9 °C', 'lel' => '1.8', 'uel' => '11.5',
                'otoyanma' => '404 °C', 'buhar_yogunlugu' => '2.5', 'nfpa' => 'S:1 Y:3 R:0',
                'yangin' => 'Alkol dirençli köpük, CO₂, kuru toz.',
                'kaynak_notu' => 'ICSC 0179 (ILO/WHO).',
            ],
            [
                'ad' => 'Stiren (Monomer)', 'en_ad' => 'Styrene', 'gundelik' => 'stiren, polyester reçine solventi',
                'cas' => '100-42-5', 'ec' => '202-851-5', 'formul' => 'C8H8', 'un' => '2055', 'hal' => 'sivi',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs02', 'ghs07', 'ghs08'],
                'h_ifadeleri' => 'H226, H304, H315, H319, H332, H335, H361d, H372', 'p_ifadeleri' => 'P210, P260, P280, P308+P313',
                'zararlilik_sinifi' => 'Alevlenir sıvı Kat. 3; Üreme toks. Kat. 2; BHOT Tekrarlı Kat. 1 (işitme organı)',
                'depolama' => 'İnhibitörlü, <25 °C serin ve karanlık yerde, yanıcı dolapta (ısıda polimerize olur!).',
                'uyumsuz' => 'Peroksitler (MEKP), oksitleyiciler, kuvvetli asitler, bakır',
                'maruziyet' => 'TWA 20 ppm · STEL 40 ppm (ACGIH — ototoksik!)',
                'kkd' => 'Solunum: A2 organik buhar maskesi; El: Viton/PVA eldiven; Göz: Kimyasal gözlük',
                'ilk_yardim' => "Solunum: Temiz hava.\nYutma: Kusturmayın, 112.",
                'dokulme' => 'Ateşleme kaynaklarını kesin, inert emici ile toplayın.',
                'kanserojenlik' => 'IARC Grup 2A (Muhtemel kanserojen)', 'parlama_noktasi' => '31 °C', 'lel' => '0.9', 'uel' => '6.8',
                'otoyanma' => '490 °C', 'buhar_yogunlugu' => '3.6', 'nfpa' => 'S:2 Y:3 R:2',
                'yangin' => 'Köpük, CO₂, kuru toz; kapları suyla soğutun (polimerizasyon riski).',
                'kaynak_notu' => 'ICSC 0073 · İşitme kaybını (ototoksisite) hızlandırır; gürültülü ortamlarda özel takip.',
            ],
            [
                'ad' => 'MEKP (Metil Etil Keton Peroksit)', 'en_ad' => 'Methyl Ethyl Ketone Peroxide', 'gundelik' => 'polyester sertleştirici, katalizör, organik peroksit',
                'cas' => '1338-23-4', 'ec' => '215-661-2', 'formul' => 'C8H18O6', 'un' => '3105', 'hal' => 'sivi',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs02', 'ghs05', 'ghs07'],
                'h_ifadeleri' => 'H242, H302, H314, H332', 'p_ifadeleri' => 'P210, P220, P234, P280, P305+P351+P338, P310',
                'zararlilik_sinifi' => 'Organik peroksit Tip D (ısıtılırsa yanar/patlar); Cilt aşındırma Kat. 1B',
                'depolama' => 'Serin (<25 °C), güneşten uzak, yalnızca organik peroksit dolabında; Hızlandırıcıdan (Kobalt!) KESİNLİKLE ayrı!',
                'uyumsuz' => 'Kobalt hızlandırıcı (patlayıcı tepkime!), aminler, kuvvetli asit/bazlar, metaller, ısı',
                'maruziyet' => 'Tavan 0.2 ppm (1.5 mg/m³)',
                'kkd' => 'El: Butil/neopren eldiven; Göz: Kapalı kimyasal gözlük + yüz siperi (gözde körlük riski!)',
                'ilk_yardim' => "Göz: DERHAL 20 dk bol su + acil göz hekimi!\nDeri: Bol su.",
                'dokulme' => 'İnert ıslak vermikülit ile seyreltip toplayın; organik bez/talaş KULLANMAYIN!',
                'kanserojenlik' => 'Sınıflandırılmamış', 'parlama_noktasi' => '> 60 °C (SADT ~60 °C)', 'lel' => '-', 'uel' => '-',
                'otoyanma' => 'SADT ~60 °C', 'buhar_yogunlugu' => '-', 'nfpa' => 'S:3 Y:2 R:3 OX',
                'yangin' => 'Bol su sisi, köpük, kuru toz (kaplar şiddetle patlayabilir).',
                'kaynak_notu' => 'Kobalt hızlandırıcı ile doğrudan temas ederse ANİDEN PATLAR!',
            ],
            [
                'ad' => 'Trikloroetilen', 'en_ad' => 'Trichloroethylene', 'gundelik' => 'triklor, metal yağ alma solventi, TCE',
                'cas' => '79-01-6', 'ec' => '201-167-4', 'formul' => 'C2HCl3', 'un' => '1710', 'hal' => 'sivi',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs07', 'ghs08'],
                'h_ifadeleri' => 'H315, H319, H336, H341, H350, H412', 'p_ifadeleri' => 'P201, P260, P280, P308+P313',
                'zararlilik_sinifi' => 'Kanserojen Kat. 1B; Mutajen Kat. 2; BHOT Tek Mrz. Kat. 3',
                'depolama' => 'Kapalı sistemde, kilitli CMR dolabında, ısı ve UV ışıktan uzak.',
                'uyumsuz' => 'Kuvvetli bazlar (patlayıcı dikloroasetilen!), alüminyum tozu, açık alev/kaynak (fosgen gazı!)',
                'maruziyet' => 'TWA 10 ppm (54.7 mg/m³) · STEL 30 ppm (164.1 mg/m³)',
                'kkd' => 'Solunum: A2 organik buhar filtresi; El: Viton/PVA eldiven; Göz: Kimyasal gözlük',
                'ilk_yardim' => "Solunum: Temiz hava.\nDeri/Göz: 15 dk su.",
                'dokulme' => 'Solunum korumasıyla emici ile toplayın; kaynak yapılan alanlardan uzak tutun.',
                'kanserojenlik' => 'Kanserojen Kat. 1B (H350) · IARC Grup 1', 'parlama_noktasi' => 'Yanıcı değil (yüksek enerjide tutuşabilir)', 'lel' => '8.0', 'uel' => '10.5',
                'otoyanma' => '410 °C', 'buhar_yogunlugu' => '4.5', 'nfpa' => 'S:2 Y:1 R:0',
                'yangin' => 'Su sisi, köpük, kuru toz (yangında ölümcül fosgen ve HCl gazı çıkar!).',
                'kaynak_notu' => 'ICSC 0081 · CMR madde (REACH Ek-14 izne tabi) — ikame edilmelidir.',
            ],
            [
                'ad' => 'Sodyum Bisülfit / Metabisülfit', 'en_ad' => 'Sodium Metabisulfite', 'gundelik' => 'metabisülfit, antioksidan, su arıtma kimyasalı',
                'cas' => '7681-57-4', 'ec' => '231-673-0', 'formul' => 'Na2S2O5', 'un' => '-', 'hal' => 'toz',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs05', 'ghs07'],
                'h_ifadeleri' => 'H302, H318, EUH031', 'p_ifadeleri' => 'P280, P305+P351+P338, P310',
                'zararlilik_sinifi' => 'Ciddi göz hasarı Kat. 1; Akut toks. (oral) Kat. 4; Asitle SO₂ gazı',
                'depolama' => 'Kuru, serin, kapalı kapta; asitlerden ayrı.',
                'uyumsuz' => 'Asitler (zehirli kükürt dioksit SO₂ gazı!), oksitleyiciler',
                'maruziyet' => 'TWA 5 mg/m³ (ACGIH)',
                'kkd' => 'Solunum: FFP2 toz maskesi; El: Nitril eldiven; Göz: Kapalı kimyasal gözlük',
                'ilk_yardim' => "Göz: 20 dk bol su.\nSolunum: Temiz hava (astımlılarda bronkospazm riski!).",
                'dokulme' => 'Kuru süpürün, asitlerle temas ettirmeyin.',
                'kanserojenlik' => 'IARC Grup 3', 'parlama_noktasi' => 'Yanıcı değil', 'lel' => '-', 'uel' => '-',
                'otoyanma' => '-', 'buhar_yogunlugu' => '-', 'nfpa' => 'S:2 Y:0 R:1',
                'yangin' => 'Yanmaz (ısıda SO₂ gazı çıkar).',
                'kaynak_notu' => 'ICSC 1461 · EUH031: Asitlerle temasında toksik SO₂ gazı çıkarır.',
            ],
            [
                'ad' => 'Boya Sökücü (Diklorometan / Metilen Klorür)', 'en_ad' => 'Dichloromethane (Methylene Chloride)', 'gundelik' => 'boya sökücü, metilen klorür, DCM',
                'cas' => '75-09-2', 'ec' => '200-838-9', 'formul' => 'CH2Cl2', 'un' => '1593', 'hal' => 'sivi',
                'sinyal' => 'Dikkat', 'ghs' => ['ghs07', 'ghs08'],
                'h_ifadeleri' => 'H315, H319, H336, H351', 'p_ifadeleri' => 'P201, P260, P280, P308+P313',
                'zararlilik_sinifi' => 'Kanserojen Kat. 2; Göz/cilt tahrişi; BHOT Tek Mrz. Kat. 3',
                'depolama' => 'Serin (<25 °C), koyu renkli kapta, iyi havalandırmalı yerde.',
                'uyumsuz' => 'Alkali metaller, alüminyum tozu, kuvvetli bazlar, açık alev (fosgen!)',
                'maruziyet' => 'TWA 100 ppm (353 mg/m³) · STEL 200 ppm (706 mg/m³)',
                'kkd' => 'Solunum: AX özel filtre veya temiz hava beslemeli; El: PVA/Viton; Göz: Kimyasal gözlük',
                'ilk_yardim' => "Solunum: Temiz hava (vücutta CO’ya dönüşür — karbonmonoksit zehirlenmesi riski!), 112.",
                'dokulme' => 'Kapalı alanı derhal havalandırın, inert emiciyle toplayın.',
                'kanserojenlik' => 'Kanserojen Kat. 2 (H351) · IARC Grup 2A', 'parlama_noktasi' => 'Yanıcı değil', 'lel' => '13.0', 'uel' => '23.0',
                'otoyanma' => '556 °C', 'buhar_yogunlugu' => '2.9', 'nfpa' => 'S:2 Y:1 R:0',
                'yangin' => 'Su sisi, köpük, kuru toz (yangında HCl ve fosgen çıkar!).',
                'kaynak_notu' => 'ICSC 0058 · Kapalı alanlarda ölümcül bayılma ve CO birikmesi riski.',
            ],
            [
                'ad' => 'Akü Elektroliti / Kurşun-Asit Akü', 'en_ad' => 'Battery Acid (Sulfuric Acid 30-40%)', 'gundelik' => 'akü suyu, akü asidi, forklift aküsü',
                'cas' => '7664-93-9', 'ec' => '231-639-5', 'formul' => 'H2SO4 (aq)', 'un' => '2796', 'hal' => 'sivi',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs05'],
                'h_ifadeleri' => 'H290, H314', 'p_ifadeleri' => 'P280, P305+P351+P338, P310',
                'zararlilik_sinifi' => 'Cilt aşındırma Kat. 1A; Şarj sırasında patlayıcı H₂ gazı!',
                'depolama' => 'Akü şarj odası iyi havalandırmalı (üstten tahliye!), ATEX aydınlatmalı, göz duşu mevcut.',
                'uyumsuz' => 'Kıvılcım/sigara (şarjda hidrojen gazı patlar!), bazlar, metal aletler (kısa devre!)',
                'maruziyet' => 'TWA 0.05 mg/m³ (asit sisi)',
                'kkd' => 'El: Asit dayanımlı nitril/neopren eldiven; Göz: Yüz siperi + gözlük; Asit önlüğü; İzole aletler',
                'ilk_yardim' => "Göz/Deri: Acil göz/vücut duşu en az 20 dk bol su.",
                'dokulme' => 'Soda külü ile nötralize edip emici pedle toplayın.',
                'kanserojenlik' => 'Asit sisi IARC Grup 1', 'parlama_noktasi' => 'Şarj gazı H₂: LEL %4', 'lel' => '4.0 (H2)', 'uel' => '75.0 (H2)',
                'otoyanma' => '500 °C (H2)', 'buhar_yogunlugu' => '0.07 (H2)', 'nfpa' => 'S:3 Y:0 R:2',
                'yangin' => 'CO₂ veya kuru kimyevi toz (elektrik enerjisini kesin).',
                'kaynak_notu' => 'Forklift şarj alanlarında göz duşu + hidrojen havalandırması zorunludur.',
            ],
            [
                'ad' => 'Hidrojen Gazı', 'en_ad' => 'Hydrogen', 'gundelik' => 'H2, kaynak/enerji gazı',
                'cas' => '1333-74-0', 'ec' => '215-605-7', 'formul' => 'H2', 'un' => '1049', 'hal' => 'gaz',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs02', 'ghs04'], 'h_ifadeleri' => 'H220, H280', 'p_ifadeleri' => 'P210, P377, P381, P403',
                'zararlilik_sinifi' => 'Çok kolay alevlenir gaz Kat. 1; Basınçlı gaz', 'depolama' => 'Açık havada, üstten havalandırmalı ATEX tüp kafesinde, oksijenden >6 m ayrı.',
                'uyumsuz' => 'Oksijen, klor, halojenler, oksitleyiciler', 'maruziyet' => 'Basit boğucu (O₂ ≥ %19.5)',
                'kkd' => 'Antistatik iş elbisesi ve ayakkabı, H₂ gaz dedektörü', 'ilk_yardim' => 'Temiz havaya çıkarın, 112.',
                'dokulme' => 'Tavana birikir (havadan 14 kat hafif); kıvılcım kaynaklarını kesin, üstten havalandırın.',
                'kanserojenlik' => 'Yok', 'parlama_noktasi' => 'Gaz', 'lel' => '4.0', 'uel' => '75.0', 'otoyanma' => '500 °C',
                'buhar_yogunlugu' => '0.07', 'nfpa' => 'S:0 Y:4 R:0', 'yangin' => 'Gaz kesilmeden alevi söndürmeyin (alev renksizdir!).',
                'kaynak_notu' => 'BEKRA Ek-1 (5t / 50t) ve PKD kapsamındadır.',
            ],
            [
                'ad' => 'Hidrojen Sülfür', 'en_ad' => 'Hydrogen Sulfide', 'gundelik' => 'H2S, kanalizasyon gazı, çürük yumurta gazı',
                'cas' => '7783-06-4', 'ec' => '231-977-3', 'formul' => 'H2S', 'un' => '1053', 'hal' => 'gaz',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs02', 'ghs04', 'ghs06', 'ghs09'], 'h_ifadeleri' => 'H220, H280, H330, H400', 'p_ifadeleri' => 'P210, P260, P273, P304+P340, P310',
                'zararlilik_sinifi' => 'Çok kolay alevlenir gaz Kat. 1; Akut toks. (solunum) Kat. 2; Sucul akut Kat. 1',
                'depolama' => 'Kapalı alan/arıtma tesislerinde sürekli H₂S gaz dedektörü zorunludur.', 'uyumsuz' => 'Oksitleyiciler, nitrik asit, metaller',
                'maruziyet' => 'TWA 5 ppm (7 mg/m³) · STEL 10 ppm (14 mg/m³)', 'kkd' => '4 gaz dedektörü, SCBA (100 ppm üstünde koku alma sinirini felç eder!)',
                'ilk_yardim' => 'Kurtarıcı SCBA olmadan girmemeli! Temiz hava, acil 112.', 'dokulme' => 'Zeminde birikir; alanı boşaltın, ateş kaynaklarını kesin.',
                'kanserojenlik' => 'Yok', 'parlama_noktasi' => 'Gaz', 'lel' => '4.0', 'uel' => '44.0', 'otoyanma' => '260 °C',
                'buhar_yogunlugu' => '1.19 (havadan ağır)', 'nfpa' => 'S:4 Y:4 R:0', 'yangin' => 'Gaz akışını kesin; SCBA zorunlu.',
                'kaynak_notu' => 'Kapalı alan ölümlerinin baş sebebidir — giriş öncesi mutlaka 4 gaz ölçümü yapılmalıdır.',
            ],
            [
                'ad' => 'Karbonmonoksit', 'en_ad' => 'Carbon Monoxide', 'gundelik' => 'CO, egzoz gazı, baca gazı',
                'cas' => '630-08-0', 'ec' => '211-128-3', 'formul' => 'CO', 'un' => '1016', 'hal' => 'gaz',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs02', 'ghs04', 'ghs06', 'ghs08'], 'h_ifadeleri' => 'H220, H280, H331, H360D, H372', 'p_ifadeleri' => 'P201, P210, P260, P304+P340, P311',
                'zararlilik_sinifi' => 'Çok kolay alevlenir gaz; Akut toks. Kat. 3; Üreme toks. Kat. 1A', 'depolama' => 'İyi havalandırılan kapalı alan dışı bölümde, CO dedektörlü.',
                'uyumsuz' => 'Oksitleyiciler, halojenler', 'maruziyet' => 'TWA 20 ppm (23 mg/m³) · STEL 100 ppm (117 mg/m³)',
                'kkd' => 'CO gaz dedektörü, acil durumda SCBA', 'ilk_yardim' => 'Temiz hava + %100 oksijen desteği, acil 112.',
                'dokulme' => 'Kokusuz ve renksizdir; alarmda derhal tahliye edin.', 'kanserojenlik' => 'Üreme toks. Kat. 1A (H360D)',
                'parlama_noktasi' => 'Gaz', 'lel' => '12.5', 'uel' => '74.0', 'otoyanma' => '609 °C', 'buhar_yogunlugu' => '0.97',
                'nfpa' => 'S:3 Y:4 R:0', 'yangin' => 'Gaz akışını kesin, tüpleri soğutun.', 'kaynak_notu' => 'Kapalı garaj, kazan dairesi ve kaynak alanlarında CO izleme şarttır.',
            ],
            [
                'ad' => 'Hidroflorik Asit (%40)', 'en_ad' => 'Hydrofluoric Acid', 'gundelik' => 'cam asidi, HF',
                'cas' => '7664-39-3', 'ec' => '231-634-8', 'formul' => 'HF', 'un' => '1790', 'hal' => 'sivi',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs05', 'ghs06'], 'h_ifadeleri' => 'H300, H310, H314, H330', 'p_ifadeleri' => 'P260, P280, P301+P310, P303+P361+P353, P305+P351+P338',
                'zararlilik_sinifi' => 'Akut toks. Kat. 1-2 (deriden ölümcül!); Cilt aşındırma Kat. 1A', 'depolama' => 'Yalnız HDPE/PTFE kapta (camı eritir!), kilitli özel asit dolabında.',
                'uyumsuz' => 'Cam, seramik, silikatlar, bazlar, metaller', 'maruziyet' => 'TWA 1.8 ppm · STEL 3 ppm',
                'kkd' => 'SCBA / E-P3 maske, kalın neopren/butil eldiven, tam yüz siperi; KALSİYUM GLUKONAT JELİ sahada hazır!',
                'ilk_yardim' => 'ACİL! 5 dk suyla yıkayıp DERHAL %2.5 Kalsiyum Glukonat Jeli sürün, acil 112 (hipokalsemi/kalp durması riski!).',
                'dokulme' => 'Kalsiyum karbonat/kireç ile nötralize edin; cam kullanmayın.', 'kanserojenlik' => 'Yok',
                'parlama_noktasi' => 'Yanıcı değil', 'lel' => '-', 'uel' => '-', 'otoyanma' => '-', 'buhar_yogunlugu' => '0.7',
                'nfpa' => 'S:4 Y:0 R:1', 'yangin' => 'Su sisi ile dumanı bastırın.', 'kaynak_notu' => 'Ciltte %2 vücut alanı teması dahi ölümcül olabilir — Kalsiyum Glukonat jeli zorunludur.',
            ],
            [
                'ad' => 'Kristal Silika (Kuvars Tozu)', 'en_ad' => 'Respirable Crystalline Silica (Quartz)', 'gundelik' => 'kuvars tozu, taş/kum/mermer tozu, silikozis',
                'cas' => '14808-60-7', 'ec' => '238-878-4', 'formul' => 'SiO2', 'un' => '-', 'hal' => 'toz',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs08'], 'h_ifadeleri' => 'H350i, H372', 'p_ifadeleri' => 'P201, P260, P280, P308+P313',
                'zararlilik_sinifi' => 'Kanserojen Kat. 1A (solunum); BHOT Tekrarlı Kat. 1 (Silikozis)', 'depolama' => 'Kapalı torba/siloda; ıslak kesim ve lokal toz emiş zorunlu.',
                'uyumsuz' => 'Hidroflorik asit, flor', 'maruziyet' => 'Solunabilir kristal silika ≤ 0.1 mg/m³ (KMM Yön. Ek-3)',
                'kkd' => 'FFP3 toz maskesi (fit testli), toz gözlüğü; kuru süpürme ve basınçlı hava ile temizlik YASAK!',
                'ilk_yardim' => 'Temiz havaya çıkarın; düzenli ILO pnömokonyoz akciğer grafisi takibi.', 'dokulme' => 'HEPA vakum veya ıslak temizlik.',
                'kanserojenlik' => 'IARC Grup 1 (Kanserojen — 40 yıl kayıt saklama!)', 'parlama_noktasi' => 'Yanıcı değil', 'lel' => '-', 'uel' => '-',
                'otoyanma' => '-', 'buhar_yogunlugu' => '-', 'nfpa' => 'S:2 Y:0 R:0', 'yangin' => 'Yanmaz.',
                'kaynak_notu' => 'Tozla Mücadele Yönetmeliği & KMM Yön. (40 yıl saklama) kapsamındadır.',
            ],
            [
                'ad' => 'Asbest (Krizotil / Yıkım Malzemesi)', 'en_ad' => 'Asbestos (Chrysotile)', 'gundelik' => 'eternit, asbestli çatı, amyant',
                'cas' => '12001-29-5', 'ec' => '601-650-3', 'formul' => 'Mg3(Si2O5)(OH)4', 'un' => '2590', 'hal' => 'kati',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs08'], 'h_ifadeleri' => 'H350, H372', 'p_ifadeleri' => 'P201, P260, P280, P308+P313',
                'zararlilik_sinifi' => 'Kanserojen Kat. 1A (Mezotelyoma / Akciğer Kanseri); BHOT Tekrarlı Kat. 1',
                'depolama' => 'Çift katlı sızdırmaz etiketli asbest atık torbasında, lisanslı bertaraf.', 'uyumsuz' => 'Mekanik kırma/kesme/taşlama kesinlikle YASAK!',
                'maruziyet' => '≤ 0.1 lif/cm³ (8 saat TWA — Asbest Yön.)', 'kkd' => 'Yalnızca Asbest Söküm Uzmanı gözetiminde P3 tam yüz maske + Tip 5/6 tek kullanımlık tulum + dekontaminasyon duşu',
                'ilk_yardim' => '40 yıl sağlık kaydı saklama zorunludur.', 'dokulme' => 'Kuru süpürmeyin; ıslatıp H-sınıfı vakumla toplayın.',
                'kanserojenlik' => 'IARC Grup 1 (Kesin Kanserojen — 40 yıl saklama!)', 'parlama_noktasi' => 'Yanmaz', 'lel' => '-', 'uel' => '-',
                'otoyanma' => '-', 'buhar_yogunlugu' => '-', 'nfpa' => 'S:3 Y:0 R:0', 'yangin' => 'Yanmaz.',
                'kaynak_notu' => 'İş başlamadan önce İŞKUR İl Müdürlüğü\'ne Asbest İş Planı bildirimi zorunludur.',
            ],
            [
                'ad' => 'n-Hekzan', 'en_ad' => 'n-Hexane', 'gundelik' => 'hekzan, ayakkabı/yapıştırıcı solventi',
                'cas' => '110-54-3', 'ec' => '203-777-6', 'formul' => 'C6H14', 'un' => '1208', 'hal' => 'sivi',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs02', 'ghs07', 'ghs08', 'ghs09'], 'h_ifadeleri' => 'H225, H304, H315, H336, H361f, H373, H411', 'p_ifadeleri' => 'P210, P260, P273, P280, P301+P310',
                'zararlilik_sinifi' => 'Alevlenir sıvı Kat. 2; Üreme toks. Kat. 2; BHOT Tekrarlı Kat. 2 (Polinöropati!); Sucul kronik Kat. 2',
                'depolama' => 'ATEX yanıcı sıvı dolabında, topraklı.', 'uyumsuz' => 'Kuvvetli oksitleyiciler',
                'maruziyet' => 'TWA 20 ppm (72 mg/m³) — biyolojik izlem: idrar 2,5-hekzandion',
                'kkd' => 'A2 organik buhar maskesi, nitril eldiven, kimyasal gözlük', 'ilk_yardim' => 'Temiz hava; yutmada kusturmayın, 112.',
                'dokulme' => 'Kıvılcım kaynaklarını kesin, inert emici ile toplayın.', 'kanserojenlik' => 'Periferik sinir toksini (H373)',
                'parlama_noktasi' => '-22 °C', 'lel' => '1.1', 'uel' => '7.5', 'otoyanma' => '225 °C', 'buhar_yogunlugu' => '3.0',
                'nfpa' => 'S:2 Y:3 R:0', 'yangin' => 'Köpük, CO₂, kuru toz.', 'kaynak_notu' => 'ICSC 0279 · Mümkünse n-heptan ile ikame edilmelidir.',
            ],
            [
                'ad' => 'Perkloretilen (Tetrakloroetilen)', 'en_ad' => 'Tetrachloroethylene (PCE)', 'gundelik' => 'perk, kuru temizleme solventi, yağ çözücü',
                'cas' => '127-18-4', 'ec' => '204-825-9', 'formul' => 'C2Cl4', 'un' => '1897', 'hal' => 'sivi',
                'sinyal' => 'Dikkat', 'ghs' => ['ghs07', 'ghs08', 'ghs09'], 'h_ifadeleri' => 'H336, H351, H411', 'p_ifadeleri' => 'P201, P260, P273, P280',
                'zararlilik_sinifi' => 'Kanserojen Kat. 2; BHOT Tek Mrz. Kat. 3; Sucul kronik Kat. 2', 'depolama' => 'Serin, kapalı, UV ışıktan uzak.',
                'uyumsuz' => 'Kuvvetli bazlar, alüminyum tozu, açık alev (fosgen!)', 'maruziyet' => 'TWA 20 ppm (138 mg/m³) · STEL 40 ppm (275 mg/m³)',
                'kkd' => 'A2 organik buhar filtresi, Viton/PVA eldiven, gözlük', 'ilk_yardim' => 'Temiz hava, 112.',
                'dokulme' => 'Emici ile toplayıp tehlikeli atığa alın.', 'kanserojenlik' => 'IARC Grup 2A (H351)',
                'parlama_noktasi' => 'Yanıcı değil', 'lel' => '-', 'uel' => '-', 'otoyanma' => '-', 'buhar_yogunlugu' => '5.7',
                'nfpa' => 'S:2 Y:0 R:0', 'yangin' => 'Yangında toksik fosgen ve HCl çıkar; SCBA zorunlu.', 'kaynak_notu' => 'ICSC 0076.',
            ],
            [
                'ad' => 'Fenol (Karbolik Asit)', 'en_ad' => 'Phenol', 'gundelik' => 'fenol, karbolik asit',
                'cas' => '108-95-2', 'ec' => '203-632-7', 'formul' => 'C6H5OH', 'un' => '1671', 'hal' => 'kati',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs05', 'ghs06', 'ghs08'], 'h_ifadeleri' => 'H301, H311, H314, H331, H341, H373', 'p_ifadeleri' => 'P260, P280, P301+P310, P305+P351+P338',
                'zararlilik_sinifi' => 'Akut toks. Kat. 3 (deriden emilir!); Cilt aşındırma Kat. 1B; Mutajen Kat. 2', 'depolama' => 'Kilitli toksik dolapta, ışıktan uzak.',
                'uyumsuz' => 'Oksitleyiciler, alüminyum klorür, formaldehit', 'maruziyet' => 'TWA 2 ppm (8 mg/m³) · STEL 4 ppm (16 mg/m³) · Deri',
                'kkd' => 'A-P3 maske, butil/neopren eldiven, tam yüz siperi; PEG 300/400 yıkama solüsyonu hazır',
                'ilk_yardim' => 'Deri: PEG 400 veya bol suyla 20 dk yıkayın, acil 112!', 'dokulme' => 'Tam KKD ile inert emici kullanarak toplayın.',
                'kanserojenlik' => 'Mutajen Kat. 2 (H341)', 'parlama_noktasi' => '79 °C', 'lel' => '1.7', 'uel' => '8.6', 'otoyanma' => '715 °C',
                'buhar_yogunlugu' => '3.2', 'nfpa' => 'S:4 Y:2 R:0', 'yangin' => 'Köpük, CO₂, kuru toz, su sisi.', 'kaynak_notu' => 'ICSC 0070.',
            ],
            [
                'ad' => 'Sitrik Asit (Limon Tuzu)', 'en_ad' => 'Citric Acid', 'gundelik' => 'limon tuzu, gıda asidi, kireç çözücü',
                'cas' => '77-92-9', 'ec' => '201-069-1', 'formul' => 'C6H8O7', 'un' => '-', 'hal' => 'toz',
                'sinyal' => 'Dikkat', 'ghs' => ['ghs07'], 'h_ifadeleri' => 'H319, H335', 'p_ifadeleri' => 'P261, P280, P305+P351+P338',
                'zararlilik_sinifi' => 'Göz tahrişi Kat. 2; Solunum tahrişi Kat. 3', 'depolama' => 'Kuru, serin, kapalı kapta.',
                'uyumsuz' => 'Kuvvetli oksitleyiciler, bazlar, nitratlar', 'maruziyet' => 'Genel toz sınırı',
                'kkd' => 'Koruyucu gözlük, nitril eldiven, tozlu ortamda FFP2', 'ilk_yardim' => 'Göz: 15 dk bol suyla yıkayın.',
                'dokulme' => 'Süpürerek toplayın, kalıntıyı suyla yıkayın.', 'kanserojenlik' => 'Yok',
                'parlama_noktasi' => 'Yanıcı toz patlama riski (kapalıda)', 'lel' => '-', 'uel' => '-', 'otoyanma' => '1010 °C', 'buhar_yogunlugu' => '-',
                'nfpa' => 'S:2 Y:1 R:0', 'yangin' => 'Su sisi, köpük, kuru toz.', 'kaynak_notu' => 'Gıda ve temizlik sektöründe kuvvetli asitlere güvenli ikame olarak tercih edilir.',
            ],
            [
                'ad' => 'Kalsiyum Hipoklorit (Toz / Tablet Klor)', 'en_ad' => 'Calcium Hypochlorite', 'gundelik' => 'havuz kloru, toz klor, tablet klor',
                'cas' => '7778-54-3', 'ec' => '231-908-7', 'formul' => 'Ca(ClO)2', 'un' => '1748', 'hal' => 'kati',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs03', 'ghs05', 'ghs07', 'ghs09'], 'h_ifadeleri' => 'H272, H302, H314, H400, EUH031', 'p_ifadeleri' => 'P220, P273, P280, P305+P351+P338',
                'zararlilik_sinifi' => 'Oksitleyici katı Kat. 2; Cilt aşındırma Kat. 1B; Sucul akut Kat. 1',
                'depolama' => 'Kuru, serin, havalandırmalı yerde; organik maddelerden ve pH düşürücü ASİTLERDEN kesinlikle ayrı!',
                'uyumsuz' => 'Asitler (ölümcül klor gazı!), yağ/organik maddeler (kendiliğinden yanar!), amonyak, nem',
                'maruziyet' => 'Klor gazı STEL 0.5 ppm', 'kkd' => 'B-P3 maske, nitril eldiven, kimyasal gözlük',
                'ilk_yardim' => 'Deri/Göz: 20 dk bol su. Solunum: Temiz hava, 112.', 'dokulme' => 'Kuru toplayın; organik bez/talaş kullanmayın!',
                'kanserojenlik' => 'IARC Grup 3', 'parlama_noktasi' => 'Güçlü oksitleyici', 'lel' => '-', 'uel' => '-', 'otoyanma' => '-', 'buhar_yogunlugu' => '-',
                'nfpa' => 'S:3 Y:0 R:1 OX', 'yangin' => 'Yalnızca bol su kullanın (kuru toz/CO₂ etkisiz veya tepkimeli olabilir!).', 'kaynak_notu' => 'Otel/havuz kimyasal odalarında asitlerle aynı odada depolanması yasaktır.',
            ],
            [
                'ad' => 'Kurşun ve İnorganik Bileşikleri', 'en_ad' => 'Lead and Inorganic Compounds', 'gundelik' => 'kurşun, lehim kurşunu, akü plakası, Pb',
                'cas' => '7439-92-1', 'ec' => '231-100-4', 'formul' => 'Pb', 'un' => '-', 'hal' => 'kati',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs08', 'ghs09'], 'h_ifadeleri' => 'H360FD, H362, H372, H410', 'p_ifadeleri' => 'P201, P260, P273, P280, P308+P313',
                'zararlilik_sinifi' => 'Üreme toks. Kat. 1A; Emzirme zararı; BHOT Tekrarlı Kat. 1; Sucul kronik Kat. 1',
                'depolama' => 'Kapalı, etiketli alanda; yeme-içme ve sigara kesinlikle yasak.', 'uyumsuz' => 'Kuvvetli asitler, oksitleyiciler, hidrojen peroksit',
                'maruziyet' => 'Hava TWA 0.15 mg/m³ · Kan kurşunu biyolojik sınır 70 µg/100 ml (Gebe çalışanlar kesinlikle çalıştırılamaz!)',
                'kkd' => 'FFP3/P3 maske, iş elbisesi (eve götürülmez!), eldiven, duş zorunlu', 'ilk_yardim' => 'Biyolojik kan kurşunu izlemi + işyeri hekimi takibi.',
                'dokulme' => 'HEPA vakumla kuru veya ıslak temizlik.', 'kanserojenlik' => 'IARC Grup 2A/2B · Üreme toks. 1A (40 yıl saklama!)',
                'parlama_noktasi' => 'Yanıcı değil', 'lel' => '-', 'uel' => '-', 'otoyanma' => '-', 'buhar_yogunlugu' => '-',
                'nfpa' => 'S:3 Y:0 R:0', 'yangin' => 'Çevre yangınında toksik kurşun dumanı — SCBA.', 'kaynak_notu' => 'Kimyasal Maddeler Yön. Ek-2 Biyolojik Sınır Değer kapsamındadır.',
            ],
            [
                'ad' => 'Kaynak Dumanı (Paslanmaz / Karbon Çelik)', 'en_ad' => 'Welding Fumes (Cr VI / Mn / Ni)', 'gundelik' => 'kaynak dumanı, elektrot dumanı, taşlama dumanı',
                'cas' => '', 'ec' => '', 'formul' => 'Metal Oksitler (Fe, Mn, Cr6+)', 'un' => '-', 'hal' => 'toz',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs08'], 'h_ifadeleri' => 'H317, H334, H350, H372', 'p_ifadeleri' => 'P201, P260, P280, P308+P313',
                'zararlilik_sinifi' => 'Kanserojen (IARC Grup 1 — kaynak dumanı!); Solunum hassaslaştırma; BHOT Tekrarlı',
                'depolama' => 'Lokal akrobat duman emiş (LEV) zorunludur.', 'uyumsuz' => 'Klorlu solvent buharları (UV ışınla ölümcül fosgen gazı oluşturur!)',
                'maruziyet' => 'Cr(VI) 0.005 mg/m³ · Mn 0.05 mg/m³ (solunabilir)', 'kkd' => 'Lokal duman emiş + FFP2/FFP3 kaynak maskesi, kararan kaynak başlığı, deri eldiven/önlük',
                'ilk_yardim' => 'Metal dumanı ateşinde temiz hava ve hekim kontrolü.', 'dokulme' => '-',
                'kanserojenlik' => 'IARC Grup 1 (Kaynak Dumanı — 40 yıl sağlık kaydı!)', 'parlama_noktasi' => '-', 'lel' => '-', 'uel' => '-',
                'otoyanma' => '-', 'buhar_yogunlugu' => '-', 'nfpa' => 'S:3 Y:0 R:0', 'yangin' => 'Sıcak iş izni (PTW) + 6 kg KKT tüp + 30 dk yangın gözcüsü.',
                'kaynak_notu' => 'IARC 2017 kararıyla tüm kaynak dumanları Grup 1 Kanserojen sınıflandırılmıştır.',
            ],
            [
                'ad' => 'Sodyum Siyanür', 'en_ad' => 'Sodium Cyanide', 'gundelik' => 'siyanür, kaplama/maden siyanürü, NaCN',
                'cas' => '143-33-9', 'ec' => '205-599-4', 'formul' => 'NaCN', 'un' => '1689', 'hal' => 'kati',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs05', 'ghs06', 'ghs09'], 'h_ifadeleri' => 'H290, H300, H310, H330, H372, H410, EUH032', 'p_ifadeleri' => 'P260, P273, P280, P301+P310, P304+P340',
                'zararlilik_sinifi' => 'Akut toks. Kat. 1 (ölümcül zehir!); Sucul kronik Kat. 1; Asitle ölümcül HCN gazı!',
                'depolama' => 'Çift kilitli, kuru, HCN gaz dedektörlü zehir deposunda; TÜM ASİTLERDEN tamamen ayrı!',
                'uyumsuz' => 'TÜM ASİTLER ve SU/NEM (anında ölümcül hidrojen siyanür HCN gazı!), oksitleyiciler, CO₂',
                'maruziyet' => 'HCN Tavan 1 mg/m³ (0.9 ppm) · Deri', 'kkd' => 'SCBA, gaz geçirmez tulum, nitril/butil eldiven; Siyanür antidot kiti (Hidroksokobalamin) revirde hazır!',
                'ilk_yardim' => 'ACİL 112 + 114 UZEM + Antidot! Kurtarıcı SCBA olmadan müdahale edemez.', 'dokulme' => 'Kuru toplayın; asla asit/CO₂ söndürücü kullanmayın.',
                'kanserojenlik' => 'Yok', 'parlama_noktasi' => 'Yanıcı değil (HCN gazı alevlenir!)', 'lel' => '-', 'uel' => '-', 'otoyanma' => '-', 'buhar_yogunlugu' => '-',
                'nfpa' => 'S:4 Y:0 R:0', 'yangin' => 'Kuru kum / alkalin kuru toz (ASLA su veya CO₂ sıkmayın!).', 'kaynak_notu' => 'BEKRA Ek-1 (5t / 20t) yüksek tehlikeli zehir!',
            ],
            [
                'ad' => 'Kromik Asit (Krom Trioksit / Cr VI)', 'en_ad' => 'Chromium Trioxide (Cr VI)', 'gundelik' => 'krom kaplama banyosu, kromik asit',
                'cas' => '1333-82-0', 'ec' => '215-607-8', 'formul' => 'CrO3', 'un' => '1463', 'hal' => 'kati',
                'sinyal' => 'Tehlike', 'ghs' => ['ghs03', 'ghs05', 'ghs06', 'ghs08', 'ghs09'], 'h_ifadeleri' => 'H271, H301, H311, H314, H317, H330, H334, H340, H350, H361f, H372, H410', 'p_ifadeleri' => 'P201, P220, P260, P273, P280, P308+P313',
                'zararlilik_sinifi' => 'Güçlü oksitleyici Kat. 1; Kanserojen Kat. 1A; Mutajen Kat. 1B; Akut toks. Kat. 2; Cilt aşındırma Kat. 1A',
                'depolama' => 'Kilitli oksitleyici/CMR dolabında, tüm organik maddelerden ayrı.', 'uyumsuz' => 'Organik maddeler, solventler, asetik asit, alkoller (şiddetle tutuşur!)',
                'maruziyet' => 'Cr(VI) TWA 0.005 mg/m³ (KMM Yön. — 40 yıl saklama!)', 'kkd' => 'P3 tam yüz maske, PVC/neopren eldiven ve önlük, banyo kenar emişi',
                'ilk_yardim' => 'Göz/Deri: 20 dk bol su + acil tıbbi yardım.', 'dokulme' => 'Organik emici KULLANMAYIN; inert emici + sodyum bisülfit ile Cr(III) indirgeme.',
                'kanserojenlik' => 'IARC Grup 1 (Kanserojen & Mutajen — 40 yıl saklama!)', 'parlama_noktasi' => 'Güçlü oksitleyici', 'lel' => '-', 'uel' => '-',
                'otoyanma' => '-', 'buhar_yogunlugu' => '-', 'nfpa' => 'S:4 Y:0 R:1 OX', 'yangin' => 'Bol su sisi; SCBA.', 'kaynak_notu' => 'KKDİK Ek-14 izne tabi madde — Cr(III) ikamesi önceliklidir.',
            ],
        ];
    }

    /**
     * Katalogda Türkçe ad, İngilizce ad, gündelik ad, CAS No veya EC No ile arar.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function katalogAra(string $sorgu, int $limit = 12): array
    {
        $q = mb_strtolower(trim($sorgu), 'UTF-8');
        $liste = static::katalog();

        if ($q === '') {
            return array_slice($liste, 0, $limit);
        }

        $eslesen = [];
        foreach ($liste as $item) {
            $hedef = mb_strtolower(implode(' ', [
                $item['ad'],
                $item['en_ad'],
                $item['gundelik'] ?? '',
                $item['cas'] ?? '',
                $item['ec'] ?? '',
                $item['un'] ?? '',
            ]), 'UTF-8');

            if (str_contains($hedef, $q)) {
                $eslesen[] = $item;
            }
        }

        return array_slice($eslesen, 0, $limit);
    }
}
