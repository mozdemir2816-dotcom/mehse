<?php

namespace App\Support;

use App\Models\Firma;
use App\Models\JsaSablonu;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * JSA / İş Yapım Metodu (RAMS) PDF ve çok sekmeli Excel (.xlsx) üretimi.
 * 3 çıktı modu: 'ikisi' (İş Yapım Metodu + JSA), 'metot' (Yalnız İş Yapım Metodu), 'jsa' (Yalnız JSA).
 */
class JsaUretici
{
    public static function pdf(JsaSablonu $sablon, ?Firma $firma = null, bool $imzali = true, ?string $belgeTuru = null): StreamedResponse
    {
        $mod = static::modCoz($sablon, $belgeTuru);

        $pdf = Pdf::loadView('pdf.jsa', [
            'sablon' => $sablon,
            'firma' => $firma,
            // "Hazırlayan" imza satırı firmaya atanmış İSG Uzmanı'ndan doldurulur.
            'uzman' => $firma?->igu,
            'imzali' => $imzali,
            'belgeTuru' => $mod,
        ])->setPaper('a4', 'landscape');

        $onek = match ($mod) {
            'metot' => 'is-yapim-metodu-',
            'ikisi' => 'rams-jsa-',
            default => 'jsa-',
        };
        $ad = $onek.Str::slug($sablon->baslik ?: 'ise-ozgu-risk')
            .($firma ? '-'.Str::slug($firma->unvan) : '').'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $ad);
    }

    /**
     * Kütüphaneden seçilen birden çok JSA'yı TEK PDF'te birleştirir (her analiz
     * kendi sayfasında).
     *
     * @param  iterable<int, JsaSablonu>  $sablonlar
     */
    public static function topluPdf(iterable $sablonlar, ?Firma $firma = null, bool $imzali = true): StreamedResponse
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(app()->runningInConsole() ? 0 : 300);
        }

        $pdf = Pdf::loadView('pdf.jsa-toplu', [
            'sablonlar' => $sablonlar,
            'firma' => $firma,
            'imzali' => $imzali,
        ])->setPaper('a4', 'landscape');

        $ad = 'jsa-toplu-'.($firma ? Str::slug($firma->unvan) : 'genel').'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $ad);
    }

    /**
     * Çok sekmeli İş Yapım Metodu + JSA (RAMS) Excel (.xlsx) çıktısı.
     */
    public static function excel(JsaSablonu $sablon, ?Firma $firma = null, ?string $belgeTuru = null): StreamedResponse
    {
        ExcelBellek::artir();
        $mod = static::modCoz($sablon, $belgeTuru);
        $rams = $sablon->ramsMeta();

        $kitap = new Spreadsheet;
        $kenarlik = [
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => 'CBD5E1'],
                ],
            ],
        ];

        // ---- SEKME 1: KÜNYE VE HAZIRLIK ----
        $s1 = $kitap->getActiveSheet();
        $s1->setTitle('Kunye ve Hazirlik');
        $s1->setCellValue('A1', 'MEHSE İSG · '.(JsaRamsMotoru::BELGE_TURLERI[$mod] ?? 'JSA / İş Yapım Metodu'));
        $s1->mergeCells('A1:B1');
        $s1->getStyle('A1')->getFont()->setBold(true)->setSize(12.5)->getColor()->setRGB('FFFFFF');
        $s1->getStyle('A1:B1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('0F766E');

        $kkdEtiket = collect($rams['kkd'])->map(fn ($k) => JsaRamsMotoru::KKD_LISTESI[$k] ?? $k)->implode(', ');
        $izinEtiket = collect($rams['izinler'])->map(fn ($k) => JsaRamsMotoru::IZIN_LISTESI[$k]['ad'] ?? $k)->implode(', ');

        $kunyeSatir = [
            ['İşin / Analizin Adı', $sablon->baslik],
            ['İşyeri Unvanı', $firma?->unvan ?: 'Genel Kütüphane Belgesi'],
            ['Doküman Ref / Rev / Tarih', trim(($sablon->dokuman_ref ?: '—').' / Rev: '.($sablon->revizyon ?: '00').' / '.($sablon->belge_tarihi ?: now()->format('d.m.Y')))],
            ['Kapsam', $sablon->kapsam ?: '—'],
            ['Yapılacağı Yer', $rams['yer'] ?: '—'],
            ['İş Sorumlusu / Ekip Sayısı', trim(($rams['sorumlu'] ?: '—').' / '.($rams['ekip_sayisi'] ? $rams['ekip_sayisi'].' kişi' : '—'))],
            ['Gerekli İş İzinleri', $izinEtiket ?: 'Özel izin belirtilmedi'],
            ['Koruyucu Donanım (KKD)', $kkdEtiket ?: '—'],
            ['Kullanılacak Ekipman ve Malzeme', $rams['ekipman'] ?: '—'],
            ['Acil Durumda Ne Yapılacak?', $rams['acil_durum'] ?: '—'],
        ];
        $r = 3;
        foreach ($kunyeSatir as [$k, $v]) {
            $s1->setCellValue("A{$r}", $k);
            $s1->setCellValue("B{$r}", (string) $v);
            $s1->getStyle("A{$r}")->getFont()->setBold(true);
            $s1->getStyle("A{$r}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F0FDFA');
            $s1->getStyle("A{$r}:B{$r}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
            $r++;
        }
        $s1->getStyle('A3:B'.($r - 1))->applyFromArray($kenarlik);
        $s1->getColumnDimension('A')->setWidth(32);
        $s1->getColumnDimension('B')->setWidth(78);

        // ---- SEKME 2: İŞ YAPIM METODU ----
        if (in_array($mod, ['ikisi', 'metot'], true)) {
            $s2 = $kitap->createSheet();
            $s2->setTitle('Is Yapim Metodu');
            $s2->fromArray(['No', 'İş Adımı', 'Nasıl Yapılır?', 'Güvenlik Kuralı / Kontrol Tedbiri', 'Sorumlu'], null, 'A1');
            $s2->getStyle('A1:E1')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
            $s2->getStyle('A1:E1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1E3A8A');
            $row = 2;
            foreach (($sablon->adimlar ?? []) as $i => $a) {
                $s2->fromArray([
                    $a['sira'] ?? ($i + 1),
                    $a['is_adimi'] ?? '',
                    $a['nasil_yapilir'] ?? '—',
                    $a['kontrol_tedbirleri'] ?? '—',
                    $a['sorumlu'] ?? '—',
                ], null, "A{$row}");
                $s2->getStyle("A{$row}:E{$row}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
                $row++;
            }
            $s2->getStyle('A1:E'.max(2, $row - 1))->applyFromArray($kenarlik);
            foreach (['A' => 7, 'B' => 28, 'C' => 44, 'D' => 42, 'E' => 20] as $col => $w) {
                $s2->getColumnDimension($col)->setWidth($w);
            }
            $s2->freezePane('A2');
        }

        // ---- SEKME 3: İŞ TEHLİKE ANALİZİ (JSA) ----
        if (in_array($mod, ['ikisi', 'jsa'], true)) {
            $s3 = $kitap->createSheet();
            $s3->setTitle('Is Tehlike Analizi JSA');
            $s3->fromArray(['#', 'İş Adımı', 'Olası Tehlikeler', 'Olası Sonuç / Zarar', 'O', 'Ş', 'Başlangıç Risk', 'Kontrol Tedbirleri', 'O\'', 'Ş\'', 'Kalıntı Risk', 'Sorumlu'], null, 'A1');
            $s3->getStyle('A1:L1')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
            $s3->getStyle('A1:L1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('991B1B');
            $row = 2;
            foreach (($sablon->adimlar ?? []) as $i => $a) {
                $s3->fromArray([
                    $a['sira'] ?? ($i + 1),
                    $a['is_adimi'] ?? '',
                    $a['tehlikeler'] ?? '',
                    $a['sonuclar'] ?? '',
                    $a['bas_o'] ?? '',
                    $a['bas_s'] ?? '',
                    $a['baslangic_risk'] ?? '',
                    $a['kontrol_tedbirleri'] ?? '',
                    $a['kal_o'] ?? '',
                    $a['kal_s'] ?? '',
                    $a['kalinti_risk'] ?? '',
                    $a['sorumlu'] ?? '',
                ], null, "A{$row}");
                $s3->getStyle("A{$row}:L{$row}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
                foreach (['G' => $a['baslangic_risk'] ?? null, 'K' => $a['kalinti_risk'] ?? null] as $kol => $sev) {
                    $bg = match (JsaSablonu::riskRengi($sev)) {
                        'kritik', 'yuksek' => 'FEE2E2',
                        'orta' => 'FEF3C7',
                        'dusuk' => 'DCFCE7',
                        default => 'F8FAFC',
                    };
                    $s3->getStyle("{$kol}{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($bg);
                    $s3->getStyle("{$kol}{$row}")->getFont()->setBold(true);
                }
                $row++;
            }
            $s3->getStyle('A1:L'.max(2, $row - 1))->applyFromArray($kenarlik);
            foreach (['A' => 6, 'B' => 24, 'C' => 28, 'D' => 24, 'E' => 5, 'F' => 5, 'G' => 15, 'H' => 36, 'I' => 5, 'J' => 5, 'K' => 15, 'L' => 18] as $col => $w) {
                $s3->getColumnDimension($col)->setWidth($w);
            }
            $s3->freezePane('A2');
        }

        // ---- SEKME 4: TEBLİĞ VE İMZA ----
        $s4 = $kitap->createSheet();
        $s4->setTitle('Teblig ve Imza');
        $s4->setCellValue('A1', 'BİLGİLENDİRME VE TEBLİĞ: OKUDUM, ANLADIM, UYGULAYACAĞIM');
        $s4->mergeCells('A1:D1');
        $s4->getStyle('A1')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $s4->getStyle('A1:D1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('334155');
        $s4->fromArray(['No', 'Çalışan Adı Soyadı', 'Tarih', 'İmza'], null, 'A2');
        $s4->getStyle('A2:D2')->getFont()->setBold(true);
        $ekip = $rams['ekip_uyeleri'];
        if ($ekip === []) {
            $ekip = ['', '', '', ''];
        }
        $r4 = 3;
        foreach ($ekip as $idx => $adSoyad) {
            $s4->fromArray([$idx + 1, $adSoyad, '', ''], null, "A{$r4}");
            $s4->getRowDimension($r4)->setRowHeight(24);
            $r4++;
        }
        $s4->getStyle('A2:D'.($r4 - 1))->applyFromArray($kenarlik);
        foreach (['A' => 8, 'B' => 36, 'C' => 18, 'D' => 24] as $col => $w) {
            $s4->getColumnDimension($col)->setWidth($w);
        }

        $kitap->setActiveSheetIndex(0);
        $gecici = tempnam(sys_get_temp_dir(), 'mehse-jsa').'.xlsx';
        (new Xlsx($kitap))->save($gecici);

        $ad = 'rams-jsa-'.Str::slug($sablon->baslik ?: 'ise-ozgu-risk')
            .($firma ? '-'.Str::slug($firma->unvan) : '').'.xlsx';

        return response()->streamDownload(function () use ($gecici) {
            echo file_get_contents($gecici);
            @unlink($gecici);
        }, $ad);
    }

    public static function modCoz(JsaSablonu $sablon, ?string $istenen = null): string
    {
        if (in_array($istenen, ['ikisi', 'metot', 'jsa'], true)) {
            return $istenen;
        }

        return $sablon->ramsVarMi() ? $sablon->ramsMeta()['belge_turu'] : 'jsa';
    }
}
