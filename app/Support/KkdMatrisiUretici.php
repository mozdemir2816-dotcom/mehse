<?php

namespace App\Support;

use App\Models\KkdMatrisi;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpWord\IOFactory as WordIOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * KKD Seçim Matrisi PDF (A4 yatay), düzenlenebilir Word (.docx) ve 3 sekmeli Excel (.xlsx) üreticisi.
 */
class KkdMatrisiUretici
{
    /**
     * Katalogdan ("grup" altındaki "ad" ile eşleşen madde) KKD matrisi satırı
     * kurar — varsayılan KKD gereklilikleriyle önceden doldurulmuş.
     *
     * @return array<string, mixed>
     */
    public static function satirOlustur(string $grup, string $ad): array
    {
        $madde = collect(config('isg.kkd_matris.is_kalemleri.'.$grup, []))->firstWhere('ad', $ad);
        $degerler = $madde['v'] ?? [];

        $satir = ['is_kalemi' => $ad, 'grup' => $grup];
        foreach (array_keys(config('isg.kkd_matris.sutunlar', [])) as $sutun) {
            [$durum, $not] = static::hamDegeriAyristir((string) ($degerler[$sutun] ?? ''));
            $satir[$sutun] = $durum;
            $satir[$sutun.'_not'] = $not;
        }

        return $satir;
    }

    /**
     * Katalogdaki eski serbest metin biçimini (ör. "✔ mekanik", "Gerekirse (toz)")
     * yeni {durum, not} çiftine çevirir.
     *
     * @return array{0: string, 1: ?string}
     */
    protected static function hamDegeriAyristir(string $ham): array
    {
        $ham = trim($ham);
        if ($ham === '') {
            return ['gerekmez', null];
        }

        if (str_starts_with($ham, '✔')) {
            return ['zorunlu', static::notTemizle(Str::after($ham, '✔'))];
        }

        if (str_starts_with($ham, 'Gerekirse')) {
            return ['duruma_gore', static::notTemizle(Str::after($ham, 'Gerekirse'))];
        }

        return ['duruma_gore', static::notTemizle($ham)];
    }

    protected static function notTemizle(string $s): ?string
    {
        $s = trim($s);
        if ($s === '') {
            return null;
        }
        if (str_starts_with($s, '(') && str_ends_with($s, ')')) {
            $s = trim(substr($s, 1, -1));
        }

        return $s !== '' ? $s : null;
    }

    public static function pdf(KkdMatrisi $matris): StreamedResponse
    {
        $matris->loadMissing('firma');

        $pdf = Pdf::loadView('pdf.kkd-matris', [
            'matris' => $matris,
            'firma' => $matris->firma,
            'sutunlar' => config('isg.kkd_matris.sutunlar'),
            'durumlar' => config('isg.kkd_matris.durumlar'),
            'uyumlulukNotlari' => KkdSecimMotoru::matrisUyumlulukNotlari($matris->satirlar ?? []),
        ])->setPaper('a4', 'landscape');

        $ad = 'kkd-secim-matrisi-'.Str::slug($matris->firma?->unvan ?? 'firma').'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $ad);
    }

    /** 3 Sekmeli KKD Seçim Matrisi & Teknik Standartlar Excel (.xlsx) çıktısı. */
    public static function excel(KkdMatrisi $matris): StreamedResponse
    {
        ExcelBellek::artir();
        $matris->loadMissing('firma');
        $firma = $matris->firma;
        $sutunlar = config('isg.kkd_matris.sutunlar', []);
        $durumlar = config('isg.kkd_matris.durumlar', []);
        $satirlar = $matris->satirlar ?? [];

        $kitap = new Spreadsheet;
        $kenarlik = [
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => 'CBD5E1'],
                ],
            ],
        ];

        // ---- SEKME 1: KKD SEÇİM MATRİSİ ----
        $s1 = $kitap->getActiveSheet();
        $s1->setTitle('KKD Secim Matrisi');
        $sonKol = Coordinate::stringFromColumnIndex(count($sutunlar) + 2);

        $s1->setCellValue('A1', 'MEHSE İSG · KİŞİSEL KORUYUCU DONANIM (KKD) SEÇİM MATRİSİ');
        $s1->mergeCells("A1:{$sonKol}1");
        $s1->getStyle('A1')->getFont()->setBold(true)->setSize(12.5)->getColor()->setRGB('FFFFFF');
        $s1->getStyle("A1:{$sonKol}1")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('0F766E');

        $s1->setCellValue('A2', 'Firma: '.($firma?->unvan ?: 'İşyeri').' · SGK: '.($firma?->sgk_sicil_no ?: '—').' · Tarih: '.now('Europe/Istanbul')->format('d.m.Y')
            .($matris->genel_not ? ' · Not: '.$matris->genel_not : ''));
        $s1->mergeCells("A2:{$sonKol}2");
        $s1->getStyle('A2')->getFont()->setSize(9)->getColor()->setRGB('334155');
        $s1->getStyle("A2:{$sonKol}2")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F1F5F9');

        $basliklar = array_merge(['İş Kalemi / Görev', 'Grup'], array_values($sutunlar));
        $s1->fromArray($basliklar, null, 'A4');
        $s1->getStyle("A4:{$sonKol}4")->getFont()->setBold(true)->setSize(8.5);
        $s1->getStyle("A4:{$sonKol}4")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('CCFBF1');
        $s1->getStyle("A4:{$sonKol}4")->getAlignment()->setWrapText(true)->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $r = 5;
        $sutunAnahtarlari = array_keys($sutunlar);
        foreach ($satirlar as $sat) {
            $s1->setCellValue("A{$r}", (string) ($sat['is_kalemi'] ?? ''));
            $s1->setCellValue("B{$r}", (string) ($sat['grup'] ?? ''));
            $s1->getStyle("A{$r}")->getFont()->setBold(true);

            foreach ($sutunAnahtarlari as $idx => $anahtar) {
                $kol = Coordinate::stringFromColumnIndex($idx + 3);
                $durum = $sat[$anahtar] ?? 'gerekmez';
                $not = trim((string) ($sat[$anahtar.'_not'] ?? ''));
                $etiket = $durumlar[$durum]['etiket'] ?? $durum;
                $deger = match ($durum) {
                    'zorunlu' => '✓ Zorunlu'.($not !== '' ? "\n{$not}" : ''),
                    'duruma_gore' => '! Duruma Göre'.($not !== '' ? "\n{$not}" : ''),
                    'uygulanamaz' => '× Uygulanamaz',
                    default => '—',
                };
                $bg = match ($durum) {
                    'zorunlu' => 'DCFCE7',
                    'duruma_gore' => 'FEF3C7',
                    'uygulanamaz' => 'F1F5F9',
                    default => 'FFFFFF',
                };
                $s1->setCellValue("{$kol}{$r}", $deger);
                $s1->getStyle("{$kol}{$r}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($bg);
                $s1->getStyle("{$kol}{$r}")->getAlignment()->setWrapText(true)->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
                if ($durum === 'zorunlu') {
                    $s1->getStyle("{$kol}{$r}")->getFont()->setBold(true)->getColor()->setRGB('166534');
                }
            }
            $s1->getStyle("A{$r}:B{$r}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_CENTER);
            $r++;
        }
        if ($r === 5) {
            $s1->setCellValue('A5', 'İş kalemi girilmemiş.');
            $s1->mergeCells("A5:{$sonKol}5");
            $r = 6;
        }
        $s1->getStyle("A4:{$sonKol}".($r - 1))->applyFromArray($kenarlik);
        $s1->getColumnDimension('A')->setWidth(30);
        $s1->getColumnDimension('B')->setWidth(18);
        for ($i = 3; $i <= count($sutunlar) + 2; $i++) {
            $s1->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setWidth(17);
        }
        $s1->freezePane('C5');

        // ---- SEKME 2: BİRLİKTE KULLANIM & CE KONTROL ----
        $s2 = $kitap->createSheet();
        $s2->setTitle('Birlikte Kullanim ve CE');
        $s2->fromArray(['Kategori', 'Kural / Zorunlu Kontrol'], null, 'A1');
        $s2->getStyle('A1:B1')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $s2->getStyle('A1:B1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('B45309');
        $r2 = 2;
        foreach (KkdSecimMotoru::matrisUyumlulukNotlari($satirlar) as $uy) {
            $s2->fromArray(['Birlikte Kullanım Uyarısı', $uy], null, "A{$r2}");
            $s2->getStyle("A{$r2}:B{$r2}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFFBEB');
            $s2->getStyle("A{$r2}:B{$r2}")->getAlignment()->setWrapText(true);
            $r2++;
        }
        foreach (KkdSecimMotoru::ZORUNLU_ISARETLER as $madde) {
            $s2->fromArray(['CE / Zorunlu Etiket İşareti', $madde], null, "A{$r2}");
            $s2->getStyle("A{$r2}:B{$r2}")->getAlignment()->setWrapText(true);
            $r2++;
        }
        $s2->getStyle('A1:B'.($r2 - 1))->applyFromArray($kenarlik);
        $s2->getColumnDimension('A')->setWidth(28);
        $s2->getColumnDimension('B')->setWidth(88);
        $s2->freezePane('A2');

        // ---- SEKME 3: STANDART KOD OKUMA REHBERİ ----
        $s3 = $kitap->createSheet();
        $s3->setTitle('Standart Rehberi');
        $s3->fromArray(['Standart', 'Temel Tanım', 'Kodlama / Performans Basamakları', 'Sahadaki Pratik Karşılığı'], null, 'A1');
        $s3->getStyle('A1:D1')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $s3->getStyle('A1:D1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1E3A8A');
        $r3 = 2;
        foreach ((array) config('kkd_teknik_standartlar.standart_rehberi', []) as $ref) {
            $s3->fromArray([
                $ref['standart'] ?? '',
                $ref['tanim'] ?? '',
                $ref['kodlama'] ?? '',
                $ref['pratik'] ?? '',
            ], null, "A{$r3}");
            $s3->getStyle("A{$r3}:D{$r3}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
            $r3++;
        }
        $s3->getStyle('A1:D'.max(2, $r3 - 1))->applyFromArray($kenarlik);
        foreach (['A' => 24, 'B' => 30, 'C' => 42, 'D' => 46] as $col => $w) {
            $s3->getColumnDimension($col)->setWidth($w);
        }
        $s3->freezePane('A2');

        $kitap->setActiveSheetIndex(0);
        $tmp = tempnam(sys_get_temp_dir(), 'mehse-kkd').'.xlsx';
        (new Xlsx($kitap))->save($tmp);

        return response()->streamDownload(function () use ($tmp) {
            echo file_get_contents($tmp);
            @unlink($tmp);
        }, 'kkd-secim-matrisi-'.Str::slug($firma?->unvan ?? 'firma').'.xlsx');
    }

    /** Düzenlenebilir A4 Yatay KKD Seçim Matrisi Word (.docx) çıktısı. */
    public static function word(KkdMatrisi $matris): StreamedResponse
    {
        $matris->loadMissing(['firma.igu', 'firma.isyeriHekimi']);
        $firma = $matris->firma;
        $sutunlar = config('isg.kkd_matris.sutunlar', []);
        $satirlar = $matris->satirlar ?? [];

        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName('Calibri');
        $phpWord->setDefaultFontSize(8);

        $section = $phpWord->addSection([
            'orientation' => 'landscape',
            'marginTop' => 650, 'marginBottom' => 650, 'marginLeft' => 650, 'marginRight' => 650,
        ]);

        $section->addText('KİŞİSEL KORUYUCU DONANIM (KKD) SEÇİM MATRİSİ', ['bold' => true, 'size' => 13, 'color' => '0F766E'], ['alignment' => Jc::CENTER, 'spaceAfter' => 30]);
        $section->addText(
            ($firma?->unvan ?: 'İşyeri').'  ·  SGK: '.($firma?->sgk_sicil_no ?: '—').'  ·  Tarih: '.now('Europe/Istanbul')->format('d.m.Y'),
            ['size' => 8.5, 'color' => '475569'],
            ['alignment' => Jc::CENTER, 'spaceAfter' => 100]
        );

        if ($matris->genel_not) {
            $section->addText('Genel Not: '.$matris->genel_not, ['size' => 8, 'italic' => true], ['spaceAfter' => 80]);
        }

        $tablo = $section->addTable(['borderSize' => 4, 'borderColor' => '94A3B8', 'cellMargin' => 35, 'width' => 100 * 50, 'unit' => 'pct']);
        $tablo->addRow(null, ['tblHeader' => true]);
        $tablo->addCell(2400, ['bgColor' => '0F766E'])->addText('İş Kalemi / Görev', ['bold' => true, 'color' => 'FFFFFF', 'size' => 7.5], ['spaceAfter' => 0]);
        foreach ($sutunlar as $tam) {
            $kisa = trim(explode('(', $tam)[0]);
            $tablo->addCell(1250, ['bgColor' => '0F766E'])->addText($kisa, ['bold' => true, 'color' => 'FFFFFF', 'size' => 7], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
        }

        foreach ($satirlar as $sat) {
            $tablo->addRow();
            $tablo->addCell(2400)->addText((string) ($sat['is_kalemi'] ?? ''), ['bold' => true, 'size' => 7.5], ['spaceAfter' => 0]);
            foreach (array_keys($sutunlar) as $anahtar) {
                $durum = $sat[$anahtar] ?? 'gerekmez';
                $not = trim((string) ($sat[$anahtar.'_not'] ?? ''));
                $bg = match ($durum) { 'zorunlu' => 'DCFCE7', 'duruma_gore' => 'FEF3C7', default => 'FFFFFF' };
                $sim = match ($durum) { 'zorunlu' => '✓', 'duruma_gore' => '!', 'uygulanamaz' => '×', default => '—' };
                $hucre = $tablo->addCell(1250, ['bgColor' => $bg]);
                $hucre->addText($sim.($not !== '' ? ' '.$not : ''), ['bold' => $durum === 'zorunlu', 'size' => 7], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
            }
        }

        $uyumluluk = KkdSecimMotoru::matrisUyumlulukNotlari($satirlar);
        if ($uyumluluk !== []) {
            $section->addText('BİRLİKTE KULLANIM VE CE KATEGORİ III UYARILARI', ['bold' => true, 'size' => 9, 'color' => 'B45309'], ['spaceBefore' => 100, 'spaceAfter' => 30]);
            foreach ($uyumluluk as $u) {
                $section->addText('• '.$u, ['size' => 7.8], ['spaceAfter' => 20]);
            }
        }

        $section->addTextBreak(1);
        $imza = $section->addTable(['borderSize' => 0, 'cellMargin' => 40, 'width' => 100 * 50, 'unit' => 'pct']);
        $imza->addRow();
        $imza->addCell(4800)->addText("Hazırlayan (İSG Uzmanı)\n".($firma?->igu?->ad_soyad ?: '........................')."\nİmza / Tarih", ['size' => 8], ['alignment' => Jc::CENTER]);
        $imza->addCell(4800)->addText("İşyeri Hekimi\n".($firma?->isyeriHekimi?->ad_soyad ?: '........................')."\nİmza / Tarih", ['size' => 8], ['alignment' => Jc::CENTER]);
        $imza->addCell(4800)->addText("İşveren / Vekili\n".($firma?->isveren_vekili ?: ($firma?->isveren_ad ?: '........................'))."\nKaşe / İmza", ['size' => 8], ['alignment' => Jc::CENTER]);

        $tmp = tempnam(sys_get_temp_dir(), 'mehse-kkd').'.docx';
        WordIOFactory::createWriter($phpWord, 'Word2007')->save($tmp);

        return response()->streamDownload(function () use ($tmp) {
            echo file_get_contents($tmp);
            @unlink($tmp);
        }, 'kkd-secim-matrisi-'.Str::slug($firma?->unvan ?? 'firma').'.docx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ]);
    }
}
