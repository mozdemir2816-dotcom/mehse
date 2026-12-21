<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * HAP Modül 4: Hastane Araç Filosu (8 Araç + 13 Şoför + 13 Hastane İçi Araç)
 * Muayene/Sigorta Takibi & Kan Transfüzyon Merkezi Kritik Stok Eşikleri.
 */
class HapFiloVeKanServisi
{
    /** @return array<string, mixed> */
    public static function analiz(array $veri): array
    {
        $bugun = Carbon::now('Europe/Istanbul')->startOfDay();
        $filo = (array) ($veri['arac_filosu'] ?? []);
        $araclar = (array) ($filo['araclar'] ?? []);
        $soforler = (array) ($filo['soforler'] ?? []);
        $icAraclar = (array) ($filo['ic_araclar'] ?? []);

        $aracSatir = [];
        $uyariliArac = 0;
        $ambulansSayi = 0;

        foreach ($araclar as $idx => $a) {
            if (str_contains(mb_strtolower((string) ($a['arac_adi'] ?? '').' '.($a['kullanim_amaci'] ?? '')), 'ambulans')) {
                $ambulansSayi++;
            }
            $durum = 'ok';
            $etiket = 'Güncel';
            $minKalan = null;
            foreach (['muayene_bitis', 'sigorta_bitis'] as $alan) {
                $t = trim((string) ($a[$alan] ?? ''));
                if ($t === '') {
                    continue;
                }
                try {
                    $k = (int) $bugun->diffInDays(Carbon::parse($t, 'Europe/Istanbul')->startOfDay(), false);
                    $minKalan = $minKalan === null ? $k : min($minKalan, $k);
                } catch (\Throwable) {
                }
            }
            if ($minKalan === null) {
                $durum = 'warn';
                $etiket = 'Tarih Girilmedi';
            } elseif ($minKalan < 0) {
                $durum = 'err';
                $etiket = abs($minKalan).' gün geçti';
                $uyariliArac++;
            } elseif ($minKalan <= 30) {
                $durum = 'warn';
                $etiket = $minKalan.' gün kaldı';
                $uyariliArac++;
            } else {
                $etiket = 'Güncel ('.$minKalan.'g)';
            }

            $aracSatir[] = $a + ['index' => $idx, 'durum' => $durum, 'etiket' => $etiket];
        }

        $icToplam = array_sum(array_map(fn ($x) => (int) ($x['miktar'] ?? 0), $icAraclar));

        // Kan Transfüzyon Merkezi analizi
        $kan = (array) ($veri['kan_merkezi_stok'] ?? []);
        $gruplar = (array) ($kan['gruplar'] ?? []);
        $erEsik = 0;
        $erMevcut = 0;
        $tdpEsik = 0;
        $tdpMevcut = 0;
        $krEsik = 0;
        $krMevcut = 0;
        $kritikAlti = [];

        foreach ($gruplar as $g) {
            $ee = (int) ($g['eritrosit_esik'] ?? 0);
            $em = (int) ($g['eritrosit_mevcut'] ?? 0);
            $te = (int) ($g['tdp_esik'] ?? 0);
            $tm = (int) ($g['tdp_mevcut'] ?? 0);
            $ke = (int) ($g['kriyo_esik'] ?? 0);
            $km = (int) ($g['kriyo_mevcut'] ?? 0);

            $erEsik += $ee;
            $erMevcut += $em;
            $tdpEsik += $te;
            $tdpMevcut += $tm;
            $krEsik += $ke;
            $krMevcut += $km;

            $ad = (string) ($g['grup'] ?? '');
            if ($em < $ee) {
                $kritikAlti[] = "{$ad} Eritrosit ({$em}/{$ee})";
            }
            if ($tm < $te) {
                $kritikAlti[] = "{$ad} TDP ({$tm}/{$te})";
            }
            if ($km < $ke) {
                $kritikAlti[] = "{$ad} Kriyopresipitat ({$km}/{$ke})";
            }
        }

        return [
            'filo' => [
                'arac_toplam' => count($araclar),
                'ambulans' => $ambulansSayi,
                'sofor_toplam' => count($soforler),
                'ic_arac_toplam' => $icToplam,
                'uyarili_arac' => $uyariliArac,
                'arac_satirlar' => $aracSatir,
            ],
            'kan' => [
                'eritrosit_esik' => $erEsik,
                'eritrosit_mevcut' => $erMevcut,
                'tdp_esik' => $tdpEsik,
                'tdp_mevcut' => $tdpMevcut,
                'kriyo_esik' => $krEsik,
                'kriyo_mevcut' => $krMevcut,
                'kritik_alti' => $kritikAlti,
            ],
        ];
    }

    /** @return array{yol: string, indir_ad: string} */
    public static function raporPdfUret(array $veri, bool $kvkkMaskeli = false): array
    {
        $py = (string) ($veri['yillik_ayarlar']['plan_yili'] ?? '2027');
        $analiz = self::analiz($veri);

        $pdf = Pdf::loadView('pdf.hap-filo-kan-raporu', [
            'veri' => $veri,
            'analiz' => $analiz,
            'kvkk' => $kvkkMaskeli,
            'tarih' => now()->timezone('Europe/Istanbul')->format('d.m.Y'),
        ])->setPaper('a4', 'portrait');

        $tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hap_m4_'.uniqid('', true).'.pdf';
        file_put_contents($tmp, $pdf->output());

        $ek = $kvkkMaskeli ? '_KVKK' : '';

        return [
            'yol' => $tmp,
            'indir_ad' => "HAP_{$py}_Arac_Filosu_ve_Kan_Merkezi{$ek}.pdf",
        ];
    }

    /** @return array{yol: string, indir_ad: string} */
    public static function excelUret(array $veri): array
    {
        ExcelBellek::artir();
        $py = (string) ($veri['yillik_ayarlar']['plan_yili'] ?? '2027');
        $filo = (array) ($veri['arac_filosu'] ?? []);
        $kan = (array) ($veri['kan_merkezi_stok'] ?? []);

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

        $ekle('01_Arac_Filosu', ['Araç Adı', 'Plaka', 'Kullanım Amacı', 'Muayene Bitiş', 'Sigorta Bitiş'], array_map(fn ($a) => [
            $a['arac_adi'] ?? '', $a['plaka'] ?? '', $a['kullanim_amaci'] ?? '', $a['muayene_bitis'] ?? '', $a['sigorta_bitis'] ?? '',
        ], (array) ($filo['araclar'] ?? [])), true);

        $ekle('02_Sofor_Listesi', ['Sıra', 'Ad Soyad', 'Mezuniyet', 'Meslek', 'Telefon', 'Ehliyet'], array_map(fn ($s) => [
            $s['sira'] ?? '', $s['ad_soyad'] ?? '', $s['mezuniyet'] ?? '', $s['meslek'] ?? '', $s['telefon'] ?? '', $s['ehliyet'] ?? '',
        ], (array) ($filo['soforler'] ?? [])));

        $ekle('03_Hastane_Ici_Araclar', ['Araç Türü', 'Miktar'], array_map(fn ($i) => [
            $i['arac'] ?? '', (int) ($i['miktar'] ?? 0),
        ], (array) ($filo['ic_araclar'] ?? [])));

        $ekle('04_Kan_Merkezi_Stok', ['Kan Grubu', 'Eritrosit Eşik', 'Eritrosit Mevcut', 'TDP Eşik', 'TDP Mevcut', 'Kriyo Eşik', 'Kriyo Mevcut'], array_map(fn ($g) => [
            $g['grup'] ?? '', (int) ($g['eritrosit_esik'] ?? 0), (int) ($g['eritrosit_mevcut'] ?? 0),
            (int) ($g['tdp_esik'] ?? 0), (int) ($g['tdp_mevcut'] ?? 0),
            (int) ($g['kriyo_esik'] ?? 0), (int) ($g['kriyo_mevcut'] ?? 0),
        ], (array) ($kan['gruplar'] ?? [])));

        $tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hap_m4_'.uniqid('', true).'.xlsx';
        (new Xlsx($kitap))->save($tmp);

        return [
            'yol' => $tmp,
            'indir_ad' => "HAP_{$py}_Arac_Filosu_ve_Kan_Merkezi.xlsx",
        ];
    }
}
