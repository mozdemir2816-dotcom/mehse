<?php

namespace App\Support;

use App\Models\Firma;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Personel İSG Yetkinlik Matrisi — PDF, Word (.docx) ve 3 sekmeli Excel (.xlsx) çıktıları.
 */
class YetkinlikMatrisiUretici
{
    public static function pdf(Firma $firma, array $matris): StreamedResponse
    {
        $pdf = Pdf::loadView('pdf.yetkinlik-matrisi', [
            'firma' => $firma,
            'matris' => $matris,
            'yetkinlikler' => YetkinlikMatrisiMotoru::YETKINLIKLER,
            'tarih' => now()->format('d.m.Y'),
        ])->setPaper('a4', 'landscape');

        $dosya = 'personel-isg-yetkinlik-matrisi-'.Str::slug($firma->unvan ?: 'firma').'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $dosya, [
            'Content-Type' => 'application/pdf',
        ]);
    }

    public static function word(Firma $firma, array $matris): StreamedResponse
    {
        $word = new PhpWord;
        $word->setDefaultFontName('DejaVu Sans');
        $word->setDefaultFontSize(8.5);

        $sec = $word->addSection([
            'orientation' => 'landscape',
            'marginTop' => 550, 'marginBottom' => 550,
            'marginLeft' => 550, 'marginRight' => 550,
        ]);

        $sec->addText('PERSONEL İSG YETKİNLİK MATRİSİ & ACİL EKİP YETERLİLİK RAPORU', ['bold' => true, 'size' => 12.5, 'color' => '0F172A'], ['alignment' => Jc::CENTER]);
        $sec->addText(($firma->unvan ?: '—').' · '.$matris['rg_egitim_ozeti'].' · Tarih: '.now()->format('d.m.Y'), ['size' => 8.5, 'color' => '475569'], ['alignment' => Jc::CENTER]);
        $sec->addTextBreak(1);

        $word->addTableStyle('YmTablo', ['borderSize' => 6, 'borderColor' => 'CBD5E1', 'cellMargin' => 50]);

        // 1. Acil Durum Ekip Yeterliliği
        $sec->addText('1. Canlı Acil Durum Ekip Yeterlilik Doğrulayıcısı', ['bold' => true, 'size' => 10, 'color' => '0F172A']);
        $te = $sec->addTable('YmTablo');
        $te->addRow();
        foreach ([['Ekip / Rol', 3400], ['Yasal Kural', 3600], ['Gereken', 1200], ['Mevcut', 1200], ['Eksik', 1200], ['Durum', 1800]] as [$b, $g]) {
            $te->addCell($g, ['bgColor' => '0F172A'])->addText($b, ['bold' => true, 'color' => 'FFFFFF', 'size' => 8]);
        }
        foreach ($matris['ekip_yeterlilik'] as $ek) {
            $te->addRow();
            $te->addCell(3400)->addText($ek['ad'], ['bold' => true, 'size' => 8]);
            $te->addCell(3600)->addText($ek['kural'], ['size' => 8]);
            $te->addCell(1200)->addText((string) $ek['gereken'], ['size' => 8], ['alignment' => Jc::CENTER]);
            $te->addCell(1200)->addText((string) $ek['mevcut'], ['size' => 8], ['alignment' => Jc::CENTER]);
            $te->addCell(1200)->addText((string) $ek['eksik'], ['size' => 8, 'color' => $ek['eksik'] > 0 ? 'B91C1C' : '047857'], ['alignment' => Jc::CENTER]);
            $te->addCell(1800)->addText($ek['yeterli'] ? 'Yeterli' : 'Eksik Var', ['bold' => true, 'size' => 8, 'color' => $ek['yeterli'] ? '047857' : 'B91C1C']);
        }

        // 2. Çalışan Yetkinlik Özeti
        $sec->addTextBreak(1);
        $sec->addText('2. Personel Bazlı Zorunlu Yetkinlik Durumu (Genel Uyum: %'.$matris['ozet']['genel_uyum'].')', ['bold' => true, 'size' => 10, 'color' => '0F172A']);
        $tp = $sec->addTable('YmTablo');
        $tp->addRow();
        foreach ([['Ad Soyad', 2800], ['Görev', 2200], ['Uyum %', 1000], ['Geçerli Yetkinlikler', 3400], ['Eksik / Süresi Dolmuş', 3000]] as [$b, $g]) {
            $tp->addCell($g, ['bgColor' => '0F172A'])->addText($b, ['bold' => true, 'color' => 'FFFFFF', 'size' => 8]);
        }
        foreach ($matris['satirlar'] as $s) {
            $gecerliler = [];
            $eksikler = [];
            foreach ($s['hucreler'] as $kod => $h) {
                $kisa = YetkinlikMatrisiMotoru::YETKINLIKLER[$kod]['kisa'] ?? $kod;
                if (in_array($h['durum'], ['gecerli', 'yaklasan'], true)) {
                    $gecerliler[] = $kisa;
                } elseif (in_array($h['durum'], ['eksik', 'dolmus'], true)) {
                    $eksikler[] = $kisa.' ('.$h['etiket'].')';
                }
            }
            $tp->addRow();
            $tp->addCell(2800)->addText($s['ad_soyad'], ['bold' => true, 'size' => 8]);
            $tp->addCell(2200)->addText($s['gorev'], ['size' => 8]);
            $tp->addCell(1000)->addText('%'.$s['uyum_yuzde'], ['bold' => true, 'size' => 8], ['alignment' => Jc::CENTER]);
            $tp->addCell(3400)->addText($gecerliler ? implode(', ', $gecerliler) : '—', ['size' => 7.5, 'color' => '047857']);
            $tp->addCell(3000)->addText($eksikler ? implode(', ', $eksikler) : 'Eksik yok', ['size' => 7.5, 'color' => $eksikler ? 'B91C1C' : '047857']);
        }

        // 3. Yenileme Takvimi
        if ($matris['yenileme_takvimi'] !== []) {
            $sec->addTextBreak(1);
            $sec->addText('3. Kronolojik Yenileme Takvimi (Geciken & ≤90 Gün)', ['bold' => true, 'size' => 10, 'color' => 'B45309']);
            $tt = $sec->addTable('YmTablo');
            $tt->addRow();
            foreach ([['Çalışan', 3000], ['Yetkinlik', 3800], ['Bitiş Tarihi', 1800], ['Kalan / Geciken', 2000], ['Kaynak', 1800]] as [$b, $g]) {
                $tt->addCell($g, ['bgColor' => 'B45309'])->addText($b, ['bold' => true, 'color' => 'FFFFFF', 'size' => 8]);
            }
            foreach ($matris['yenileme_takvimi'] as $y) {
                $tt->addRow();
                $tt->addCell(3000)->addText($y['ad_soyad'], ['bold' => true, 'size' => 8]);
                $tt->addCell(3800)->addText($y['yetkinlik_adi'], ['size' => 8]);
                $tt->addCell(1800)->addText($y['bitis_tarihi']->format('d.m.Y'), ['size' => 8]);
                $tt->addCell(2000)->addText($y['kalan_gun'] < 0 ? abs($y['kalan_gun']).' gün geçti' : $y['kalan_gun'].' gün kaldı', ['size' => 8, 'color' => $y['kalan_gun'] < 0 ? 'B91C1C' : 'B45309']);
                $tt->addCell(1800)->addText((string) ($y['kaynak'] ?: '—'), ['size' => 7.5]);
            }
        }

        $dosya = 'personel-isg-yetkinlik-matrisi-'.Str::slug($firma->unvan ?: 'firma').'.docx';

        return response()->streamDownload(function () use ($word): void {
            $writer = IOFactory::createWriter($word, 'Word2007');
            $writer->save('php://output');
        }, $dosya, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ]);
    }

    public static function excel(Firma $firma, array $matris): StreamedResponse
    {
        $kitap = new Spreadsheet;

        // Sekme 1: Çalışan × 18 Yetkinlik Matrisi
        $s1 = $kitap->getActiveSheet();
        $s1->setTitle('Yetkinlik Matrisi');
        $s1->setCellValue('A1', 'PERSONEL İSG YETKİNLİK MATRİSİ — '.$firma->unvan);
        $s1->getStyle('A1')->getFont()->setBold(true)->setSize(12);
        $s1->setCellValue('A2', $matris['rg_egitim_ozeti'].' | Genel Uyum: %'.$matris['ozet']['genel_uyum'].' | Tarih: '.now()->format('d.m.Y'));

        $basliklar = ['Çalışan', 'Görev', 'Uyum %'];
        foreach (YetkinlikMatrisiMotoru::YETKINLIKLER as $meta) {
            $basliklar[] = $meta['kisa'];
        }
        foreach ($basliklar as $idx => $baslik) {
            $col = Coordinate::stringFromColumnIndex($idx + 1);
            $s1->setCellValue($col.'4', $baslik);
            $s1->getStyle($col.'4')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
            $s1->getStyle($col.'4')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('0F172A');
        }

        $r = 5;
        foreach ($matris['satirlar'] as $satir) {
            $s1->setCellValue('A'.$r, $satir['ad_soyad']);
            $s1->setCellValue('B'.$r, $satir['gorev']);
            $s1->setCellValue('C'.$r, $satir['uyum_yuzde'].'%');
            $cIdx = 4;
            foreach (array_keys(YetkinlikMatrisiMotoru::YETKINLIKLER) as $yKod) {
                $col = Coordinate::stringFromColumnIndex($cIdx);
                $h = $satir['hucreler'][$yKod] ?? ['etiket' => '—'];
                $s1->setCellValue($col.$r, $h['etiket']);
                $cIdx++;
            }
            $r++;
        }

        // Sekme 2: Acil Durum Ekip Yeterliliği
        $s2 = $kitap->createSheet();
        $s2->setTitle('Acil Ekip Yeterlilik');
        foreach (['Ekip', 'Yasal Kural', 'Gereken', 'Mevcut', 'Eksik', 'Durum'] as $i => $b) {
            $col = Coordinate::stringFromColumnIndex($i + 1);
            $s2->setCellValue($col.'1', $b);
            $s2->getStyle($col.'1')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
            $s2->getStyle($col.'1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('0F172A');
        }
        $r2 = 2;
        foreach ($matris['ekip_yeterlilik'] as $ek) {
            $s2->setCellValue('A'.$r2, $ek['ad']);
            $s2->setCellValue('B'.$r2, $ek['kural']);
            $s2->setCellValue('C'.$r2, $ek['gereken']);
            $s2->setCellValue('D'.$r2, $ek['mevcut']);
            $s2->setCellValue('E'.$r2, $ek['eksik']);
            $s2->setCellValue('F'.$r2, $ek['yeterli'] ? 'Yeterli' : 'Eksik Var');
            $r2++;
        }

        // Sekme 3: Kronolojik Yenileme Takvimi
        $s3 = $kitap->createSheet();
        $s3->setTitle('Yenileme Takvimi');
        foreach (['Çalışan', 'Yetkinlik', 'Bitiş Tarihi', 'Kalan Gün', 'Durum', 'Kaynak'] as $i => $b) {
            $col = Coordinate::stringFromColumnIndex($i + 1);
            $s3->setCellValue($col.'1', $b);
            $s3->getStyle($col.'1')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
            $s3->getStyle($col.'1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('B45309');
        }
        $r3 = 2;
        foreach ($matris['yenileme_takvimi'] as $y) {
            $s3->setCellValue('A'.$r3, $y['ad_soyad']);
            $s3->setCellValue('B'.$r3, $y['yetkinlik_adi']);
            $s3->setCellValue('C'.$r3, $y['bitis_tarihi']->format('d.m.Y'));
            $s3->setCellValue('D'.$r3, $y['kalan_gun']);
            $s3->setCellValue('E'.$r3, $y['durum']);
            $s3->setCellValue('F'.$r3, $y['kaynak'] ?: '—');
            $r3++;
        }

        $dosya = 'personel-isg-yetkinlik-matrisi-'.Str::slug($firma->unvan ?: 'firma').'.xlsx';

        return response()->streamDownload(function () use ($kitap): void {
            $writer = new Xlsx($kitap);
            $writer->save('php://output');
        }, $dosya, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
