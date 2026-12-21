<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * HAP Bölüm 1 — Hastane Yönetimi, 6.2 Komisyon, Tablo 3 (Fiziki), Tablo 4 (Tıbbi Alan),
 * 8.1.4–8.1.8 (Blok/Yatak/Poliklinik/Ameliyathane/Yoğun Bakım), 8.1.15 Su Deposu,
 * 8.1.16 KBRN Ünitesi ve 92 Asansör Envanteri canlı denetim, PDF ve Excel servisi.
 */
class HapBolum1Servisi
{
    /** @return array<string, mixed> */
    public static function ozetVeDenetim(array $veri): array
    {
        $b1 = (array) ($veri['bolum1_tablolar'] ?? []);
        $yf = (array) ($veri['yatak_ve_fiziki'] ?? []);
        $pe = (array) ($veri['personel_ve_envanter'] ?? []);

        $yonetim = (array) ($b1['hastane_yonetimi'] ?? []);
        $t3 = (array) ($b1['tablo3_fiziki'] ?? []);
        $binalar = (array) ($t3['binalar'] ?? []);
        $otopark = (array) ($t3['otopark'] ?? []);
        $bloklar = (array) ($b1['blok_dagilimi'] ?? []);
        $t4 = (array) ($b1['tablo4_tibbi'] ?? []);
        $ameliyat = (array) ($b1['ameliyathaneler'] ?? []);
        $ybu = (array) ($b1['yogun_bakimlar'] ?? []);
        $suOzet = (array) ($b1['su_deposu_ozet'] ?? []);
        $suTank = (array) ($b1['su_depolari'] ?? []);
        $kbrn = (array) ($b1['kbrn_unitesi'] ?? []);
        $asansorler = (array) ($b1['asansorler'] ?? []);

        // Tablo 3 toplamları
        $t3Taban = array_sum(array_map(fn ($b) => (int) ($b['taban_m2'] ?? 0), $binalar));
        $t3Oturum = array_sum(array_map(fn ($b) => (int) ($b['oturum_m2'] ?? 0), $binalar));
        $t3Kapali = array_sum(array_map(fn ($b) => (int) ($b['kapali_m2'] ?? 0), $binalar));
        $t3Asansor = array_sum(array_map(fn ($b) => (int) ($b['asansor'] ?? 0), $binalar));
        $t3Yuruyen = array_sum(array_map(fn ($b) => (int) ($b['yuruyen_merdiven'] ?? 0), $binalar));
        $otoparkKapaliAdet = array_sum(array_map(fn ($o) => (int) ($o['kapali_adet'] ?? 0), $otopark));
        $otoparkAcikAdet = array_sum(array_map(fn ($o) => (int) ($o['acik_adet'] ?? 0), $otopark));
        $otoparkToplamM2 = array_sum(array_map(fn ($o) => (int) ($o['kapali_m2'] ?? 0) + (int) ($o['acik_m2'] ?? 0), $otopark));

        // Blok yatak & poliklinik toplamları
        $blokToplamYatak = array_sum(array_map(fn ($b) => (int) ($b['toplam_yatak'] ?? 0), $bloklar));
        $blokYbu = array_sum(array_map(fn ($b) => (int) ($b['ybu_yatak'] ?? 0), $bloklar));
        $blokKlinik = array_sum(array_map(fn ($b) => (int) ($b['klinik_yatak'] ?? 0), $bloklar));
        $blokOda = array_sum(array_map(fn ($b) => (int) ($b['oda_sayisi'] ?? 0), $bloklar));
        $blokPoliklinik = array_sum(array_map(fn ($b) => (int) ($b['poliklinik_oda'] ?? 0), $bloklar));
        $blokUyumsuz = [];
        foreach ($bloklar as $b) {
            if (((int) ($b['ybu_yatak'] ?? 0) + (int) ($b['klinik_yatak'] ?? 0)) !== (int) ($b['toplam_yatak'] ?? 0)) {
                $blokUyumsuz[] = (string) ($b['blok'] ?? '?');
            }
        }

        // Ameliyathane toplamları
        $amToplam = array_sum(array_map(fn ($a) => (int) ($a['toplam_oda'] ?? 0), $ameliyat));
        $amAktif = array_sum(array_map(fn ($a) => (int) ($a['aktif'] ?? 0), $ameliyat));
        $amPasif = array_sum(array_map(fn ($a) => (int) ($a['pasif'] ?? 0), $ameliyat));

        // Yoğun Bakım toplamları & konum hatası kontrolü
        $ybuYatak = array_sum(array_map(fn ($y) => (int) ($y['yatak'] ?? 0), $ybu));
        $ybuVent = array_sum(array_map(fn ($y) => (int) ($y['ventilator'] ?? 0), $ybu));
        $ybuBirimAdlari = array_values(array_unique(array_filter(array_map(fn ($y) => trim((string) ($y['adi'] ?? '')), $ybu))));
        $ybuBlokHatalari = [];
        foreach ($ybu as $y) {
            $k = (string) ($y['konum'] ?? '');
            if (str_contains($k, 'C Blok T2') || str_contains($k, 'D Blok T2')) {
                $ybuBlokHatalari[] = ($y['adi'] ?? '')." ({$k})";
            }
        }
        $ybuBlokHatalari = array_values(array_unique($ybuBlokHatalari));

        // Su deposu toplamları
        $suKullanim = 0;
        $suYangin = 0;
        $suSiginak = 0;
        foreach ($suTank as $st) {
            $kap = (int) ($st['kapasite_m3'] ?? 0);
            $tur = (string) ($st['tur'] ?? 'Kullanım');
            if ($tur === 'Yangın') {
                $suYangin += $kap;
            } elseif ($tur === 'Sığınak') {
                $suSiginak += $kap;
            } else {
                $suKullanim += $kap;
            }
        }
        $saatlikTuketim = max(1, (int) ($suOzet['saatlik_tuketim_m3'] ?? 71));
        $suYeterlilikSaat = (int) round($suKullanim / $saatlikTuketim);

        // Asansör istatistikleri
        $asansorBlokSayi = [];
        $sedyeAsansor = 0;
        $yanginAsansor = 0;
        foreach ($asansorler as $as) {
            $bl = (string) ($as['blok'] ?? 'DİĞER');
            $asansorBlokSayi[$bl] = ($asansorBlokSayi[$bl] ?? 0) + 1;
            $g = mb_strtolower((string) ($as['gorevi'] ?? ''));
            if (str_contains($g, 'sedye') || str_contains($g, 'hasta')) {
                $sedyeAsansor++;
            }
            if (str_contains($g, 'yangın') || str_contains($g, 'yangin')) {
                $yanginAsansor++;
            }
        }

        // Canlı çelişki / denetim bulguları
        $uyarilar = [];

        $belgeTaban = (int) ($t3['belgedeki_taban_toplam_m2'] ?? 89380);
        $uyarilar[] = [
            'bolum' => '8.1.2 Tablo 3 (Taban/Oturum)',
            'durum' => ($t3Taban !== $belgeTaban || $t3Taban !== $t3Oturum) ? 'warn' : 'ok',
            'mesaj' => ($t3Taban !== $belgeTaban || $t3Taban !== $t3Oturum)
                ? 'Taban toplamı '.number_format($t3Taban, 0, ',', '.').' m², Bina Bilgileri oturum toplamı '.number_format($t3Oturum, 0, ',', '.').' m², Word satır 10 değeri '.number_format($belgeTaban, 0, ',', '.').' m² (3 farklı değer).'
                : 'Tablo 3 taban ve oturum alanları tutarlı.',
        ];

        $belgeKapali = (int) ($t3['belgedeki_kapali_toplam_m2'] ?? 469585);
        $uyarilar[] = [
            'bolum' => '8.1.2 Tablo 3 (Kapalı Alan)',
            'durum' => $t3Kapali !== $belgeKapali ? 'warn' : 'ok',
            'mesaj' => $t3Kapali !== $belgeKapali
                ? 'Bina kapalı alanları toplamı '.number_format($t3Kapali, 0, ',', '.').' m² (Word üst bölümdeki '.number_format($belgeKapali, 0, ',', '.').' m² ile çelişiyor).'
                : 'Kapalı inşaat alanı toplamı tutarlı.',
        ];

        $tescilli = (int) ($yf['tescilli_toplam_yatak'] ?? 1435);
        $uyarilar[] = [
            'bolum' => '8.1.4–8.1.5 Blok & Yatak Toplamı',
            'durum' => ($blokToplamYatak !== $tescilli || $blokUyumsuz !== []) ? 'err' : 'ok',
            'mesaj' => ($blokToplamYatak !== $tescilli || $blokUyumsuz !== [])
                ? "Blok toplamı {$blokToplamYatak} (Tescilli: {$tescilli})".($blokUyumsuz !== [] ? '; uyumsuz blok: '.implode(', ', $blokUyumsuz) : '')
                : "7 blok toplamı {$blokToplamYatak} yatak ({$blokKlinik} Klinik + {$blokYbu} YBÜ) tam tutarlı. Not: Word 8.1.5 tablosundaki 'Poliklinik 614', 'FTR 202' ve 'Pasif 57' hataları yeni çıktıda düzeltilmiş veriden basılır.",
        ];

        $uyarilar[] = [
            'bolum' => '8.1.6 Poliklinik & 8.1.7 Ameliyathane',
            'durum' => ($blokPoliklinik !== (int) ($yf['poliklinik_oda_sayisi'] ?? 307) || $amToplam !== (int) ($yf['ameliyathane_salon_sayisi'] ?? 49)) ? 'warn' : 'ok',
            'mesaj' => "Poliklinik: {$blokPoliklinik} oda · Ameliyathane: {$amToplam} salon ({$amAktif} aktif, {$amPasif} pasif). Tablo 4'teki (10 Gün + 1 OPU + 1 TESE) ile 8.1.7 (12 Gün) dağılımı teknik birimce teyit edilmelidir.",
        ];

        $uyarilar[] = [
            'bolum' => '8.1.8 Yoğun Bakımlar Listesi',
            'durum' => ($ybuYatak !== $blokYbu || $ybuBlokHatalari !== []) ? 'warn' : 'ok',
            'mesaj' => ($ybuBlokHatalari !== [])
                ? count($ybuBirimAdlari)." birim, {$ybuYatak} yatak, {$ybuVent} ventilatör. Blok/T-kodu hatası tespit edildi: ".implode('; ', $ybuBlokHatalari).' (C Blok=T3, D Blok=T4 olmalı).'
                : count($ybuBirimAdlari)." birim, {$ybuYatak} yatak, {$ybuVent} ventilatör — tüm blok/kanat kodları tutarlı.",
        ];

        $o2Tablo4 = (int) ($t4['o2_tank_20t_tablo4'] ?? 6);
        $o2Envanter = (int) ($pe['o2_tank_20ton_adet'] ?? 7);
        $uyarilar[] = [
            'bolum' => 'Tablo 4 vs Envanter O₂ Tankı',
            'durum' => $o2Tablo4 !== $o2Envanter ? 'warn' : 'ok',
            'mesaj' => $o2Tablo4 !== $o2Envanter
                ? "Tablo 4'te 20 tonluk O₂ tankı {$o2Tablo4} adet, Envanter (Sekme 5) verisinde {$o2Envanter} adet kayıtlı — Teknik birimden netleştirin."
                : "20 tonluk O₂ tankı sayısı ({$o2Tablo4} adet) tüm tablolarda eşit.",
        ];

        $uyarilar[] = [
            'bolum' => '8.1.15 Su Deposu (72 Saat Yeterlilik)',
            'durum' => $suYeterlilikSaat < 72 ? 'warn' : 'ok',
            'mesaj' => 'Kullanım suyu tankları toplamı '.number_format($suKullanim, 0, ',', '.')." m³ (+ Yangın ".number_format($suYangin, 0, ',', '.')." m³, Sığınak {$suSiginak} m³). {$saatlikTuketim} m³/saat tam yükte yaklaşık {$suYeterlilikSaat} saat yeter.",
        ];

        $fircaEksik = str_contains(mb_strtolower((string) ($kbrn['yumusak_firca'] ?? '')), 'yok');
        $uyarilar[] = [
            'bolum' => '8.1.16 KBRN Ünitesi',
            'durum' => $fircaEksik ? 'warn' : 'ok',
            'mesaj' => $fircaEksik
                ? 'KBRN Ünitesi aktif (2 duş, 10 ton atık tankı, 10+10 C/D tulum) ancak yumuşak fırça yok ve temizleme süngeri yalnız 1 adet — kitle dekontaminasyonu için yedeklenmeli.'
                : 'KBRN Ünitesi donanım ve sarf listesi eksiksiz.',
        ];

        $uyarilar[] = [
            'bolum' => 'Asansörler Envanteri (A–YGAP)',
            'durum' => count($asansorler) !== $t3Asansor ? 'err' : 'ok',
            'mesaj' => 'Toplam '.count($asansorler)." asansör kayıtlı ({$sedyeAsansor} sedye/hasta, {$yanginAsansor} yangın asansörü). Tablo 3 toplamı ({$t3Asansor}) ile ".(count($asansorler) === $t3Asansor ? 'birebir uyumlu.' : 'UYUŞMUYOR!'),
        ];

        return [
            'yonetim_sayisi' => count($yonetim),
            'tablo3' => [
                'taban_m2' => $t3Taban,
                'oturum_m2' => $t3Oturum,
                'kapali_m2' => $t3Kapali,
                'asansor' => $t3Asansor,
                'yuruyen' => $t3Yuruyen,
                'otopark_kapali_adet' => $otoparkKapaliAdet,
                'otopark_acik_adet' => $otoparkAcikAdet,
                'otopark_toplam_adet' => $otoparkKapaliAdet + $otoparkAcikAdet,
                'otopark_toplam_m2' => $otoparkToplamM2,
            ],
            'blok' => [
                'toplam_yatak' => $blokToplamYatak,
                'ybu_yatak' => $blokYbu,
                'klinik_yatak' => $blokKlinik,
                'oda_toplam' => $blokOda,
                'poliklinik_toplam' => $blokPoliklinik,
            ],
            'ameliyathane' => [
                'toplam_oda' => $amToplam,
                'aktif' => $amAktif,
                'pasif' => $amPasif,
            ],
            'ybu' => [
                'birim_sayisi' => count($ybuBirimAdlari),
                'yatak_toplam' => $ybuYatak,
                'ventilator_toplam' => $ybuVent,
            ],
            'su' => [
                'kullanim_m3' => $suKullanim,
                'yangin_m3' => $suYangin,
                'siginak_m3' => $suSiginak,
                'genel_m3' => $suKullanim + $suYangin + $suSiginak,
                'yeterlilik_saat' => $suYeterlilikSaat,
            ],
            'asansor' => [
                'toplam' => count($asansorler),
                'sedye' => $sedyeAsansor,
                'yangin' => $yanginAsansor,
                'blok_dagilimi' => $asansorBlokSayi,
            ],
            'uyarilar' => $uyarilar,
        ];
    }

    /** @return array{yol: string, indir_ad: string} */
    public static function bolum1PdfUret(array $veri): array
    {
        $py = (string) ($veri['yillik_ayarlar']['plan_yili'] ?? '2027');
        $ozet = self::ozetVeDenetim($veri);

        $pdf = Pdf::loadView('pdf.hap-bolum1-raporu', [
            'veri' => $veri,
            'b1' => (array) ($veri['bolum1_tablolar'] ?? []),
            'ozet' => $ozet,
            'tarih' => now()->timezone('Europe/Istanbul')->format('d.m.Y'),
        ])->setPaper('a4', 'portrait');

        $tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hap_bolum1_'.uniqid('', true).'.pdf';
        file_put_contents($tmp, $pdf->output());

        return [
            'yol' => $tmp,
            'indir_ad' => "HAP_{$py}_Bolum1_Fiziki_Klinik_Envanter.pdf",
        ];
    }

    /** @return array{yol: string, indir_ad: string} */
    public static function bolum1ExcelUret(array $veri): array
    {
        ExcelBellek::artir();
        $py = (string) ($veri['yillik_ayarlar']['plan_yili'] ?? '2027');
        $b1 = (array) ($veri['bolum1_tablolar'] ?? []);

        $kitap = new Spreadsheet;
        $baslikStil = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F294A']],
        ];

        $ekleSayfa = function (string $ad, array $basliklar, array $satirlar, bool $ilk = false) use ($kitap, $baslikStil): void {
            $s = $ilk ? $kitap->getActiveSheet() : $kitap->createSheet();
            $s->setTitle($ad);
            $s->fromArray($basliklar, null, 'A1');
            $sonSutun = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($basliklar));
            $s->getStyle("A1:{$sonSutun}1")->applyFromArray($baslikStil);
            if ($satirlar !== []) {
                $s->fromArray($satirlar, null, 'A2');
            }
            for ($c = 1; $c <= count($basliklar); $c++) {
                $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c);
                $s->getColumnDimension($col)->setAutoSize(true);
            }
        };

        // 1) Hastane Yönetimi
        $s1 = [];
        foreach ((array) ($b1['hastane_yonetimi'] ?? []) as $i => $y) {
            $s1[] = [$y['no'] ?? ($i + 1), $y['ad_soyad'] ?? '', $y['gorev'] ?? ''];
        }
        $ekleSayfa('01_Hastane_Yonetimi', ['No', 'Ad Soyad', 'Görevi'], $s1, true);

        // 2) Tablo 3 Fiziki
        $s2 = [];
        foreach ((array) ($b1['tablo3_fiziki']['binalar'] ?? []) as $b) {
            $s2[] = [$b['ad'] ?? '', $b['kat'] ?? 0, $b['taban_m2'] ?? 0, $b['oturum_m2'] ?? 0, $b['kapali_m2'] ?? 0, $b['asansor'] ?? 0, $b['yuruyen_merdiven'] ?? 0];
        }
        $ekleSayfa('02_Tablo3_Binalar', ['Bina Adı', 'Kat', 'Taban (m²)', 'Oturum (m²)', 'Kapalı Alan (m²)', 'Asansör', 'Yürüyen Merdiven'], $s2);

        // 3) Blok Yatak & Poliklinik
        $s3 = [];
        foreach ((array) ($b1['blok_dagilimi'] ?? []) as $bl) {
            $s3[] = [$bl['blok'] ?? '', $bl['toplam_yatak'] ?? 0, $bl['ybu_yatak'] ?? 0, $bl['klinik_yatak'] ?? 0, $bl['oda_sayisi'] ?? 0, $bl['tek_oda'] ?? 0, $bl['cift_oda'] ?? 0, $bl['poliklinik_oda'] ?? 0];
        }
        $ekleSayfa('03_Blok_Yatak_Poliklinik', ['Blok / Hastane', 'Toplam Yatak', 'YBÜ Yatak', 'Klinik Yatak', 'Oda Sayısı', '1 Yataklı Oda', '2 Yataklı Oda', 'Poliklinik Oda'], $s3);

        // 4) Ameliyathaneler
        $s4 = [];
        foreach ((array) ($b1['ameliyathaneler'] ?? []) as $a) {
            $s4[] = [$a['ad'] ?? '', $a['toplam_oda'] ?? 0, $a['aktif'] ?? 0, $a['pasif'] ?? 0, $a['bina_kanat'] ?? '', $a['kat'] ?? ''];
        }
        $ekleSayfa('04_Ameliyathaneler', ['Ameliyathane', 'Toplam', 'Aktif', 'Pasif', 'Bina / Kanat', 'Kat'], $s4);

        // 5) Yoğun Bakımlar
        $s5 = [];
        foreach ((array) ($b1['yogun_bakimlar'] ?? []) as $y) {
            $s5[] = [$y['adi'] ?? '', $y['seviye'] ?? '', $y['konum'] ?? '', $y['yatak'] ?? 0, $y['ventilator'] ?? 0];
        }
        $ekleSayfa('05_Yogun_Bakimlar', ['Yoğun Bakım Adı', 'Seviyesi', 'Bulunduğu Yer', 'Yatak Sayısı', 'Ventilatör'], $s5);

        // 6) Su Depoları
        $s6 = [];
        foreach ((array) ($b1['su_depolari'] ?? []) as $st) {
            $s6[] = [$st['no'] ?? '', $st['bina'] ?? '', $st['depo'] ?? '', $st['tur'] ?? '', $st['kapasite_m3'] ?? 0];
        }
        $ekleSayfa('06_Su_Depolari', ['No', 'Bina', 'Depo', 'Tür', 'Kapasite (m³)'], $s6);

        // 7) KBRN Ünitesi
        $s7 = [];
        foreach ((array) ($b1['kbrn_unitesi'] ?? []) as $k => $v) {
            $s7[] = [$k, (string) $v];
        }
        $ekleSayfa('07_KBRN_Unitesi', ['Parametre', 'Mevcut Durum'], $s7);

        // 8) 92 Asansör
        $s8 = [];
        foreach ((array) ($b1['asansorler'] ?? []) as $as) {
            $s8[] = [$as['blok'] ?? '', $as['asansor_no'] ?? '', $as['mac_tel'] ?? '', $as['seri_no'] ?? '', $as['kimlik_no'] ?? '', $as['mahal'] ?? '', $as['gorevi'] ?? '', $as['katlar'] ?? ''];
        }
        $ekleSayfa('08_Asansorler_92', ['Blok', 'Asansör No', 'Mac / Tel', 'Seri No', 'Kimlik No', 'Mahal', 'Görevi', 'Çalıştığı Katlar'], $s8);

        $tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hap_bolum1_'.uniqid('', true).'.xlsx';
        (new Xlsx($kitap))->save($tmp);

        return [
            'yol' => $tmp,
            'indir_ad' => "HAP_{$py}_Bolum1_Tablolar.xlsx",
        ];
    }
}
