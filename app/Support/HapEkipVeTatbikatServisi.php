<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * HAP Modül 1: Bina Acil Durum Ekipleri (6331 / BYKHY / KBRN / Kat Tahliye),
 * Sertifika Geçerlilik Takibi, Yıllık Eğitim (Form-45 / HAP.FR.45),
 * Tatbikat Değerlendirme (Form-46 / HAP.FR.46 — Yön. Md. 16) ve
 * Tatbikat/Olay Sonrası İyileştirme / DÖF Takibi (Form-47 / HAP.FR.47).
 */
class HapEkipVeTatbikatServisi
{
    public const EKIP_TURLERI = [
        'Söndürme Ekibi',
        'Kurtarma Ekibi',
        'Koruma Ekibi',
        'İlk Yardım Ekibi',
        'KBRN Dekontaminasyon Ekibi',
        'Kat / Blok Tahliye Sorumlusu',
    ];

    public const EGITIM_TURLERI = [
        'Temel Afet Bilinci & HAP Tanıtım',
        'HAP Uygulayıcı (3 Gün)',
        'HAP Yönetici (1 Gün)',
        'Yangın Söndürme & Tahliye',
        'KBRN & Dekontaminasyon',
        'Triyaj & Kitlesel Yaralanma',
        'UMKE / Hastane Afet Timi',
        'Temel İlk Yardım (3 Yıl Sertifikalı)',
    ];

    public const TATBIKAT_TURLERI = [
        'Masa Başı Tatbikatı',
        'Saha (Fonksiyonel) Tatbikatı',
        'Habersiz Tatbikat',
        'Yangın & Tahliye Tatbikatı',
        'KBRN Dekontaminasyon Tatbikatı',
    ];

    /** @return array<string, mixed> */
    public static function analiz(array $veri): array
    {
        $bugun = Carbon::now('Europe/Istanbul')->startOfDay();
        $py = (string) ($veri['yillik_ayarlar']['plan_yili'] ?? '2027');
        $toplamPersonel = max(1, (int) ($veri['personel_ve_envanter']['personel_genel_toplam'] ?? 7272));

        // 1) Bina Acil Durum Ekipleri & Sertifika Geçerlilik Analizi
        $ekiplerHam = (array) ($veri['acil_durum_ekipleri'] ?? []);
        $ekipSatirlari = [];
        $turSayilari = array_fill_keys(self::EKIP_TURLERI, 0);
        $suresiDolan = 0;
        $yaklasan = 0;
        $gecerli = 0;

        foreach ($ekiplerHam as $idx => $u) {
            $tur = (string) ($u['ekip_turu'] ?? 'Söndürme Ekibi');
            $turSayilari[$tur] = ($turSayilari[$tur] ?? 0) + 1;

            $bitisStr = trim((string) ($u['sertifika_bitis'] ?? ''));
            $kalanGun = null;
            $durum = 'belirsiz';
            $etiket = 'Tarih Girilmedi';
            if ($bitisStr !== '') {
                try {
                    $bitis = Carbon::parse($bitisStr, 'Europe/Istanbul')->startOfDay();
                    $kalanGun = (int) $bugun->diffInDays($bitis, false);
                    if ($kalanGun < 0) {
                        $durum = 'err';
                        $etiket = abs($kalanGun).' gün geçti';
                        $suresiDolan++;
                    } elseif ($kalanGun <= 90) {
                        $durum = 'warn';
                        $etiket = $kalanGun.' gün kaldı';
                        $yaklasan++;
                    } else {
                        $durum = 'ok';
                        $etiket = 'Geçerli ('.$kalanGun.' gün)';
                        $gecerli++;
                    }
                } catch (\Throwable) {
                    $durum = 'belirsiz';
                }
            }

            $ekipSatirlari[] = $u + [
                'index' => $idx,
                'kalan_gun' => $kalanGun,
                'sertifika_durum' => $durum,
                'sertifika_etiket' => $etiket,
            ];
        }

        // 6331 Çok Tehlikeli Sınıf (Hastane = NACE 86.10): 1/30 Söndürme-Kurtarma-Koruma, 1/10 İlk Yardım (aktif vardiya ~1/3 referans)
        $vardiyaRef = (int) ceil($toplamPersonel / 3);
        $hedefEkip30 = (int) ceil($vardiyaRef / 30);
        $hedefIlkYardim10 = (int) ceil($vardiyaRef / 10);

        // 2) Form-45 Eğitim Kayıtları
        $egitimler = (array) ($veri['egitim_kayitlari'] ?? []);
        $egitimKatilimci = array_sum(array_map(fn ($e) => (int) ($e['katilimci_sayisi'] ?? 0), $egitimler));

        // 3) Form-46 Tatbikat Kayıtları & Yönetmelik Md. 16 Denetimi
        $tatbikatlar = (array) ($veri['tatbikat_kayitlari'] ?? []);
        $tatbikatKatilimci = array_sum(array_map(fn ($t) => (int) ($t['katilimci_sayisi'] ?? 0), $tatbikatlar));
        $masaBasiSenaryo = [];
        $sahaSenaryo = [];
        $duyuruUyarilari = [];

        foreach ($tatbikatlar as $t) {
            $yil = (string) ($t['yil'] ?? $py);
            if ($yil !== $py) {
                continue;
            }
            $tur = (string) ($t['tur'] ?? '');
            $sen = mb_strtolower(trim((string) ($t['senaryo'] ?? '')));
            if (str_contains($tur, 'Masa')) {
                if ($sen !== '') {
                    $masaBasiSenaryo[] = $sen;
                }
            } else {
                if ($sen !== '') {
                    $sahaSenaryo[] = $sen;
                }
            }
            $tTar = trim((string) ($t['tarih'] ?? ''));
            $dTar = trim((string) ($t['duyuru_tarihi'] ?? ''));
            if ($tTar !== '' && $dTar !== '') {
                try {
                    $fark = (int) Carbon::parse($dTar)->diffInDays(Carbon::parse($tTar), false);
                    if ($fark < 5) {
                        $duyuruUyarilari[] = ($t['senaryo'] ?? $tur).": duyuru tatbikattan {$fark} gün önce (Md. 16: en az 5 gün önce olmalı).";
                    }
                } catch (\Throwable) {
                }
            }
        }

        $masabasiVar = $masaBasiSenaryo !== [];
        $sahaVar = $sahaSenaryo !== [];
        $farkliSenaryo = $masabasiVar && $sahaVar && count(array_intersect($masaBasiSenaryo, $sahaSenaryo)) === 0;

        $md16Durum = ($masabasiVar && $sahaVar && $farkliSenaryo && $duyuruUyarilari === [])
            ? 'ok'
            : (($masabasiVar || $sahaVar) ? 'warn' : 'err');

        // 4) Form-47 İyileştirme / DÖF Takibi
        $doflarHam = (array) ($veri['tatbikat_doflari'] ?? []);
        $acikDof = 0;
        $gecikmisDof = 0;
        $kapaliDof = 0;
        $dofSatirlari = [];

        foreach ($doflarHam as $idx => $d) {
            $st = (string) ($d['durum'] ?? 'Açık');
            $gecikti = false;
            if ($st === 'Kapatıldı') {
                $kapaliDof++;
            } else {
                $acikDof++;
                $terminStr = trim((string) ($d['termin'] ?? ''));
                if ($terminStr !== '') {
                    try {
                        if (Carbon::parse($terminStr, 'Europe/Istanbul')->startOfDay()->lt($bugun)) {
                            $gecikti = true;
                            $gecikmisDof++;
                        }
                    } catch (\Throwable) {
                    }
                }
            }
            $dofSatirlari[] = $d + ['index' => $idx, 'gecikti' => $gecikti];
        }

        $toplamDof = count($doflarHam);
        $kapanmaYuzde = $toplamDof > 0 ? (int) round(($kapaliDof / $toplamDof) * 100) : 100;

        return [
            'ekipler' => [
                'toplam' => count($ekiplerHam),
                'gecerli' => $gecerli,
                'yaklasan' => $yaklasan,
                'suresi_dolan' => $suresiDolan,
                'tur_sayilari' => $turSayilari,
                'vardiya_ref' => $vardiyaRef,
                'hedef_ekip_30' => $hedefEkip30,
                'hedef_ilkyardim_10' => $hedefIlkYardim10,
                'satirlar' => $ekipSatirlari,
            ],
            'egitim' => [
                'toplam_kayit' => count($egitimler),
                'toplam_katilimci' => $egitimKatilimci,
            ],
            'tatbikat' => [
                'toplam_kayit' => count($tatbikatlar),
                'toplam_katilimci' => $tatbikatKatilimci,
                'plan_yili' => $py,
                'masabasi_var' => $masabasiVar,
                'saha_var' => $sahaVar,
                'farkli_senaryo' => $farkliSenaryo,
                'duyuru_uyarilari' => $duyuruUyarilari,
                'md16_durum' => $md16Durum,
            ],
            'dof' => [
                'toplam' => $toplamDof,
                'acik' => $acikDof,
                'gecikmis' => $gecikmisDof,
                'kapali' => $kapaliDof,
                'kapanma_yuzde' => $kapanmaYuzde,
                'satirlar' => $dofSatirlari,
            ],
        ];
    }

    /** @return array{yol: string, indir_ad: string} */
    public static function raporPdfUret(array $veri, string $tip = 'tumu'): array
    {
        $py = (string) ($veri['yillik_ayarlar']['plan_yili'] ?? '2027');
        $analiz = self::analiz($veri);

        $pdf = Pdf::loadView('pdf.hap-ekip-tatbikat-raporu', [
            'veri' => $veri,
            'analiz' => $analiz,
            'tip' => $tip,
            'tarih' => now()->timezone('Europe/Istanbul')->format('d.m.Y'),
        ])->setPaper('a4', 'portrait');

        $tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hap_m1_'.uniqid('', true).'.pdf';
        file_put_contents($tmp, $pdf->output());

        $adMap = [
            'ekipler' => "HAP_{$py}_Acil_Durum_Ekipleri_ve_Sertifika_Listesi.pdf",
            'form45' => "HAP_{$py}_EK1C_Form45_Egitim_Raporu.pdf",
            'form46' => "HAP_{$py}_EK1C_Form46_Tatbikat_Raporu.pdf",
            'dof' => "HAP_{$py}_Tatbikat_Iyilestirme_DOF_Raporu.pdf",
        ];

        return [
            'yol' => $tmp,
            'indir_ad' => $adMap[$tip] ?? "HAP_{$py}_Ekipler_Egitim_Tatbikat_DOF_Paketi.pdf",
        ];
    }

    /** @return array{yol: string, indir_ad: string} */
    public static function excelUret(array $veri): array
    {
        ExcelBellek::artir();
        $py = (string) ($veri['yillik_ayarlar']['plan_yili'] ?? '2027');
        $analiz = self::analiz($veri);

        $kitap = new Spreadsheet;
        $baslikStil = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F294A']],
        ];

        $ekle = function (string $ad, array $basliklar, array $satirlar, bool $ilk = false) use ($kitap, $baslikStil): void {
            $s = $ilk ? $kitap->getActiveSheet() : $kitap->createSheet();
            $s->setTitle($ad);
            $s->fromArray($basliklar, null, 'A1');
            $son = Coordinate::stringFromColumnIndex(count($basliklar));
            $s->getStyle("A1:{$son}1")->applyFromArray($baslikStil);
            if ($satirlar !== []) {
                $s->fromArray($satirlar, null, 'A2');
            }
            for ($c = 1; $c <= count($basliklar); $c++) {
                $s->getColumnDimension(Coordinate::stringFromColumnIndex($c))->setAutoSize(true);
            }
        };

        $s1 = [];
        foreach ($analiz['ekipler']['satirlar'] as $u) {
            $s1[] = [
                $u['ekip_turu'] ?? '', $u['blok_kat'] ?? '', $u['ad_soyad'] ?? '',
                $u['unvan_birim'] ?? '', $u['gorev'] ?? '', $u['telefon'] ?? '',
                $u['egitim_tarihi'] ?? '', $u['sertifika_bitis'] ?? '', $u['sertifika_etiket'] ?? '',
            ];
        }
        $ekle('01_Acil_Durum_Ekipleri', ['Ekip Türü', 'Blok / Kat', 'Ad Soyad', 'Unvan / Birim', 'Görev', 'Telefon', 'Eğitim Tarihi', 'Sertifika Bitiş', 'Durum'], $s1, true);

        $s2 = [];
        foreach ((array) ($veri['egitim_kayitlari'] ?? []) as $e) {
            $s2[] = [
                $e['tarih'] ?? '', $e['egitim_adi'] ?? '', $e['tur'] ?? '',
                $e['egitmen_kurum'] ?? '', $e['hedef_grup'] ?? '', (int) ($e['katilimci_sayisi'] ?? 0), $e['belge_durumu'] ?? '',
            ];
        }
        $ekle('02_Form45_Egitimler', ['Tarih', 'Eğitim Adı', 'Tür', 'Eğitmen / Kurum', 'Hedef Grup', 'Katılımcı', 'Belge / Not'], $s2);

        $s3 = [];
        foreach ((array) ($veri['tatbikat_kayitlari'] ?? []) as $t) {
            $s3[] = [
                $t['yil'] ?? '', $t['tarih'] ?? '', $t['tur'] ?? '', $t['senaryo'] ?? '',
                $t['duyuru_tarihi'] ?? '', $t['il_saglik_bildirim'] ?? '', (int) ($t['katilimci_sayisi'] ?? 0),
                $t['sure_dk'] ?? '', $t['durum'] ?? '', $t['gozlemci_ozet'] ?? '',
            ];
        }
        $ekle('03_Form46_Tatbikatlar', ['Yıl', 'Tarih', 'Tatbikat Türü', 'Senaryo', 'Duyuru Tarihi', 'İl Sağlık Bildirimi', 'Katılımcı', 'Süre (dk)', 'Durum', 'Gözlemci Özeti'], $s3);

        $s4 = [];
        foreach ((array) ($veri['tatbikat_doflari'] ?? []) as $d) {
            $s4[] = [
                $d['kod'] ?? '', $d['kaynak_tatbikat'] ?? '', $d['tespit_edilen_aksaklik'] ?? '',
                $d['iyilestirme_faaliyeti'] ?? '', $d['sorumlu_birim'] ?? '', $d['termin'] ?? '',
                $d['durum'] ?? '', $d['kapanis_tarihi'] ?? '',
            ];
        }
        $ekle('04_Tatbikat_DOF_Iyilestirme', ['Kod', 'Kaynak Tatbikat / Olay', 'Tespit Edilen Aksaklık', 'Planlanan İyileştirme (DÖF)', 'Sorumlu Birim', 'Termin', 'Durum', 'Kapanış Tarihi'], $s4);

        $tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hap_m1_'.uniqid('', true).'.xlsx';
        (new Xlsx($kitap))->save($tmp);

        return [
            'yol' => $tmp,
            'indir_ad' => "HAP_{$py}_Ekipler_Egitim_Tatbikat_DOF.xlsx",
        ];
    }

    /**
     * Form-46 tatbikat senaryo metninden (örn. "Sel / Su Baskını", "Yangın ve KBRN")
     * en uygun standart senaryo kodunu otomatik eşleştirir.
     */
    public static function senaryoMetnindenKod(string $metin): string
    {
        $m = mb_strtolower($metin);
        if (str_contains($m, 'sel') || str_contains($m, 'su bask') || str_contains($m, 'su deposu')) {
            return 'sel';
        }
        if (str_contains($m, 'kbrn') || str_contains($m, 'kimyasal') || str_contains($m, 'radyo') || str_contains($m, 'dekontaminasyon')) {
            return 'kbrn';
        }
        if (str_contains($m, 'yangın') || str_contains($m, 'yangin') || str_contains($m, 'kırmızı kod')) {
            return 'yangin';
        }
        if (str_contains($m, 'tahliye')) {
            return 'tahliye';
        }
        if (str_contains($m, 'kesinti') || str_contains($m, 'süreklilik') || str_contains($m, 'elektrik') || str_contains($m, 'hbys') || str_contains($m, 'siber')) {
            return 'is_surekliligi';
        }
        if (str_contains($m, 'pandemi') || str_contains($m, 'salgın') || str_contains($m, 'bulaşıcı')) {
            return 'pandemi';
        }

        return 'deprem';
    }

    /**
     * Seçilen tatbikat senaryosuna göre doldurulması gereken TÜM EK 1-C formlarını:
     *  1) Kişiye / OYE Pozisyonuna Göre Gruplanmış (Asil + Yedek isimleriyle)
     *  2) Form Koduna Göre Gruplanmış (Kim doldurur + ne zaman + kapsam)
     * halinde otomatik üretir.
     *
     * @return array<string, mixed>
     */
    public static function tatbikatFormMatrisi(array $veri, string $senaryoKodu = 'sel'): array
    {
        $senaryolar = HapOyeTebligServisi::senaryolar();
        unset($senaryolar['tumu']);
        if (! isset($senaryolar[$senaryoKodu])) {
            $senaryoKodu = 'deprem';
        }
        $sen = $senaryolar[$senaryoKodu];
        $profiller = HapOyeTebligServisi::oyeProfilleri();

        // Her senaryoya özel formun hangi OYE pozisyonu(ları) tarafından doldurulacağı
        $formSorumluHaritasi = [
            'Form-03' => ['OYE-05', 'OYE-06'],
            'Form-05' => ['OYE-07', 'OYE-03'],
            'Form-08' => ['OYE-07', 'OYE-02'],
            'Form-10' => ['OYE-07', 'OYE-08'],
            'Form-11' => ['OYE-08', 'OYE-06'],
            'Form-12' => ['OYE-07', 'OYE-08'],
            'Form-13' => ['OYE-09', 'OYE-10'],
            'Form-14' => ['OYE-07', 'OYE-08'],
            'Form-15' => ['OYE-07', 'OYE-09'],
            'Form-19' => ['OYE-03', 'OYE-04'],
            'Form-20' => ['OYE-08', 'OYE-09'],
            'Form-22' => ['OYE-09', 'OYE-10'],
            'Form-24' => ['OYE-07', 'OYE-08'],
            'Form-30' => ['OYE-05', 'OYE-02'],
            'Form-31' => ['OYE-04', 'OYE-08'],
            'Form-34' => ['OYE-04', 'OYE-07'],
            'Form-46' => ['OYE-06', 'OYE-08'],
        ];

        $oyeIndex = [];
        foreach ((array) ($veri['oye_ekibi'] ?? []) as $m) {
            $oyeIndex[(string) ($m['id'] ?? '')] = $m;
        }

        // Senaryoya özel formlar + Tatbikat Değerlendirme Formu (Form-46)
        $ozelFormlar = array_merge(
            (array) ($sen['ozel_formlar'] ?? []),
            [['kod' => 'Form-46', 'ad' => 'HAP Yılı Tatbikat Rapor Formu (HAP.FR.46)', 'zaman' => 'Tatbikat bitiminde', 'durum' => 'HAP planında zorunlu']]
        );

        $kisiyeGore = [];
        $formaGoreMap = [];

        foreach ($profiller as $oid => $prof) {
            $uye = $oyeIndex[$oid] ?? ['id' => $oid, 'gorev' => $oid, 'asil_ad' => '—', 'yedek_ad' => '—'];
            $formListesi = [];
            $eklenenKodlar = [];

            // 1) Önce bu kişiye düşen SENARYOYA ÖZEL formlar (öncelikli vurgulu)
            foreach ($ozelFormlar as $of) {
                $kod = (string) $of['kod'];
                $sorumlular = $formSorumluHaritasi[$kod] ?? ['OYE-06'];
                if (in_array($oid, $sorumlular, true) && ! isset($eklenenKodlar[$kod])) {
                    $rolNot = $sorumlular[0] === $oid ? 'Hazırlayan / Dolduran' : 'Onay / Koordinasyon';
                    $kayit = [
                        'kod' => $kod,
                        'ad' => (string) $of['ad'],
                        'zaman' => (string) $of['zaman'],
                        'tip' => $kod === 'Form-46' ? 'tatbikat' : 'senaryo',
                        'rol_notu' => $rolNot.(($of['durum'] ?? '') === 'HAP planında zorunlu' ? ' · HAP\'ta zorunlu' : ''),
                    ];
                    $formListesi[] = $kayit;
                    $eklenenKodlar[$kod] = true;
                }
            }

            // 2) Ardından bu OYE yöneticisinin zorunlu TEMEL AMP formları
            foreach ((array) ($prof['temel_formlar'] ?? []) as $tf) {
                $kod = (string) $tf['kod'];
                if (! isset($eklenenKodlar[$kod])) {
                    $formListesi[] = [
                        'kod' => $kod,
                        'ad' => (string) $tf['ad'],
                        'zaman' => (string) $tf['zaman'],
                        'tip' => 'temel',
                        'rol_notu' => 'Zorunlu OYE Görevi',
                    ];
                    $eklenenKodlar[$kod] = true;
                }
            }

            // Forma göre çapraz tablo birleştirme
            foreach ($formListesi as $fl) {
                $fk = $fl['kod'];
                if (! isset($formaGoreMap[$fk])) {
                    $formaGoreMap[$fk] = [
                        'kod' => $fk,
                        'ad' => $fl['ad'],
                        'zaman' => $fl['zaman'],
                        'tip' => $fl['tip'],
                        'sorumlular' => [],
                    ];
                } elseif ($fl['tip'] === 'senaryo' || $fl['tip'] === 'tatbikat') {
                    $formaGoreMap[$fk]['tip'] = $fl['tip'];
                }
                $formaGoreMap[$fk]['sorumlular'][] = [
                    'oye_id' => $oid,
                    'gorev' => (string) ($uye['gorev'] ?? $oid),
                    'asil_ad' => (string) ($uye['asil_ad'] ?? '—'),
                    'yedek_ad' => (string) ($uye['yedek_ad'] ?? '—'),
                    'yelek_hex' => (string) ($prof['yelek_hex'] ?? '#334155'),
                    'rol_notu' => $fl['rol_notu'],
                ];
            }

            $kisiyeGore[] = [
                'oye_id' => $oid,
                'gorev' => (string) ($uye['gorev'] ?? $oid),
                'asil_ad' => (string) ($uye['asil_ad'] ?? '—'),
                'asil_tel' => (string) ($uye['asil_tel'] ?? ''),
                'yedek_ad' => (string) ($uye['yedek_ad'] ?? '—'),
                'yelek' => (string) ($prof['yelek'] ?? ''),
                'yelek_hex' => (string) ($prof['yelek_hex'] ?? '#334155'),
                'senaryo_adimlari' => (array) ($prof['senaryo_gorevleri'][$senaryoKodu] ?? []),
                'formlar' => $formListesi,
                'ozel_form_sayisi' => count(array_filter($formListesi, fn ($x) => $x['tip'] !== 'temel')),
            ];
        }

        // Formları koda göre (Form-01..Form-46) sırala, senaryo formları üstte de filtrelenebilir
        uksort($formaGoreMap, fn (string $a, string $b) => strnatcasecmp($a, $b));
        $formaGore = array_values($formaGoreMap);

        return [
            'senaryo_kodu' => $senaryoKodu,
            'senaryo' => $sen,
            'hap_notlari' => (array) ($sen['hap_notlari'] ?? []),
            'toplam_form' => count($formaGore),
            'ozel_form_sayisi' => count(array_filter($formaGore, fn ($x) => $x['tip'] !== 'temel')),
            'kisiye_gore' => $kisiyeGore,
            'forma_gore' => $formaGore,
        ];
    }

    /** @return array{yol: string, indir_ad: string} */
    public static function tatbikatFormMatrisiPdfUret(array $veri, string $senaryoKodu = 'sel'): array
    {
        $py = (string) ($veri['yillik_ayarlar']['plan_yili'] ?? '2027');
        $matris = self::tatbikatFormMatrisi($veri, $senaryoKodu);

        $pdf = Pdf::loadView('pdf.hap-tatbikat-form-matrisi', [
            'veri' => $veri,
            'matris' => $matris,
            'tarih' => now()->timezone('Europe/Istanbul')->format('d.m.Y'),
        ])->setPaper('a4', 'portrait');

        $tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hap_tmatris_'.uniqid('', true).'.pdf';
        file_put_contents($tmp, $pdf->output());

        $ek = strtoupper($matris['senaryo_kodu']);

        return [
            'yol' => $tmp,
            'indir_ad' => "HAP_{$py}_Tatbikat_Form_Dagitim_{$ek}.pdf",
        ];
    }
}
