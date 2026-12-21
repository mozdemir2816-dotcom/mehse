<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * HAP Modül 3: Yapısal & Yapısal Olmayan Risk Azaltma (YORA — EK 1-C Form-48 & Form-49)
 * ve Kritik Altyapı Periyodik Bakım / Test / NDK Radyasyon Lisansı / KBRN & Stok SKT Takibi.
 */
class HapYoraVeBakimServisi
{
    public const YORA_KATEGORILER = [
        'Yapısal (Form-48)',
        'Tıbbi Cihaz & Monitör Sabitleme',
        'Dolap, Raf & Arşiv Sabitleme',
        'O₂ / Medikal Gaz Tüpü Sabitleme',
        'Sunucu / BT / Laboratuvar Ekipmanı',
        'Tavan, Aydınlatma & Cam Güvenliği',
    ];

    public const BAKIM_KATEGORILER = [
        'Asansör Yıllık Muayene (92 Adet)',
        'Jeneratör & UPS Yük Testi',
        'Yangın Söndürme (FM-200 & Tüp)',
        'Su Deposu 6 Aylık Temizlik / Klorlama',
        'NDK / TENMAK Radyasyon Lisansı',
        'KBRN / İlaç / Gıda / KKD SKT',
        'Trafo & Topraklama / Paratoner',
    ];

    /** @return array<string, mixed> */
    public static function analiz(array $veri): array
    {
        $bugun = Carbon::now('Europe/Istanbul')->startOfDay();

        // 1) YORA (Form-48 & Form-49) analizi
        $yoraHam = (array) ($veri['yora_kayitlari'] ?? []);
        $yoraTamam = 0;
        $yoraKritik = 0;
        foreach ($yoraHam as $y) {
            $st = (string) ($y['durum'] ?? 'Planlandı');
            if ($st === 'Tamamlandı') {
                $yoraTamam++;
            } elseif ($st === 'Kritik') {
                $yoraKritik++;
            }
        }
        $yoraToplam = count($yoraHam);
        $yoraYuzde = $yoraToplam > 0 ? (int) round(($yoraTamam / $yoraToplam) * 100) : 0;

        // 2) Kritik Altyapı Periyodik Bakım / Test / Lisans / SKT analizi
        $bakimHam = (array) ($veri['periyodik_bakim_skt'] ?? []);
        $bakimSatirlar = [];
        $gecikmis = 0;
        $yaklasan = 0;
        $guncel = 0;

        foreach ($bakimHam as $idx => $b) {
            $sonrakiStr = trim((string) ($b['sonraki_tarih'] ?? ''));
            $kalanGun = null;
            $durum = 'belirsiz';
            $etiket = 'Tarih Girilmedi';
            if ($sonrakiStr !== '') {
                try {
                    $sonraki = Carbon::parse($sonrakiStr, 'Europe/Istanbul')->startOfDay();
                    $kalanGun = (int) $bugun->diffInDays($sonraki, false);
                    if ($kalanGun < 0) {
                        $durum = 'err';
                        $etiket = abs($kalanGun).' gün gecikti';
                        $gecikmis++;
                    } elseif ($kalanGun <= 60) {
                        $durum = 'warn';
                        $etiket = $kalanGun.' gün kaldı';
                        $yaklasan++;
                    } else {
                        $durum = 'ok';
                        $etiket = 'Güncel ('.$kalanGun.' gün)';
                        $guncel++;
                    }
                } catch (\Throwable) {
                    $durum = 'belirsiz';
                }
            }

            $bakimSatirlar[] = $b + [
                'index' => $idx,
                'kalan_gun' => $kalanGun,
                'durum' => $durum,
                'etiket' => $etiket,
            ];
        }

        return [
            'yora' => [
                'toplam' => $yoraToplam,
                'tamamlanan' => $yoraTamam,
                'acik' => $yoraToplam - $yoraTamam,
                'kritik' => $yoraKritik,
                'yuzde' => $yoraYuzde,
            ],
            'bakim' => [
                'toplam' => count($bakimHam),
                'gecikmis' => $gecikmis,
                'yaklasan' => $yaklasan,
                'guncel' => $guncel,
                'satirlar' => $bakimSatirlar,
            ],
        ];
    }

    /** @return array{yol: string, indir_ad: string} */
    public static function raporPdfUret(array $veri, string $tip = 'tumu'): array
    {
        $py = (string) ($veri['yillik_ayarlar']['plan_yili'] ?? '2027');
        $analiz = self::analiz($veri);

        $pdf = Pdf::loadView('pdf.hap-yora-bakim-raporu', [
            'veri' => $veri,
            'analiz' => $analiz,
            'tip' => $tip,
            'tarih' => now()->timezone('Europe/Istanbul')->format('d.m.Y'),
        ])->setPaper('a4', 'portrait');

        $tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hap_m3_'.uniqid('', true).'.pdf';
        file_put_contents($tmp, $pdf->output());

        $adMap = [
            'form48_49' => "HAP_{$py}_EK1C_Form48_49_YORA_Raporu.pdf",
            'bakim_skt' => "HAP_{$py}_Altyapi_Periyodik_Bakim_NDK_SKT.pdf",
        ];

        return [
            'yol' => $tmp,
            'indir_ad' => $adMap[$tip] ?? "HAP_{$py}_YORA_ve_Periyodik_Bakim_SKT_Paketi.pdf",
        ];
    }

    /** @return array{yol: string, indir_ad: string} */
    public static function excelUret(array $veri): array
    {
        ExcelBellek::artir();
        $py = (string) ($veri['yillik_ayarlar']['plan_yili'] ?? '2027');
        $analiz = self::analiz($veri);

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

        $s1 = array_map(fn ($y) => [
            $y['blok_birim'] ?? '', $y['kategori'] ?? '', $y['risk_sorun'] ?? '',
            $y['onlem_sabitleme'] ?? '', $y['sorumlu'] ?? '', $y['termin'] ?? '', $y['durum'] ?? '',
        ], (array) ($veri['yora_kayitlari'] ?? []));
        $ekle('01_YORA_Form48_49', ['Blok / Birim', 'Kategori', 'Tespit Edilen Risk / Sorun', 'Alınan Önlem / Sabitleme', 'Sorumlu', 'Termin', 'Durum'], $s1, true);

        $s2 = array_map(fn ($b) => [
            $b['kod'] ?? '', $b['kategori'] ?? '', $b['ekipman_sistem'] ?? '',
            $b['periyot'] ?? '', $b['sorumlu_birim'] ?? '', $b['son_tarih'] ?? '',
            $b['sonraki_tarih'] ?? '', $b['etiket'] ?? '', $b['not'] ?? '',
        ], $analiz['bakim']['satirlar']);
        $ekle('02_Periyodik_Bakim_SKT', ['Kod', 'Kategori', 'Ekipman / Sistem / Lisans', 'Periyot', 'Sorumlu Birim', 'Son Test/Bakım', 'Sonraki Tarih/SKT', 'Durum', 'Not'], $s2);

        $tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hap_m3_'.uniqid('', true).'.xlsx';
        (new Xlsx($kitap))->save($tmp);

        return [
            'yol' => $tmp,
            'indir_ad' => "HAP_{$py}_YORA_ve_Periyodik_Bakim_SKT.xlsx",
        ];
    }
}
