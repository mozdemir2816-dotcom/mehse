<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

/**
 * HAP Modül 2: İK Personel & Branş İstatistikleri (8.1.26–8.1.28),
 * 6 Aylık (Temmuz / Ocak — Yön. Md. 15) İK Excel İçe Aktarma,
 * Bozuk/Eksik GSM Yakalama ve KVKK Maskeli Personel Excel Üretici.
 */
class HapIkPersonelServisi
{
    /** @return array<string, mixed> */
    public static function ozet(array $veri): array
    {
        $ik = (array) ($veri['ik_personel_tablolari'] ?? []);
        $ozet = (array) ($ik['ozet_dagilim'] ?? []);
        $hekim = (array) ($ik['hekim_branslar'] ?? []);
        $hekimDisi = (array) ($ik['hekim_disi'] ?? []);
        $gih = (array) ($ik['gih_personel'] ?? []);
        $isci = (array) ($ik['surekli_isci'] ?? []);

        $kamuTop = 0;
        $issTop = 0;
        foreach ($ozet as $o) {
            $a = (int) ($o['adet'] ?? 0);
            if (($o['grup'] ?? 'Kamu') === 'İSS / Firma') {
                $issTop += $a;
            } else {
                $kamuTop += $a;
            }
        }

        $hekimTop = array_sum(array_map(fn ($r) => (int) ($r['aktif'] ?? 0), $hekim));
        $hekimDisiTop = array_sum(array_map(fn ($r) => (int) ($r['aktif'] ?? 0), $hekimDisi));
        $gihTop = array_sum(array_map(fn ($r) => (int) ($r['aktif'] ?? 0), $gih));
        $isciTop = array_sum(array_map(fn ($r) => (int) ($r['aktif'] ?? 0), $isci));

        $pe = (array) ($veri['personel_ve_envanter'] ?? []);
        $panelToplam = (int) ($pe['personel_genel_toplam'] ?? 0);
        $genelTop = $kamuTop + $issTop;

        return [
            'kamu_toplam' => $kamuTop,
            'iss_toplam' => $issTop,
            'genel_toplam' => $genelTop,
            'hekim_toplam' => $hekimTop,
            'hekim_satir' => count($hekim),
            'hekim_disi_toplam' => $hekimDisiTop,
            'hekim_disi_satir' => count($hekimDisi),
            'gih_toplam' => $gihTop,
            'isci_toplam' => $isciTop,
            'panel_uyumlu' => $genelTop === $panelToplam,
            'panel_toplam' => $panelToplam,
        ];
    }

    /**
     * 5 sekmeli İK Personel & Branş Excel şablonunu dışa aktarır.
     *
     * @return array{yol: string, indir_ad: string}
     */
    public static function ikExcelUret(array $veri): array
    {
        ExcelBellek::artir();
        $py = (string) ($veri['yillik_ayarlar']['plan_yili'] ?? '2027');
        $ik = (array) ($veri['ik_personel_tablolari'] ?? []);

        $kitap = new Spreadsheet;
        $stil = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F294A']],
        ];

        $ekle = function (string $ad, array $baslik, array $satirlar, bool $ilk = false) use ($kitap, $stil): void {
            $s = $ilk ? $kitap->getActiveSheet() : $kitap->createSheet();
            $s->setTitle($ad);
            $s->fromArray($baslik, null, 'A1');
            $son = Coordinate::stringFromColumnIndex(count($baslik));
            $s->getStyle("A1:{$son}1")->applyFromArray($stil);
            if ($satirlar !== []) {
                $s->fromArray($satirlar, null, 'A2');
            }
            for ($c = 1; $c <= count($baslik); $c++) {
                $s->getColumnDimension(Coordinate::stringFromColumnIndex($c))->setAutoSize(true);
            }
        };

        $ekle(
            '01_Personel_Ozet',
            ['Ünvan / Kadro', 'Grup (Kamu / İSS / Firma)', 'Adet'],
            array_map(fn ($r) => [$r['unvan'] ?? '', $r['grup'] ?? 'Kamu', (int) ($r['adet'] ?? 0)], (array) ($ik['ozet_dagilim'] ?? [])),
            true
        );

        $ekle(
            '02_Hekim_Branslar',
            ['Uzmanlık / Branş', 'Unvan', 'Aktif'],
            array_map(fn ($r) => [$r['brans'] ?? '', $r['unvan'] ?? '', (int) ($r['aktif'] ?? 0)], (array) ($ik['hekim_branslar'] ?? []))
        );

        $ekle(
            '03_Hekim_Disi_Saglik',
            ['Branş', 'Unvan', 'Aktif'],
            array_map(fn ($r) => [$r['brans'] ?? '', $r['unvan'] ?? '', (int) ($r['aktif'] ?? 0)], (array) ($ik['hekim_disi'] ?? []))
        );

        $ekle(
            '04_GIH_THS',
            ['Görev', 'Unvan', 'Aktif'],
            array_map(fn ($r) => [$r['brans'] ?? '', $r['unvan'] ?? '', (int) ($r['aktif'] ?? 0)], (array) ($ik['gih_personel'] ?? []))
        );

        $ekle(
            '05_Surekli_Isci',
            ['Alan', 'Kadro', 'Aktif'],
            array_map(fn ($r) => [$r['brans'] ?? '', $r['unvan'] ?? '', (int) ($r['aktif'] ?? 0)], (array) ($ik['surekli_isci'] ?? []))
        );

        $tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hap_ik_'.uniqid('', true).'.xlsx';
        (new Xlsx($kitap))->save($tmp);

        return [
            'yol' => $tmp,
            'indir_ad' => "HAP_{$py}_IK_Personel_ve_Brans_Sablonu.xlsx",
        ];
    }

    /**
     * 5 sekmeli İK İstatistik Excel dosyasını okur, istatistik tablolarını ve
     * personel_ve_envanter özet sayılarını otomatik günceller.
     *
     * @return array{veri: array<string, mixed>, ozet_mesaj: string}
     */
    public static function ikIstatistikExcelIceAktar(string $xlsxYol, array $veri): array
    {
        if (! is_file($xlsxYol)) {
            throw new RuntimeException('Yüklenen Excel dosyası bulunamadı.');
        }

        ExcelBellek::artir();
        $kitap = IOFactory::load($xlsxYol);
        $ik = (array) ($veri['ik_personel_tablolari'] ?? []);
        $guncellenen = [];

        if ($kitap->sheetNameExists('01_Personel_Ozet')) {
            $rows = [];
            foreach ($kitap->getSheetByName('01_Personel_Ozet')->toArray(null, true, false, false) as $i => $r) {
                if ($i === 0) {
                    continue;
                }
                $unv = trim((string) ($r[0] ?? ''));
                if ($unv === '' || str_contains(mb_strtolower($unv), 'toplam')) {
                    continue;
                }
                $grup = str_contains(mb_strtolower((string) ($r[1] ?? '')), 'iss') || str_contains(mb_strtolower((string) ($r[1] ?? '')), 'firma')
                    ? 'İSS / Firma'
                    : 'Kamu';
                $rows[] = ['unvan' => $unv, 'grup' => $grup, 'adet' => (int) ($r[2] ?? 0)];
            }
            if ($rows !== []) {
                $ik['ozet_dagilim'] = $rows;
                $guncellenen[] = 'Özet ('.count($rows).' satır)';
            }
        }

        $tabloMap = [
            '02_Hekim_Branslar' => ['hekim_branslar', 'Hekim Branş'],
            '03_Hekim_Disi_Saglik' => ['hekim_disi', 'Hekim Dışı'],
            '04_GIH_THS' => ['gih_personel', 'GİH/THS'],
            '05_Surekli_Isci' => ['surekli_isci', 'Sürekli İşçi'],
        ];

        foreach ($tabloMap as $sheetAd => [$alan, $etiket]) {
            if (! $kitap->sheetNameExists($sheetAd)) {
                continue;
            }
            $rows = [];
            foreach ($kitap->getSheetByName($sheetAd)->toArray(null, true, false, false) as $i => $r) {
                if ($i === 0) {
                    continue;
                }
                $b = trim((string) ($r[0] ?? ''));
                if ($b === '' || str_contains(mb_strtolower($b), 'toplam')) {
                    continue;
                }
                $rows[] = [
                    'brans' => $b,
                    'unvan' => trim((string) ($r[1] ?? '')),
                    'aktif' => (int) ($r[2] ?? 0),
                ];
            }
            if ($rows !== []) {
                $ik[$alan] = $rows;
                $guncellenen[] = "{$etiket} (".count($rows).' satır)';
            }
        }

        if ($guncellenen === []) {
            throw new RuntimeException('Excel içinde beklenen İK istatistik sekmeleri (01_Personel_Ozet .. 05_Surekli_Isci) bulunamadı.');
        }

        $ik['sayim_tarihi'] = now()->timezone('Europe/Istanbul')->format('d.m.Y');
        $veri['ik_personel_tablolari'] = $ik;
        $veri = self::ozetiEnvantereEsitle($veri);

        return [
            'veri' => $veri,
            'ozet_mesaj' => implode(', ', $guncellenen).' güncellendi ve Sekme 5 toplamlarına eşitlendi.',
        ];
    }

    /** İK tablolarındaki güncel toplamları Sekme 5 (personel_ve_envanter) alanlarına eşitler. */
    public static function ozetiEnvantereEsitle(array $veri): array
    {
        $oz = self::ozet($veri);
        if ($oz['genel_toplam'] > 0) {
            $veri['personel_ve_envanter']['kamu_personeli_toplam'] = $oz['kamu_toplam'];
            $veri['personel_ve_envanter']['iss_firma_personeli'] = $oz['iss_toplam'];
            $veri['personel_ve_envanter']['personel_genel_toplam'] = $oz['genel_toplam'];
        }
        if ($oz['hekim_toplam'] > 0) {
            $veri['personel_ve_envanter']['hekim_toplam'] = $oz['hekim_toplam'];
        }
        if ($oz['hekim_disi_toplam'] > 0) {
            $veri['personel_ve_envanter']['hekim_disi_saglik_toplam'] = $oz['hekim_disi_toplam'];
        }
        if (! empty($veri['ik_personel_tablolari']['sayim_tarihi'])) {
            $veri['yillik_ayarlar']['personel_sayim_tarihi'] = (string) $veri['ik_personel_tablolari']['sayim_tarihi'];
        }

        return $veri;
    }

    /**
     * İK'dan gelen ham Personel İletişim Excel'ini (Bölüm 5 / EK 4-M) tarar:
     * - Hatalı / eksik GSM numaralarını (10 haneli 5XX... olmayan) tek tek yakalar,
     * - Dış paylaşım için KVKK maskeli yeni Excel dosyası üretir.
     *
     * @return array{
     *   toplam_satir: int,
     *   gecerli_gsm: int,
     *   eksik_gsm: int,
     *   hatali_gsm: array<int, array{satir: int, ad: string, ham_tel: string, neden: string}>,
     *   kvkk_yol: string,
     *   kvkk_ad: string
     * }
     */
    public static function gsmDenetleVeKvkkExcelUret(string $xlsxYol, string $planYili = '2027'): array
    {
        if (! is_file($xlsxYol)) {
            throw new RuntimeException('Yüklenen personel iletişim Excel dosyası bulunamadı.');
        }

        ExcelBellek::artir();
        $kitap = IOFactory::load($xlsxYol);
        $sayfa = $kitap->getActiveSheet();
        $satirlar = $sayfa->toArray(null, true, false, false);

        if (count($satirlar) < 2) {
            throw new RuntimeException('Excel dosyasında başlık ve veri satırı bulunamadı.');
        }

        $basliklar = array_map(fn ($h) => mb_strtolower(trim((string) $h)), $satirlar[0]);
        $telSutunlar = [];
        $adSutun = 0;
        $adresSutunlar = [];
        $mailSutunlar = [];

        foreach ($basliklar as $col => $h) {
            if (preg_match('/(tel|gsm|cep|mobil|numara)/u', $h)) {
                $telSutunlar[] = $col;
            }
            if (preg_match('/(ad\s*soyad|isim|personel)/u', $h)) {
                $adSutun = $col;
            }
            if (preg_match('/(adres|ikamet|mahalle)/u', $h)) {
                $adresSutunlar[] = $col;
            }
            if (preg_match('/(mail|posta)/u', $h)) {
                $mailSutunlar[] = $col;
            }
        }

        $toplam = 0;
        $gecerli = 0;
        $eksik = 0;
        $hatali = [];

        foreach ($satirlar as $idx => $r) {
            if ($idx === 0) {
                continue;
            }
            $dolu = implode('', array_map(fn ($v) => trim((string) $v), $r));
            if ($dolu === '') {
                continue;
            }
            $toplam++;
            $ad = trim((string) ($r[$adSutun] ?? ('Satır '.($idx + 1))));

            // Telefon denetimi & KVKK maskeleme
            $satirTelBulundu = false;
            foreach ($telSutunlar as $col) {
                $ham = trim((string) ($r[$col] ?? ''));
                if ($ham === '') {
                    continue;
                }
                $satirTelBulundu = true;
                $rakam = preg_replace('/\D+/', '', $ham);
                if (str_starts_with($rakam, '90') && strlen($rakam) === 12) {
                    $rakam = substr($rakam, 2);
                } elseif (str_starts_with($rakam, '0') && strlen($rakam) === 11) {
                    $rakam = substr($rakam, 1);
                }

                if (strlen($rakam) === 10 && str_starts_with($rakam, '5')) {
                    $gecerli++;
                } else {
                    if (count($hatali) < 200) {
                        $hatali[] = [
                            'satir' => $idx + 1,
                            'ad' => $ad,
                            'ham_tel' => $ham,
                            'neden' => strlen($rakam).' hane (5XX ile başlayan 10 hane olmalı)',
                        ];
                    }
                }
                $sayfa->setCellValue(Coordinate::stringFromColumnIndex($col + 1).($idx + 1), '0(5XX) XXX XX XX [KVKK]');
            }

            if (! $satirTelBulundu && $telSutunlar !== []) {
                $eksik++;
            }

            foreach ($adresSutunlar as $col) {
                if (trim((string) ($r[$col] ?? '')) !== '') {
                    $sayfa->setCellValue(Coordinate::stringFromColumnIndex($col + 1).($idx + 1), '[KVKK GİZLİ ADRES]');
                }
            }

            foreach ($mailSutunlar as $col) {
                $m = trim((string) ($r[$col] ?? ''));
                if ($m !== '' && ! str_contains(mb_strtolower($m), 'bursasehir@saglik.gov.tr')) {
                    $sayfa->setCellValue(Coordinate::stringFromColumnIndex($col + 1).($idx + 1), '[KVKK GİZLİ E-POSTA]');
                }
            }
        }

        $tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hap_ik_kvkk_'.uniqid('', true).'.xlsx';
        (new Xlsx($kitap))->save($tmp);

        return [
            'toplam_satir' => $toplam,
            'gecerli_gsm' => $gecerli,
            'eksik_gsm' => $eksik,
            'hatali_gsm' => $hatali,
            'kvkk_yol' => $tmp,
            'kvkk_ad' => "HAP_{$planYili}_Personel_Listesi_KVKK_MASKELI.xlsx",
        ];
    }

    /** @return array{yol: string, indir_ad: string} */
    public static function ikPdfUret(array $veri): array
    {
        $py = (string) ($veri['yillik_ayarlar']['plan_yili'] ?? '2027');
        $pdf = Pdf::loadView('pdf.hap-ik-personel-raporu', [
            'veri' => $veri,
            'ik' => (array) ($veri['ik_personel_tablolari'] ?? []),
            'ozet' => self::ozet($veri),
            'tarih' => now()->timezone('Europe/Istanbul')->format('d.m.Y'),
        ])->setPaper('a4', 'portrait');

        $tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hap_ik_pdf_'.uniqid('', true).'.pdf';
        file_put_contents($tmp, $pdf->output());

        return [
            'yol' => $tmp,
            'indir_ad' => "HAP_{$py}_IK_Personel_ve_Brans_Dagilimi.pdf",
        ];
    }
}
