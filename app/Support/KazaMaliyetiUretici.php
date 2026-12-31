<?php

namespace App\Support;

use App\Models\KazaMaliyeti;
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
 * İş Kazası Maliyet Analizi (Buzdağı Modeli) — PDF, Word (.docx) ve 3 sekmeli Excel (.xlsx) çıktıları.
 */
class KazaMaliyetiUretici
{
    public static function pdf(KazaMaliyeti $analiz): StreamedResponse
    {
        $analiz->loadMissing('firma.igu', 'firma.user', 'isKazasiRaporu');
        $ozet = $analiz->hesapOzeti();

        $pdf = Pdf::loadView('pdf.kaza-maliyeti', [
            'analiz' => $analiz,
            'firma' => $analiz->firma,
            'ozet' => $ozet,
            'tarih' => now()->format('d.m.Y'),
        ])->setPaper('a4');

        $dosya = 'kaza-maliyeti-'.Str::slug($analiz->analiz_kodu ?: 'analiz').'-'.Str::slug($analiz->firma?->unvan ?: 'firma').'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $dosya);
    }

    public static function word(KazaMaliyeti $analiz): StreamedResponse
    {
        $analiz->loadMissing('firma.igu', 'firma.user', 'isKazasiRaporu');
        $firma = $analiz->firma;
        $ozet = $analiz->hesapOzeti();
        $sgk = $ozet['sgk'];

        $word = new PhpWord;
        $word->setDefaultFontName('DejaVu Sans');
        $word->setDefaultFontSize(9.5);

        $sec = $word->addSection([
            'marginTop' => 700, 'marginBottom' => 700,
            'marginLeft' => 750, 'marginRight' => 750,
        ]);

        $sec->addText('İŞ KAZASI MALİYET ANALİZİ — BUZDAĞI MODELİ YÖNETİCİ RAPORU', ['bold' => true, 'size' => 13, 'color' => '0F172A'], ['alignment' => Jc::CENTER]);
        $sec->addText(($firma?->unvan ?: '—').' · Analiz Kodu: '.$analiz->analiz_kodu.' · Tarih: '.now()->format('d.m.Y'), ['size' => 9, 'color' => '475569'], ['alignment' => Jc::CENTER]);
        $sec->addTextBreak(1);

        // Yönetici Özeti Tablosu
        $tabloStil = ['borderSize' => 6, 'borderColor' => 'CBD5E1', 'cellMargin' => 65];
        $word->addTableStyle('KmTablo', $tabloStil);

        $t = $sec->addTable('KmTablo');
        $satirEkle = static function ($tablo, string $k, string $v): void {
            $tablo->addRow();
            $tablo->addCell(3800, ['bgColor' => 'F1F5F9'])->addText($k, ['bold' => true, 'size' => 9]);
            $tablo->addCell(5800)->addText($v, ['size' => 9]);
        };

        $satirEkle($t, 'Analiz Başlığı', (string) $analiz->baslik);
        $satirEkle($t, 'Kaza Tarihi / Kazazede', ($analiz->kaza_tarihi?->format('d.m.Y') ?? '—').' / '.($analiz->kazazede_ad_soyad ?: '—'));
        if ($analiz->isKazasiRaporu) {
            $satirEkle($t, 'Bağlı Kaza İnceleme Raporu', $analiz->isKazasiRaporu->belge_no.' ('.$analiz->isKazasiRaporu->kazaTuruEtiketi().')');
        }
        $satirEkle($t, 'Doğrudan Maliyet (Görünen — Buzdağı Üstü)', KazaMaliyetiHesapMotoru::tl($ozet['dogrudan_toplam_tl']).' (%'.number_format($ozet['dogrudan_pay_yuzde'], 1, ',', '.').')');
        $satirEkle($t, 'Dolaylı Maliyet (Görünmeyen — Buzdağı Altı)', KazaMaliyetiHesapMotoru::tl($ozet['dolayli_toplam_tl']).' (%'.number_format($ozet['dolayli_pay_yuzde'], 1, ',', '.').')');
        $satirEkle($t, 'GENEL TOPLAM KAZA MALİYETİ', KazaMaliyetiHesapMotoru::tl($ozet['genel_toplam_tl']));
        $satirEkle($t, 'Buzdağı Çarpanı (Dolaylı / Doğrudan)', number_format($ozet['buzdagi_carpani'], 2, ',', '.').'×');
        $satirEkle($t, 'Eşdeğer Satış Cirosu (%'.number_format($ozet['net_kar_marji_yuzde'], 1, ',', '.').' kâr marjı)', KazaMaliyetiHesapMotoru::tl($ozet['esdeger_ciro_tl']));
        $satirEkle($t, 'Önleme Yatırımı & ROI Çarpanı', $ozet['onleme_yatirimi_tl'] > 0
            ? KazaMaliyetiHesapMotoru::tl($ozet['onleme_yatirimi_tl']).' → Kaza maliyeti yatırımın '.number_format((float) $ozet['onleme_roi_carpani'], 2, ',', '.').' katı'
            : 'Önleme yatırımı girilmedi');

        $sec->addTextBreak(1);
        $sec->addText('1. Yönetici Değerlendirmesi & 5510 m.18 SGK Özeti', ['bold' => true, 'size' => 11, 'color' => '0F766E']);
        $sec->addText($ozet['yorum'], ['size' => 9.2]);
        $sec->addText($sgk['aciklama'], ['size' => 8.8, 'color' => '334155']);
        if (filled($analiz->yonetici_ozeti)) {
            $sec->addText('Özel Not: '.$analiz->yonetici_ozeti, ['size' => 9]);
        }

        // 2. Doğrudan Kalemler
        $sec->addTextBreak(1);
        $sec->addText('2. Doğrudan Maliyetler (13 Kalem — Buzdağı Üstü)', ['bold' => true, 'size' => 11, 'color' => '0F766E']);
        $td = $sec->addTable('KmTablo');
        $td->addRow();
        $td->addCell(600, ['bgColor' => '0F766E'])->addText('#', ['bold' => true, 'color' => 'FFFFFF', 'size' => 8.5]);
        $td->addCell(5400, ['bgColor' => '0F766E'])->addText('Maliyet Kalemi', ['bold' => true, 'color' => 'FFFFFF', 'size' => 8.5]);
        $td->addCell(1800, ['bgColor' => '0F766E'])->addText('Tutar (TL)', ['bold' => true, 'color' => 'FFFFFF', 'size' => 8.5]);
        $td->addCell(1800, ['bgColor' => '0F766E'])->addText('Not', ['bold' => true, 'color' => 'FFFFFF', 'size' => 8.5]);
        $no = 1;
        foreach ($ozet['dogrudan_satirlar'] as $s) {
            $td->addRow();
            $td->addCell(600)->addText((string) $no++, ['size' => 8.5]);
            $td->addCell(5400)->addText($s['ad'], ['size' => 8.5]);
            $td->addCell(1800)->addText(KazaMaliyetiHesapMotoru::tl($s['tutar']), ['size' => 8.5, 'bold' => $s['tutar'] > 0]);
            $td->addCell(1800)->addText($s['not'] ?: '—', ['size' => 8]);
        }

        // 3. Dolaylı Kalemler
        $sec->addTextBreak(1);
        $sec->addText('3. Dolaylı Maliyetler (13 Kalem — Buzdağı Altı)', ['bold' => true, 'size' => 11, 'color' => '1D4ED8']);
        $ti = $sec->addTable('KmTablo');
        $ti->addRow();
        $ti->addCell(500, ['bgColor' => '1D4ED8'])->addText('#', ['bold' => true, 'color' => 'FFFFFF', 'size' => 8.5]);
        $ti->addCell(4500, ['bgColor' => '1D4ED8'])->addText('Maliyet Kalemi', ['bold' => true, 'color' => 'FFFFFF', 'size' => 8.5]);
        $ti->addCell(1600, ['bgColor' => '1D4ED8'])->addText('Saat / Rol', ['bold' => true, 'color' => 'FFFFFF', 'size' => 8.5]);
        $ti->addCell(1600, ['bgColor' => '1D4ED8'])->addText('Toplam (TL)', ['bold' => true, 'color' => 'FFFFFF', 'size' => 8.5]);
        $ti->addCell(1400, ['bgColor' => '1D4ED8'])->addText('Not', ['bold' => true, 'color' => 'FFFFFF', 'size' => 8.5]);
        $no = 1;
        foreach ($ozet['dolayli_satirlar'] as $s) {
            $ti->addRow();
            $ti->addCell(500)->addText((string) $no++, ['size' => 8.5]);
            $ti->addCell(4500)->addText($s['ad'], ['size' => 8.5]);
            $ti->addCell(1600)->addText($s['rol'] === 'sabit' ? 'Direkt TL' : ($s['saat'].' sa ('.$s['rol_etiket'].')'), ['size' => 8]);
            $ti->addCell(1600)->addText(KazaMaliyetiHesapMotoru::tl($s['toplam']), ['size' => 8.5, 'bold' => $s['toplam'] > 0]);
            $ti->addCell(1400)->addText($s['not'] ?: '—', ['size' => 8]);
        }

        $tmp = tempnam(sys_get_temp_dir(), 'kmw').'.docx';
        IOFactory::createWriter($word, 'Word2007')->save($tmp);
        $dosya = 'kaza-maliyeti-'.Str::slug($analiz->analiz_kodu ?: 'analiz').'-'.Str::slug($firma?->unvan ?: 'firma').'.docx';

        return response()->streamDownload(function () use ($tmp) {
            echo file_get_contents($tmp);
            @unlink($tmp);
        }, $dosya, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']);
    }

    public static function excel(KazaMaliyeti $analiz): StreamedResponse
    {
        ExcelBellek::artir();
        $analiz->loadMissing('firma', 'isKazasiRaporu');
        $ozet = $analiz->hesapOzeti();
        $sgk = $ozet['sgk'];

        $kitap = new Spreadsheet;

        // 1. Sekme: Özet & Buzdağı KPI
        $s1 = $kitap->getActiveSheet();
        $s1->setTitle('Özet & Buzdağı KPI');
        $s1->fromArray([
            ['Gösterge', 'Değer', 'Açıklama'],
            ['Firma', $analiz->firma?->unvan ?? '—', ''],
            ['Analiz Kodu', $analiz->analiz_kodu, ''],
            ['Analiz Başlığı', $analiz->baslik, ''],
            ['Kaza Tarihi', $analiz->kaza_tarihi?->format('d.m.Y') ?? '—', ''],
            ['Kazazede', $analiz->kazazede_ad_soyad ?: '—', ''],
            ['5510 m.18 Tedavi Tipi', KazaMaliyetiHesapMotoru::TEDAVI_TIPLERI[$sgk['tedavi_tipi']] ?? $sgk['tedavi_tipi'], $sgk['aciklama']],
            ['SGK Geçici İş Göremezlik Ödeneği (TL)', $sgk['sgk_odenegi_tl'], 'SGK payı (%'.$sgk['sgk_orani'].')'],
            ['İşveren 5510 m.18 Ücret Farkı (TL)', $sgk['isveren_farki_tl'], 'Doğrudan maliyet kalem #1'],
            ['Doğrudan Maliyet Toplamı (TL)', $ozet['dogrudan_toplam_tl'], 'Buzdağı üstü (%'.$ozet['dogrudan_pay_yuzde'].')'],
            ['Dolaylı Maliyet Toplamı (TL)', $ozet['dolayli_toplam_tl'], 'Buzdağı altı (%'.$ozet['dolayli_pay_yuzde'].')'],
            ['GENEL TOPLAM KAZA MALİYETİ (TL)', $ozet['genel_toplam_tl'], ''],
            ['Buzdağı Çarpanı (Dolaylı / Doğrudan)', $ozet['buzdagi_carpani'], 'Her 1 TL görünen maliyete karşılık dolaylı maliyet'],
            ['Net Kâr Marjı (%)', $ozet['net_kar_marji_yuzde'], ''],
            ['Eşdeğer Satış Cirosu (TL)', $ozet['esdeger_ciro_tl'], 'Toplam Maliyet ÷ Net Kâr Marjı'],
            ['Önleme Yatırımı (TL)', $ozet['onleme_yatirimi_tl'], 'Kazayı önleyecek İSG tedbir yatırımı'],
            ['Önleme Yatırımı ROI Çarpanı', $ozet['onleme_roi_carpani'] ?? '—', 'Kaza Maliyeti ÷ Önleme Yatırımı'],
            ['Toplam Kayıp İnsan-Saat', $ozet['toplam_kayip_saat'], 'Dolaylı kalemlerdeki toplam saat'],
        ], null, 'A1');
        self::baslikStil($s1, 3, '0F766E');

        // 2. Sekme: 13 Doğrudan Maliyet
        $s2 = $kitap->createSheet();
        $s2->setTitle('13 Doğrudan Maliyet');
        $satirlar2 = [['#', 'Kod', 'Doğrudan Maliyet Kalemi', 'Tutar (TL)', 'Açıklama', 'Not']];
        $i = 1;
        foreach ($ozet['dogrudan_satirlar'] as $row) {
            $satirlar2[] = [$i++, $row['kod'], $row['ad'], $row['tutar'], $row['aciklama'], $row['not']];
        }
        $satirlar2[] = ['', '', 'DOĞRUDAN TOPLAM', $ozet['dogrudan_toplam_tl'], '', ''];
        $s2->fromArray($satirlar2, null, 'A1');
        self::baslikStil($s2, 6, 'DC2626');

        // 3. Sekme: 13 Dolaylı Maliyet
        $s3 = $kitap->createSheet();
        $s3->setTitle('13 Dolaylı Maliyet');
        $satirlar3 = [['#', 'Kod', 'Dolaylı Maliyet Kalemi', 'Rol', 'Saat', 'Saatlik Birim (TL)', 'Saat Tutarı (TL)', 'Ek/Direkt Tutar (TL)', 'Toplam (TL)', 'Not']];
        $i = 1;
        foreach ($ozet['dolayli_satirlar'] as $row) {
            $satirlar3[] = [
                $i++, $row['kod'], $row['ad'], $row['rol_etiket'],
                $row['saat'], $row['saatlik_birim'], $row['saat_tutari'], $row['tutar'], $row['toplam'], $row['not'],
            ];
        }
        $satirlar3[] = ['', '', 'DOLAYLI TOPLAM', '', $ozet['toplam_kayip_saat'], '', '', '', $ozet['dolayli_toplam_tl'], ''];
        $s3->fromArray($satirlar3, null, 'A1');
        self::baslikStil($s3, 10, '1D4ED8');

        $kitap->setActiveSheetIndex(0);

        $tmp = tempnam(sys_get_temp_dir(), 'kmx').'.xlsx';
        (new Xlsx($kitap))->save($tmp);
        $dosya = 'kaza-maliyeti-'.Str::slug($analiz->analiz_kodu ?: 'analiz').'-'.Str::slug($analiz->firma?->unvan ?: 'firma').'.xlsx';

        return response()->streamDownload(function () use ($tmp) {
            echo file_get_contents($tmp);
            @unlink($tmp);
        }, $dosya);
    }

    private static function baslikStil($sheet, int $sutunSayisi, string $rgb): void
    {
        $son = Coordinate::stringFromColumnIndex($sutunSayisi);
        $sheet->getStyle("A1:{$son}1")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $sheet->getStyle("A1:{$son}1")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($rgb);
        $sheet->freezePane('A2');
        foreach (range(1, $sutunSayisi) as $c) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($c))->setAutoSize(true);
        }
    }
}
