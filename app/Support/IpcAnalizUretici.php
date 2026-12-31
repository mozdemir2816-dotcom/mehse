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
 * 6331 m.26 İdari Para Cezası Risk & Projeksiyon Raporu — PDF, Word (.docx) ve Excel (.xlsx).
 */
class IpcAnalizUretici
{
    public static function pdf(Firma $firma, array $analiz): StreamedResponse
    {
        $pdf = Pdf::loadView('pdf.ipc-analizi', [
            'firma' => $firma,
            'analiz' => $analiz,
            'tarih' => now()->format('d.m.Y'),
        ])->setPaper('a4');

        $dosya = 'ipc-ceza-risk-analizi-'.Str::slug($firma->unvan ?: 'firma').'-'.$analiz['tarife_yili'].'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $dosya, [
            'Content-Type' => 'application/pdf',
        ]);
    }

    public static function word(Firma $firma, array $analiz): StreamedResponse
    {
        $word = new PhpWord;
        $word->setDefaultFontName('DejaVu Sans');
        $word->setDefaultFontSize(9);

        $sec = $word->addSection(['marginTop' => 650, 'marginBottom' => 650, 'marginLeft' => 700, 'marginRight' => 700]);
        $sec->addText('6331 SAYILI KANUN İDARİ PARA CEZASI (İPC) RİSK & PROJEKSİYON RAPORU', ['bold' => true, 'size' => 12.5, 'color' => '991B1B'], ['alignment' => Jc::CENTER]);
        $sec->addText(
            ($firma->unvan ?: '—').' · Tarife: '.$analiz['tarife_yili'].($analiz['tarife_yili'] >= 2027 ? ' (+%27,83 YDO Tahmini)' : '').' · Tarih: '.now()->format('d.m.Y'),
            ['size' => 8.5, 'color' => '475569'],
            ['alignment' => Jc::CENTER],
        );
        $sec->addTextBreak(1);

        $word->addTableStyle('IpcTablo', ['borderSize' => 6, 'borderColor' => 'CBD5E1', 'cellMargin' => 55]);

        $t = $sec->addTable('IpcTablo');
        foreach ([
            ['Tehlike Sınıfı / Çalışan / Kademeli Çarpan', $firma->tehlikeSinifiEtiketi().' · '.$analiz['calisan_sayisi'].' çalışan · '.$analiz['kademeli_carpan'].'×'],
            ['İlk Tespit Toplam Risk Tutarı', IpcAnalizMotoru::tl($analiz['ilk_ay_toplam_tl']).' (%25 Peşin: '.IpcAnalizMotoru::tl($analiz['pesin_ilk_ay_tl']).')'],
            ['Aylık Katlanan (Tekrarlayan) Risk', IpcAnalizMotoru::tl($analiz['aylik_tekrarlayan_tl']).' / ay'],
            ['3 Aylık Toplam Ceza Projeksiyonu', IpcAnalizMotoru::tl($analiz['uc_aylik_toplam_tl'])],
            ['6 Aylık Toplam Ceza Projeksiyonu', IpcAnalizMotoru::tl($analiz['alti_aylik_toplam_tl'])],
        ] as [$k, $v]) {
            $t->addRow();
            $t->addCell(3800, ['bgColor' => 'FEF2F2'])->addText($k, ['bold' => true, 'size' => 8.5]);
            $t->addCell(5800)->addText($v, ['bold' => true, 'size' => 8.5]);
        }

        $sec->addTextBreak(1);
        $sec->addText('Önce Neyi Kapatmalı? — Öncelik Sıralı İhlal Listesi', ['bold' => true, 'size' => 10.5, 'color' => '991B1B']);
        $tl = $sec->addTable('IpcTablo');
        $tl->addRow();
        foreach ([['#', 450], ['Madde & İhlal', 3400], ['Tekrar', 950], ['İlk Ay', 1400], ['6 Aylık', 1500], ['Hızlı Kapatma Önerisi', 1900]] as [$b, $g]) {
            $tl->addCell($g, ['bgColor' => '991B1B'])->addText($b, ['bold' => true, 'color' => 'FFFFFF', 'size' => 8]);
        }
        foreach ($analiz['once_neyi_kapatmali'] as $i => $k) {
            $tl->addRow();
            $tl->addCell(450)->addText((string) ($i + 1), ['bold' => true, 'size' => 8], ['alignment' => Jc::CENTER]);
            $tl->addCell(3400)->addText($k['baslik'].' ('.$k['madde'].')'.($k['kisi_basi'] ? " [×{$k['kisi_sayisi']} kişi]" : ''), ['size' => 8]);
            $tl->addCell(950)->addText($k['aylik'] ? 'Her Ay' : 'Tek', ['size' => 8, 'color' => $k['aylik'] ? 'B91C1C' : '334155']);
            $tl->addCell(1400)->addText(IpcAnalizMotoru::tl($k['ilk_ay_tl']), ['size' => 8]);
            $tl->addCell(1500)->addText(IpcAnalizMotoru::tl($k['alti_ay_tl']), ['bold' => true, 'size' => 8, 'color' => '991B1B']);
            $tl->addCell(1900)->addText($k['oneri'], ['size' => 7.5]);
        }

        $sec->addTextBreak(1);
        $sec->addText('Hukuki Not (15 Gün İtiraz / Peşin Ödeme): '.$analiz['itiraz_notu'], ['italic' => true, 'size' => 8.2, 'color' => '475569']);

        $dosya = 'ipc-ceza-risk-analizi-'.Str::slug($firma->unvan ?: 'firma').'-'.$analiz['tarife_yili'].'.docx';

        return response()->streamDownload(function () use ($word): void {
            $writer = IOFactory::createWriter($word, 'Word2007');
            $writer->save('php://output');
        }, $dosya, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ]);
    }

    public static function excel(Firma $firma, array $analiz): StreamedResponse
    {
        $kitap = new Spreadsheet;

        $s1 = $kitap->getActiveSheet();
        $s1->setTitle('Oncelikli Riskler');
        $s1->setCellValue('A1', '6331 m.26 İPC RİSK ANALİZİ — '.$firma->unvan.' ('.$analiz['tarife_yili'].')');
        $s1->getStyle('A1')->getFont()->setBold(true)->setSize(12);

        foreach (['Öncelik', 'Madde', 'İhlal Başlığı', 'Tekrar', 'Kişi', 'İlk Ay (TL)', 'Aylık Devam (TL)', '3 Aylık (TL)', '6 Aylık (TL)', 'Öneri'] as $i => $b) {
            $col = Coordinate::stringFromColumnIndex($i + 1);
            $s1->setCellValue($col.'3', $b);
            $s1->getStyle($col.'3')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
            $s1->getStyle($col.'3')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('991B1B');
        }

        $r = 4;
        foreach ($analiz['once_neyi_kapatmali'] as $idx => $k) {
            $s1->setCellValue('A'.$r, $idx + 1);
            $s1->setCellValue('B'.$r, $k['madde']);
            $s1->setCellValue('C'.$r, $k['baslik']);
            $s1->setCellValue('D'.$r, $k['aylik'] ? 'Her Ay' : 'Tek Sefer');
            $s1->setCellValue('E'.$r, $k['kisi_sayisi']);
            $s1->setCellValue('F'.$r, $k['ilk_ay_tl']);
            $s1->setCellValue('G'.$r, $k['aylik_devam_tl']);
            $s1->setCellValue('H'.$r, $k['uc_ay_tl']);
            $s1->setCellValue('I'.$r, $k['alti_ay_tl']);
            $s1->setCellValue('J'.$r, $k['oneri']);
            $r++;
        }

        $s2 = $kitap->createSheet();
        $s2->setTitle('Projeksiyon Ozeti');
        foreach ([
            ['Firma', $firma->unvan],
            ['Tarife Yılı', $analiz['tarife_yili']],
            ['Çalışan Sayısı', $analiz['calisan_sayisi']],
            ['Kademeli Çarpan', $analiz['kademeli_carpan']],
            ['İlk Ay Toplam (TL)', $analiz['ilk_ay_toplam_tl']],
            ['%25 Peşin İndirimli (TL)', $analiz['pesin_ilk_ay_tl']],
            ['Aylık Tekrarlayan (TL)', $analiz['aylik_tekrarlayan_tl']],
            ['3 Aylık Projeksiyon (TL)', $analiz['uc_aylik_toplam_tl']],
            ['6 Aylık Projeksiyon (TL)', $analiz['alti_aylik_toplam_tl']],
            ['Hukuki Not', $analiz['itiraz_notu']],
        ] as $idx => [$k, $v]) {
            $s2->setCellValue('A'.($idx + 1), $k);
            $s2->setCellValue('B'.($idx + 1), $v);
        }

        $dosya = 'ipc-ceza-risk-analizi-'.Str::slug($firma->unvan ?: 'firma').'-'.$analiz['tarife_yili'].'.xlsx';

        return response()->streamDownload(function () use ($kitap): void {
            $writer = new Xlsx($kitap);
            $writer->save('php://output');
        }, $dosya, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
