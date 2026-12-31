<?php

namespace App\Support;

use App\Models\Firma;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sağlık Gözetimi Gereklilik Analizi — PDF, Word (.docx) ve Excel (.xlsx) çıktıları.
 */
class SaglikGereklilikUretici
{
    /** @param array<string, mixed> $analiz */
    public static function pdf(Firma $firma, array $analiz): StreamedResponse
    {
        $firma->loadMissing('isyeriHekimi', 'igu');

        $pdf = Pdf::loadView('pdf.saglik-gereklilik', [
            'firma' => $firma,
            'analiz' => $analiz,
            'tarih' => now()->format('d.m.Y'),
        ])->setPaper('a4', 'landscape');

        $dosya = 'saglik-gereklilik-matrisi-'.Str::slug($firma->unvan ?: 'firma').'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $dosya, [
            'Content-Type' => 'application/pdf',
        ]);
    }

    /** @param array<string, mixed> $analiz */
    public static function word(Firma $firma, array $analiz): StreamedResponse
    {
        $firma->loadMissing('isyeriHekimi', 'igu');

        $word = new PhpWord;
        $word->setDefaultFontName('DejaVu Sans');
        $word->setDefaultFontSize(9.5);

        $sec = $word->addSection([
            'orientation' => 'landscape',
            'marginTop' => 650, 'marginBottom' => 650,
            'marginLeft' => 700, 'marginRight' => 700,
        ]);

        $sec->addText('SAĞLIK GÖZETİMİ GEREKLİLİK ANALİZİ & TETKİK MATRİSİ', ['bold' => true, 'size' => 13, 'color' => '0F172A'], ['alignment' => Jc::CENTER]);
        $sec->addText(($firma->unvan ?: '—').' · '.$firma->tehlikeSinifiEtiketi().' · Tarih: '.now()->format('d.m.Y'), ['size' => 9, 'color' => '475569'], ['alignment' => Jc::CENTER]);
        $sec->addTextBreak(1);

        $tabloStil = ['borderSize' => 6, 'borderColor' => 'CBD5E1', 'cellMargin' => 60];
        $word->addTableStyle('SgGereklilikTablo', $tabloStil);

        // 40 Yıl Saklama Uyarısı veya Standart Saklama Özeti
        $saklamaRenk = $analiz['saklama_yil'] >= 40 ? 'B91C1C' : '0F766E';
        $sec->addText(
            'Tıbbi Kayıt Saklama Süresi: En Az '.$analiz['saklama_yil'].' Yıl'
            .($analiz['saklama_40_yil_sebepleri'] !== [] ? ' (40 Yıl Zorunlu: '.implode(', ', $analiz['saklama_40_yil_sebepleri']).')' : ' (6331 m.15 & İşyeri Hekimi Yön.)'),
            ['bold' => true, 'size' => 9.5, 'color' => $saklamaRenk],
        );
        $sec->addText('Etkin Genel Periyodik Muayene Aralığı: '.SaglikGereklilikMotoru::periyotEtiketi($analiz['etkin_muayene_ay']), ['size' => 9, 'color' => '334155']);
        $sec->addTextBreak(1);

        // Tetkik Matrisi Tablosu
        $sec->addText('1. Önerilen Tıbbi Tetkikler (İşe Giriş / Periyodik / Ayrılış Matrisi)', ['bold' => true, 'size' => 10.5, 'color' => '0F172A']);
        $t = $sec->addTable('SgGereklilikTablo');
        $t->addRow();
        foreach ([
            ['Tetkik Başlığı', 3200],
            ['İşe Giriş', 950],
            ['Periyodik', 950],
            ['Ayrılış', 900],
            ['Periyot', 1650],
            ['Tetikleyen Maruziyet / Grup', 3200],
            ['Mevzuat Dayanağı', 2600],
        ] as [$baslik, $genislik]) {
            $t->addCell($genislik, ['bgColor' => '0F172A'])->addText($baslik, ['bold' => true, 'color' => 'FFFFFF', 'size' => 8.5]);
        }

        foreach ($analiz['tetkikler'] as $satir) {
            $t->addRow();
            $t->addCell(3200)->addText($satir['ad'], ['bold' => true, 'size' => 8.5]);
            $t->addCell(950)->addText($satir['ise_giris'] ? 'Zorunlu' : '—', ['size' => 8.5], ['alignment' => Jc::CENTER]);
            $t->addCell(950)->addText($satir['periyodik'] ? 'Zorunlu' : '—', ['size' => 8.5], ['alignment' => Jc::CENTER]);
            $t->addCell(900)->addText($satir['ayrilis'] ? 'Önerilir/Zorunlu' : '—', ['size' => 8.5], ['alignment' => Jc::CENTER]);
            $t->addCell(1650)->addText($satir['periyot_etiket'], ['size' => 8.5]);
            $t->addCell(3200)->addText(implode(', ', $satir['kaynaklar']), ['size' => 8]);
            $t->addCell(2600)->addText($satir['dayanak'], ['size' => 8, 'color' => '475569']);
        }

        if ($analiz['ozel_uyarilar'] !== []) {
            $sec->addTextBreak(1);
            $sec->addText('2. Özel Politika Grubu & Sıklaştırılmış Takip Uyarıları', ['bold' => true, 'size' => 10.5, 'color' => 'B45309']);
            foreach ($analiz['ozel_uyarilar'] as $u) {
                $sec->addListItem($u, 0, ['size' => 8.8]);
            }
        }

        $sec->addTextBreak(1);
        $sec->addText('KVKK & Tıbbi Gizlilik Hatırlatması: '.$analiz['kvkk_notu'], ['italic' => true, 'size' => 8.5, 'color' => '475569']);

        $dosya = 'saglik-gereklilik-matrisi-'.Str::slug($firma->unvan ?: 'firma').'.docx';

        return response()->streamDownload(function () use ($word): void {
            $writer = IOFactory::createWriter($word, 'Word2007');
            $writer->save('php://output');
        }, $dosya, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ]);
    }

    /** @param array<string, mixed> $analiz */
    public static function excel(Firma $firma, array $analiz): StreamedResponse
    {
        $kitap = new Spreadsheet;

        // Sekme 1: Tetkik Matrisi
        $s1 = $kitap->getActiveSheet();
        $s1->setTitle('Tetkik Matrisi');

        $s1->setCellValue('A1', 'SAĞLIK GÖZETİMİ GEREKLİLİK ANALİZİ — '.$firma->unvan);
        $s1->getStyle('A1')->getFont()->setBold(true)->setSize(12);
        $s1->setCellValue('A2', 'Tehlike Sınıfı: '.$firma->tehlikeSinifiEtiketi().' | Saklama Süresi: En Az '.$analiz['saklama_yil'].' Yıl | Tarih: '.now()->format('d.m.Y'));

        $basliklar = ['Tetkik Başlığı', 'İşe Giriş', 'Periyodik', 'İşten Ayrılış', 'Önerilen Periyot', 'Tetikleyen Maruziyet / Grup', 'Mevzuat Dayanağı'];
        foreach ($basliklar as $i => $b) {
            $hucre = chr(65 + $i).'4';
            $s1->setCellValue($hucre, $b);
            $s1->getStyle($hucre)->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
            $s1->getStyle($hucre)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('0F172A');
        }

        $satirNo = 5;
        foreach ($analiz['tetkikler'] as $t) {
            $s1->setCellValue('A'.$satirNo, $t['ad']);
            $s1->setCellValue('B'.$satirNo, $t['ise_giris'] ? 'Evet' : '—');
            $s1->setCellValue('C'.$satirNo, $t['periyodik'] ? 'Evet' : '—');
            $s1->setCellValue('D'.$satirNo, $t['ayrilis'] ? 'Evet' : '—');
            $s1->setCellValue('E'.$satirNo, $t['periyot_etiket']);
            $s1->setCellValue('F'.$satirNo, implode(', ', $t['kaynaklar']));
            $s1->setCellValue('G'.$satirNo, $t['dayanak']);
            $satirNo++;
        }

        foreach (range('A', 'G') as $kolon) {
            $s1->getColumnDimension($kolon)->setAutoSize(true);
        }

        // Sekme 2: Mevzuat, Özel Gruplar ve Saklama
        $s2 = $kitap->createSheet();
        $s2->setTitle('Mevzuat ve Saklama');
        $s2->setCellValue('A1', 'Saklama Süresi (Yıl)');
        $s2->setCellValue('B1', $analiz['saklama_yil']);
        $s2->setCellValue('A2', '40 Yıl Saklama Sebepleri');
        $s2->setCellValue('B2', $analiz['saklama_40_yil_sebepleri'] !== [] ? implode(', ', $analiz['saklama_40_yil_sebepleri']) : 'Standart (15 yıl)');
        $s2->setCellValue('A3', 'KVKK Hatırlatması');
        $s2->setCellValue('B3', $analiz['kvkk_notu']);

        $s2->setCellValue('A5', 'Mevzuat Dayanakları');
        $s2->getStyle('A5')->getFont()->setBold(true);
        $r = 6;
        foreach ($analiz['mevzuat_dayanaklari'] as $d) {
            $s2->setCellValue('A'.$r, $d);
            $r++;
        }
        $s2->getColumnDimension('A')->setAutoSize(true);
        $s2->getColumnDimension('B')->setAutoSize(true);

        $dosya = 'saglik-gereklilik-matrisi-'.Str::slug($firma->unvan ?: 'firma').'.xlsx';

        return response()->streamDownload(function () use ($kitap): void {
            $writer = new Xlsx($kitap);
            $writer->save('php://output');
        }, $dosya, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
