<?php

namespace App\Support;

use App\Models\IsEkipmani;

/**
 * İş Ekipmanları Kullanımında Sağlık ve Güvenlik Şartları Yönetmeliği EK-III sınıfları
 * ve ek teknik künye alanlarını (Exproof, kusur derecesi, kusur giderilme tarihi,
 * EKİPNET no, azami basınç, bölüm/lokasyon) mevcut `is_ekipmanlari` şemasında
 * ekstra migration gerektirmeden okunabilir satır formatında saklar ve çözer.
 */
class EkipmanEk3Meta
{
    /**
     * 13 yasal EK-III kalemi — her biri MEHSE kategori anahtarı, önerilen periyot (ay)
     * ve yasal standartla eşleştirilir.
     *
     * @return array<string, array{etiket: string, kisa: string, kategori: string, tip?: string, periyot_ay: int, standart: string}>
     */
    public static function kalemler(): array
    {
        return [
            'T1_BASINCLI_KAP' => [
                'etiket' => 'Basınçlı kap ve tesisat (EK-III / 2.1)',
                'kisa' => 'EK-III/2.1 Basınçlı Kap',
                'kategori' => 'basincli_kap',
                'periyot_ay' => 12,
                'standart' => 'TS 1203 EN 286-1 / TS EN 12953',
            ],
            'T2_KALDIRMA_ILETME' => [
                'etiket' => 'Kaldırma ve iletme ekipmanı (EK-III / 2.2)',
                'kisa' => 'EK-III/2.2 Kaldırma-İletme',
                'kategori' => 'kaldirma_iletme',
                'periyot_ay' => 12,
                'standart' => 'TS ISO 9927-1 / TS 10689',
            ],
            'T2_IS_MAKINELERI' => [
                'etiket' => 'İş makineleri (EK-III / 2.2)',
                'kisa' => 'EK-III/2.2 İş Makinesi',
                'kategori' => 'kaldirma_iletme',
                'periyot_ay' => 12,
                'standart' => 'TS EN 474',
            ],
            'T2_YAPI_ISKELESI' => [
                'etiket' => 'Yapı iskelesi (EK-III / 2.2 — 6 ay)',
                'kisa' => 'EK-III/2.2 Yapı İskelesi',
                'kategori' => 'kaldirma_iletme',
                'periyot_ay' => 6,
                'standart' => 'TS EN 12810 / TS EN 12811',
            ],
            'T2_ASILI_ERISIM' => [
                'etiket' => 'Asılı erişim donanımı / Gondol (EK-III / 2.2 — 6 ay)',
                'kisa' => 'EK-III/2.2 Asılı Erişim',
                'kategori' => 'kaldirma_iletme',
                'periyot_ay' => 6,
                'standart' => 'TS EN 1808',
            ],
            'T2_PLATFORM_MANLIFT' => [
                'etiket' => 'Yükseltilebilir seyyar iş platformu / Manlift (EK-III / 2.2 — 1 yıl)',
                'kisa' => 'EK-III/2.2 İş Platformu',
                'kategori' => 'kaldirma_iletme',
                'periyot_ay' => 12,
                'standart' => 'TS EN 280',
            ],
            'T3_ELEKTRIK_TOPRAKLAMA' => [
                'etiket' => 'Elektrik, topraklama ve paratoner tesisatı (EK-III / 2.3)',
                'kisa' => 'EK-III/2.3 Elektrik-Topraklama',
                'kategori' => 'elektrik_topraklama',
                'periyot_ay' => 12,
                'standart' => 'TS HD 60364-6 / TS EN 62305',
            ],
            'T3_YANGIN_TESISATI' => [
                'etiket' => 'Yangın tesisatı, hortumlar ve motopomplar (EK-III / 2.3)',
                'kisa' => 'EK-III/2.3 Yangın Tesisatı',
                'kategori' => 'tesisat_yangin',
                'periyot_ay' => 12,
                'standart' => 'TS EN 12845 / TS EN 671-3',
            ],
            'T3_HAVALANDIRMA' => [
                'etiket' => 'Havalandırma ve klima tesisatı (EK-III / 2.3)',
                'kisa' => 'EK-III/2.3 Havalandırma',
                'kategori' => 'tesisat_yangin',
                'periyot_ay' => 12,
                'standart' => 'TS EN 12599',
            ],
            'T4_TEZGAHLAR' => [
                'etiket' => 'Tezgâhlar ve üretim makineleri (EK-III / 2.4)',
                'kisa' => 'EK-III/2.4 Tezgâhlar',
                'kategori' => 'uretim_atolye',
                'periyot_ay' => 12,
                'standart' => 'TS EN ISO 16090-1 / TS EN ISO 12100',
            ],
            'T5_ENDUSTRIYEL_RAF' => [
                'etiket' => 'Endüstriyel raflar ve kapılar (EK-III / 2.5)',
                'kisa' => 'EK-III/2.5 Endüstriyel Raf',
                'kategori' => 'diger_ekipman',
                'tip' => 'Endüstriyel Raf',
                'periyot_ay' => 12,
                'standart' => 'TS EN 15635',
            ],
            'T5_ASANSOR' => [
                'etiket' => 'İnsan ve yük asansörü (Asansör Yön.)',
                'kisa' => 'Asansör (Yıllık A-Tipi)',
                'kategori' => 'kaldirma_iletme',
                'periyot_ay' => 12,
                'standart' => 'TS EN 81-20',
            ],
            'T0_DIGER' => [
                'etiket' => 'EK-III dışı / Kullanım öncesi kontrol',
                'kisa' => 'Diğer / Kullanım Öncesi',
                'kategori' => 'diger_ekipman',
                'periyot_ay' => 12,
                'standart' => 'Üretici talimatı',
            ],
        ];
    }

    /** @return array<string, string> */
    public static function secenekler(): array
    {
        return collect(static::kalemler())
            ->mapWithKeys(fn (array $v, string $k) => [$k => $v['etiket']])
            ->all();
    }

    public static function kusurSecenekleri(): array
    {
        return [
            '' => 'Kusur yok / Belirtilmedi',
            'hafif' => 'Hafif kusur (süreli giderim)',
            'agir' => 'Ağır kusur (KULLANILAMAZ)',
        ];
    }

    /**
     * Metinden (Excel veya yapıştırma) EK-III kodu çıkarır.
     */
    public static function metindenKodBul(?string $metin): ?string
    {
        $temiz = trim((string) $metin);
        if ($temiz === '') {
            return null;
        }

        $kalemler = static::kalemler();
        $ust = strtoupper($temiz);
        if (isset($kalemler[$ust])) {
            return $ust;
        }

        $n = mb_strtolower($temiz, 'UTF-8');

        return match (true) {
            str_contains($n, 'basınç') || str_contains($n, 'basinc') || str_contains($n, 'kompres') || str_contains($n, 'kazan') || str_contains($n, 'tank') || str_contains($n, 'otoklav') || str_contains($n, 'hidrofor') || str_contains($n, 'buhar') || str_contains($n, '2.1') => 'T1_BASINCLI_KAP',
            str_contains($n, 'iskele') => 'T2_YAPI_ISKELESI',
            str_contains($n, 'gondol') || str_contains($n, 'asılı') || str_contains($n, 'asili') => 'T2_ASILI_ERISIM',
            str_contains($n, 'manlift') || str_contains($n, 'platform') => 'T2_PLATFORM_MANLIFT',
            str_contains($n, 'asansör') || str_contains($n, 'asansor') => 'T5_ASANSOR',
            str_contains($n, 'iş makine') || str_contains($n, 'is makine') || str_contains($n, 'ekskav') || str_contains($n, 'loder') => 'T2_IS_MAKINELERI',
            str_contains($n, 'kaldır') || str_contains($n, 'kaldir') || str_contains($n, 'vinç') || str_contains($n, 'vinc') || str_contains($n, 'forklift') || str_contains($n, 'caraskal') || str_contains($n, 'transpalet') || str_contains($n, '2.2') => 'T2_KALDIRMA_ILETME',
            str_contains($n, 'elektrik') || str_contains($n, 'topraklama') || str_contains($n, 'paratoner') || str_contains($n, 'pano') || str_contains($n, 'trafo') || str_contains($n, 'jenerat') => 'T3_ELEKTRIK_TOPRAKLAMA',
            str_contains($n, 'yangın') || str_contains($n, 'yangin') || str_contains($n, 'hidrant') || str_contains($n, 'sprinkler') || str_contains($n, 'ysc') => 'T3_YANGIN_TESISATI',
            str_contains($n, 'havalandır') || str_contains($n, 'havalandir') || str_contains($n, 'klima') => 'T3_HAVALANDIRMA',
            str_contains($n, 'tezg') || str_contains($n, 'cnc') || str_contains($n, 'torna') || str_contains($n, 'freze') || str_contains($n, 'pres') || str_contains($n, 'kaynak') || str_contains($n, 'giyotin') || str_contains($n, 'abkant') || str_contains($n, 'testere') || str_contains($n, 'planya') || str_contains($n, 'kıyma') || str_contains($n, 'kiyma') || str_contains($n, 'hamur') || str_contains($n, 'fırın') || str_contains($n, 'firin') || str_contains($n, 'paketleme') || str_contains($n, '2.4') => 'T4_TEZGAHLAR',
            str_contains($n, 'raf') || str_contains($n, '2.5') => 'T5_ENDUSTRIYEL_RAF',
            default => null,
        };
    }

    /**
     * Mevcut bir IsEkipmani kaydının kategori/tip alanından varsayılan EK-III kodunu tahmin eder.
     */
    public static function kategoridenKod(?string $kategori, ?string $tip = null): string
    {
        if (filled($tip)) {
            $bulunan = static::metindenKodBul($tip);
            if ($bulunan) {
                return $bulunan;
            }
        }

        return match ($kategori) {
            'basincli_kap' => 'T1_BASINCLI_KAP',
            'kaldirma_iletme' => 'T2_KALDIRMA_ILETME',
            'elektrik_topraklama' => 'T3_ELEKTRIK_TOPRAKLAMA',
            'tesisat_yangin' => 'T3_YANGIN_TESISATI',
            'uretim_atolye' => 'T4_TEZGAHLAR',
            default => 'T0_DIGER',
        };
    }

    /**
     * `ozel_notlar` + standart kolonlardan tüm ek alanları okur.
     *
     * @return array{
     *   ek3_kalemi: string,
     *   exproof: string,
     *   exproof_etiketi: string,
     *   kusur_derecesi: string,
     *   kusur_giderildi: ?string,
     *   ekipnet_no: string,
     *   azami_basinc: string,
     *   kapasite_degeri: string,
     *   bolum: string,
     *   lokasyon: string,
     *   marka: string,
     *   model: string,
     *   serbest_not: string,
     * }
     */
    public static function oku(IsEkipmani $e): array
    {
        $satirlar = preg_split('/\r?\n/', (string) $e->ozel_notlar) ?: [];
        $meta = [
            'ek3_kalemi' => '',
            'exproof' => '',
            'exproof_etiketi' => '',
            'kusur_derecesi' => '',
            'kusur_giderildi' => null,
            'ekipnet_no' => '',
            'akreditasyon_no' => '',
            'ysc_son_dolum' => null,
            'ysc_son_hidrostatik' => null,
            'azami_basinc' => '',
            'kapasite_degeri' => '',
            'bolum' => '',
            'lokasyon' => '',
            'enerji_kaynaklari' => '',
            'izolasyon_noktasi' => '',
            'acil_durdurma' => '',
            'yetkili_operatorler' => '',
            'yetkili_bakim' => '',
            'serbest_not' => '',
        ];

        $serbest = [];
        foreach ($satirlar as $satir) {
            $s = trim($satir);
            if ($s === '') {
                continue;
            }
            if (preg_match('/^EK-III:\s*(.+)$/iu', $s, $m)) {
                $meta['ek3_kalemi'] = trim($m[1]);
            } elseif (preg_match('/^Exproof:\s*(Evet|Hayır|Hayir)(?:\s*\((.+)\))?$/iu', $s, $m)) {
                $meta['exproof'] = mb_strtolower($m[1], 'UTF-8') === 'evet' ? 'evet' : 'hayir';
                $meta['exproof_etiketi'] = trim((string) ($m[2] ?? ''));
            } elseif (preg_match('/^Kusur:\s*(Hafif|Ağır|Agir)(?:\s*\|\s*Giderildi:\s*(\d{4}-\d{2}-\d{2}))?$/iu', $s, $m)) {
                $k = mb_strtolower($m[1], 'UTF-8');
                $meta['kusur_derecesi'] = str_starts_with($k, 'a') ? 'agir' : 'hafif';
                $meta['kusur_giderildi'] = $m[2] ?? null;
            } elseif (preg_match('/^EKİPNET:\s*(.+)$/iu', $s, $m)) {
                $meta['ekipnet_no'] = trim($m[1]);
            } elseif (preg_match('/^TÜRKAK Akreditasyon:\s*(.+)$/iu', $s, $m)) {
                $meta['akreditasyon_no'] = trim($m[1]);
            } elseif (preg_match('/^YSC Dolum \(4y\):\s*(\d{4}-\d{2}-\d{2})$/iu', $s, $m)) {
                $meta['ysc_son_dolum'] = $m[1];
            } elseif (preg_match('/^YSC Hidrostatik \(10y\):\s*(\d{4}-\d{2}-\d{2})$/iu', $s, $m)) {
                $meta['ysc_son_hidrostatik'] = $m[1];
            } elseif (preg_match('/^Azami Basınç:\s*(.+)$/iu', $s, $m)) {
                $meta['azami_basinc'] = trim($m[1]);
            } elseif (preg_match('/^Kapasite:\s*(.+)$/iu', $s, $m)) {
                $meta['kapasite_degeri'] = trim($m[1]);
            } elseif (preg_match('/^Bölüm:\s*([^|]+?)(?:\s*\|\s*Lokasyon:\s*(.+))?$/iu', $s, $m)) {
                $meta['bolum'] = trim($m[1]);
                $meta['lokasyon'] = trim((string) ($m[2] ?? ''));
            } elseif (preg_match('/^Enerji Kaynakları:\s*(.+)$/iu', $s, $m)) {
                $meta['enerji_kaynaklari'] = trim($m[1]);
            } elseif (preg_match('/^İzolasyon Noktası:\s*(.+)$/iu', $s, $m)) {
                $meta['izolasyon_noktasi'] = trim($m[1]);
            } elseif (preg_match('/^Acil Durdurma:\s*(.+)$/iu', $s, $m)) {
                $meta['acil_durdurma'] = trim($m[1]);
            } elseif (preg_match('/^Yetkili Operatörler:\s*(.+)$/iu', $s, $m)) {
                $meta['yetkili_operatorler'] = trim($m[1]);
            } elseif (preg_match('/^Yetkili Bakım:\s*(.+)$/iu', $s, $m)) {
                $meta['yetkili_bakim'] = trim($m[1]);
            } else {
                $serbest[] = $s;
            }
        }

        if ($meta['ek3_kalemi'] === '') {
            $meta['ek3_kalemi'] = static::kategoridenKod($e->kategori, $e->tip);
        }

        // Konum / Marka-Model / Kapasite geri dönüşleri
        if ($meta['bolum'] === '' && $meta['lokasyon'] === '' && filled($e->konum)) {
            $parca = array_map('trim', explode(' / ', (string) $e->konum, 2));
            $meta['bolum'] = $parca[0] ?? '';
            $meta['lokasyon'] = $parca[1] ?? '';
        }

        $markaParca = array_map('trim', explode(' / ', (string) $e->marka_model, 2));
        $meta['marka'] = $markaParca[0] ?? '';
        $meta['model'] = $markaParca[1] ?? '';

        if ($meta['kapasite_degeri'] === '' && $meta['azami_basinc'] === '' && filled($e->kapasite)) {
            $meta['kapasite_degeri'] = (string) $e->kapasite;
        }

        $meta['serbest_not'] = implode("\n", $serbest);

        return $meta;
    }

    /**
     * Ek alanları insan-okunur satırlara dönüştürüp `ozel_notlar` alanına hazırlar.
     *
     * @param  array<string, mixed>  $meta
     */
    public static function birlestir(array $meta, ?string $serbestNot = null): ?string
    {
        $satirlar = [];

        $ek3 = trim((string) ($meta['ek3_kalemi'] ?? ''));
        if ($ek3 !== '' && isset(static::kalemler()[$ek3])) {
            $satirlar[] = 'EK-III: '.$ek3;
        }

        $exproof = trim((string) ($meta['exproof'] ?? ''));
        $exEtiket = trim((string) ($meta['exproof_etiketi'] ?? ''));
        if ($exproof === 'evet') {
            $satirlar[] = 'Exproof: Evet'.($exEtiket !== '' ? " ({$exEtiket})" : '');
        } elseif ($exproof === 'hayir') {
            $satirlar[] = 'Exproof: Hayır';
        }

        $kusur = trim((string) ($meta['kusur_derecesi'] ?? ''));
        $giderildi = trim((string) ($meta['kusur_giderildi'] ?? ''));
        if (in_array($kusur, ['hafif', 'agir'], true)) {
            $kEtiket = $kusur === 'agir' ? 'Ağır' : 'Hafif';
            $satirlar[] = 'Kusur: '.$kEtiket.($giderildi !== '' ? " | Giderildi: {$giderildi}" : '');
        }

        $ekipnet = trim((string) ($meta['ekipnet_no'] ?? ''));
        if ($ekipnet !== '') {
            $satirlar[] = 'EKİPNET: '.$ekipnet;
        }

        $akred = trim((string) ($meta['akreditasyon_no'] ?? ''));
        if ($akred !== '') {
            $satirlar[] = 'TÜRKAK Akreditasyon: '.$akred;
        }

        $yscDolum = trim((string) ($meta['ysc_son_dolum'] ?? ''));
        if ($yscDolum !== '') {
            $satirlar[] = 'YSC Dolum (4y): '.$yscDolum;
        }

        $yscHidro = trim((string) ($meta['ysc_son_hidrostatik'] ?? ''));
        if ($yscHidro !== '') {
            $satirlar[] = 'YSC Hidrostatik (10y): '.$yscHidro;
        }

        $basinc = trim((string) ($meta['azami_basinc'] ?? ''));
        if ($basinc !== '') {
            $satirlar[] = 'Azami Basınç: '.$basinc;
        }

        $kapasite = trim((string) ($meta['kapasite_degeri'] ?? ''));
        if ($kapasite !== '') {
            $satirlar[] = 'Kapasite: '.$kapasite;
        }

        $bolum = trim((string) ($meta['bolum'] ?? ''));
        $lokasyon = trim((string) ($meta['lokasyon'] ?? ''));
        if ($bolum !== '' || $lokasyon !== '') {
            $satirlar[] = 'Bölüm: '.($bolum !== '' ? $bolum : '—').($lokasyon !== '' ? " | Lokasyon: {$lokasyon}" : '');
        }

        foreach ([
            'enerji_kaynaklari' => 'Enerji Kaynakları',
            'izolasyon_noktasi' => 'İzolasyon Noktası',
            'acil_durdurma' => 'Acil Durdurma',
            'yetkili_operatorler' => 'Yetkili Operatörler',
            'yetkili_bakim' => 'Yetkili Bakım',
        ] as $alan => $etiket) {
            $deger = trim((string) ($meta[$alan] ?? ''));
            if ($deger !== '') {
                $satirlar[] = "{$etiket}: {$deger}";
            }
        }

        $not = trim((string) $serbestNot);
        if ($not !== '') {
            $satirlar[] = $not;
        }

        return $satirlar ? implode("\n", $satirlar) : null;
    }

    /**
     * Ekipmanın EK-III koduna ve varsa makine şablonuna göre en güncel TS EN standart bilgisini döndürür.
     *
     * @return array{kod: string, kisa: string, etiket: string, standart: string, periyot_ay: int}
     */
    public static function ek3StandartBilgisi(?string $ek3Kod, ?string $tip = null, ?string $ekipmanAdi = null): array
    {
        $kalemler = static::kalemler();
        $kod = ($ek3Kod && isset($kalemler[$ek3Kod]))
            ? $ek3Kod
            : (static::metindenKodBul($tip ?: $ekipmanAdi) ?? 'T0_DIGER');
        $kalem = $kalemler[$kod] ?? $kalemler['T0_DIGER'];

        $standart = $kalem['standart'];
        $arama = EkipmanKatalogu::sade((string) ($tip ?: $ekipmanAdi));
        if ($arama !== '') {
            foreach (config('ekipman_afis.tipler', []) as $sablon) {
                if (! empty($sablon['standart']) && EkipmanKatalogu::sade((string) ($sablon['ad'] ?? '')) === $arama) {
                    $standart = (string) $sablon['standart'];
                    break;
                }
            }
        }

        return [
            'kod' => $kod,
            'kisa' => $kalem['kisa'],
            'etiket' => $kalem['etiket'],
            'standart' => $standart,
            'periyot_ay' => (int) $kalem['periyot_ay'],
        ];
    }

    /**
     * Ekipman kullanım dışı (KULLANILAMAZ) mı?
     * F2 güvenlik kuralı: Sonuç uygun_degil VEYA ağır kusur giderilmemişse ASLA uygun sayılmaz.
     */
    public static function kullanilamazMi(IsEkipmani $e, ?array $meta = null): bool
    {
        if ($e->sonuc === 'uygun_degil') {
            return true;
        }

        $m = $meta ?? static::oku($e);

        return ($m['kusur_derecesi'] ?? '') === 'agir' && blank($m['kusur_giderildi'] ?? null);
    }
}
