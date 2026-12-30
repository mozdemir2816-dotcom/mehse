<?php

namespace App\Support;

use App\Models\IsKazasiRaporu;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * İş Kazası Raporu PDF, İşe Dönüş Eğitimi Tutanağı (PDF) ve
 * SGK 3 İş Günü Resmî Bildirim Üst Yazısı (PDF / Word) üretimi.
 */
class IsKazasiRaporuUretici
{
    /** @param  bool  $imzali  false = imzasız (matbu): kaşe/imza görselleri basılmaz */
    public static function pdf(IsKazasiRaporu $r, bool $imzali = true): StreamedResponse
    {
        $r->loadMissing('firma');

        $pdf = Pdf::loadView('pdf.is-kazasi-raporu', [
            'imzali' => $imzali,
            'rapor' => $r,
            'firma' => $r->firma,
        ])->setPaper('a4');

        $ad = 'is-kazasi-raporu-'.Str::slug($r->firma?->unvan ?? 'firma').'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $ad);
    }

    /**
     * İş Kazası İnceleme ve Kök Neden Analiz Raporu — düzenlenebilir Word (.docx).
     */
    public static function word(IsKazasiRaporu $r): StreamedResponse
    {
        $r->loadMissing(['firma.igu', 'firma.isyeriHekimi']);
        $firma = $r->firma;

        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName('Calibri');
        $phpWord->setDefaultFontSize(10);

        $section = $phpWord->addSection(['marginTop' => 800, 'marginBottom' => 800, 'marginLeft' => 900, 'marginRight' => 900]);
        $baslik = ['bold' => true, 'size' => 13.5, 'color' => '991B1B'];
        $bolum = ['bold' => true, 'size' => 10.5, 'color' => '991B1B'];
        $kalin = ['bold' => true];
        $tabloStil = ['borderSize' => 6, 'borderColor' => '999999', 'cellMargin' => 60];

        $section->addText('İŞ KAZASI İNCELEME VE KÖK NEDEN ANALİZ RAPORU', $baslik, ['alignment' => Jc::CENTER, 'spaceAfter' => 25]);
        $section->addText(
            ($firma?->unvan ?: 'İşyeri').'  ·  Belge No: '.($r->belge_no ?: 'IKR').'  ·  Durum: '.$r->durumEtiketi(),
            ['size' => 9, 'color' => '555555'],
            ['alignment' => Jc::CENTER, 'spaceAfter' => 120]
        );

        $section->addText('1. GENEL BİLGİLER VE KAZA ÖZETİ', $bolum, ['spaceAfter' => 50]);
        $kunye = $section->addTable($tabloStil);
        foreach ([
            ['İşyeri Unvanı / SGK Sicil', ($firma?->unvan ?: '—').' / '.($firma?->sgk_sicil_no ?: '—')],
            ['Kazazede Adı Soyadı / T.C.', ($r->kazazede_ad_soyad ?: '—').' / '.($r->kazazede_tc ?: '—')],
            ['Görevi / Kıdemi', ($r->kazazede_gorev ?: '—').' / '.($r->kazazede_kidem ?: '—')],
            ['Kaza Tarihi / Saati / Yeri', ($r->kaza_tarihi?->format('d.m.Y') ?? '—').' '.($r->kaza_saati ?: '').' — '.($r->kaza_yeri ?: '—')],
            ['Kaza Türü / Ağırlık / Kayıp Gün', $r->kazaTuruEtiketi().' / '.$r->agirlikDerecesiEtiketi().' / '.($r->kayip_gun_sayisi !== null ? $r->kayip_gun_sayisi.' gün' : '—')],
            ['Kaza Oluş Özeti', $r->kaza_tanimi ?: '—'],
            ['SGK Bildirim Durumu', $r->sgk_bildirimi_yapildi ? 'Bildirildi ('.($r->sgk_bildirim_tarihi?->format('d.m.Y') ?? '—').')' : 'Bekliyor (Son: '.(static::sgkSonBildirimTarihi($r->kaza_tarihi)?->format('d.m.Y') ?? '—').')'],
        ] as [$k, $v]) {
            $kunye->addRow();
            $kunye->addCell(3200, ['bgColor' => 'FEF2F2'])->addText($k, $kalin, ['spaceAfter' => 0]);
            $kunye->addCell(6400)->addText((string) $v, [], ['spaceAfter' => 0]);
        }

        $zamanlar = $r->zamanCizelgesiSatirlari();
        if ($zamanlar !== []) {
            $section->addTextBreak(1);
            $section->addText('2. KRONOLOJİK OLAY ZAMAN ÇİZELGESİ', $bolum, ['spaceAfter' => 50]);
            $zTablo = $section->addTable($tabloStil);
            $zTablo->addRow();
            $zTablo->addCell(1400, ['bgColor' => '991B1B'])->addText('Saat', ['bold' => true, 'color' => 'FFFFFF', 'size' => 8.5], ['spaceAfter' => 0]);
            $zTablo->addCell(1600, ['bgColor' => '991B1B'])->addText('Durum', ['bold' => true, 'color' => 'FFFFFF', 'size' => 8.5], ['spaceAfter' => 0]);
            $zTablo->addCell(6600, ['bgColor' => '991B1B'])->addText('Olay Adımı / Açıklama', ['bold' => true, 'color' => 'FFFFFF', 'size' => 8.5], ['spaceAfter' => 0]);
            foreach ($zamanlar as $z) {
                $bg = $z['olay_ani'] ? ['bgColor' => 'FEE2E2'] : [];
                $zTablo->addRow();
                $zTablo->addCell(1400, $bg)->addText($z['saat'] ?: '—', $kalin, ['spaceAfter' => 0]);
                $zTablo->addCell(1600, $bg)->addText($z['olay_ani'] ? 'OLAY ANI' : 'Adım', $z['olay_ani'] ? ['bold' => true, 'color' => '991B1B'] : [], ['spaceAfter' => 0]);
                $zTablo->addCell(6600, $bg)->addText($z['aciklama'] ?: '—', [], ['spaceAfter' => 0]);
            }
        }

        $section->addTextBreak(1);
        $section->addText('3. 5 NEDEN (5 WHYS) VE PARALEL KÖK NEDEN ANALİZİ', $bolum, ['spaceAfter' => 50]);
        $bes = $section->addTable($tabloStil);
        foreach ($r->besNedenSatirlari() as $satir) {
            $bes->addRow();
            $bes->addCell(2800, ['bgColor' => $satir['no'] === 5 ? 'FEF9C3' : 'F9FAFB'])->addText($satir['no'].'. '.$satir['soru'], $kalin, ['spaceAfter' => 0]);
            $bes->addCell(6800, $satir['no'] === 5 ? ['bgColor' => 'FEF9C3'] : [])->addText($satir['yanit'] ?: '—', $satir['no'] === 5 ? $kalin : [], ['spaceAfter' => 0]);
        }

        foreach ($r->ekKokNedenZincirleri() as $zIdx => $zincir) {
            $section->addTextBreak(1);
            $section->addText('Ek Kök Neden Zinciri #'.($zIdx + 1).': '.$zincir['baslangic'], ['bold' => true, 'size' => 9.5, 'color' => '7C2D12'], ['spaceAfter' => 30]);
            $zt = $section->addTable($tabloStil);
            foreach ($zincir['adimlar'] as $aIdx => $adim) {
                $sonMu = $aIdx === count($zincir['adimlar']) - 1;
                $zt->addRow();
                $zt->addCell(2200, ['bgColor' => $sonMu ? 'FEF9C3' : 'F9FAFB'])->addText($sonMu ? 'Kök Neden ('.($aIdx + 1).'. Neden)' : ($aIdx + 1).'. Neden?', $kalin, ['spaceAfter' => 0]);
                $zt->addCell(7400, $sonMu ? ['bgColor' => 'FEF9C3'] : [])->addText($adim, $sonMu ? $kalin : [], ['spaceAfter' => 0]);
            }
        }

        $section->addTextBreak(1);
        $section->addText('4. BALIK KILÇIĞI (ISHIKAWA) — 6M ANALİZİ', $bolum, ['spaceAfter' => 50]);
        $fbTablo = $section->addTable($tabloStil);
        $fbTablo->addRow();
        $fbTablo->addCell(2800, ['bgColor' => '1E293B'])->addText('6M Kategorisi', ['bold' => true, 'color' => 'FFFFFF', 'size' => 8.5], ['spaceAfter' => 0]);
        $fbTablo->addCell(6800, ['bgColor' => '1E293B'])->addText('Tespit Edilen Nedenler', ['bold' => true, 'color' => 'FFFFFF', 'size' => 8.5], ['spaceAfter' => 0]);
        foreach ($r->balikKilcigiKategorileri() as $kat) {
            $fbTablo->addRow();
            $fbTablo->addCell(2800, ['bgColor' => 'F8FAFC'])->addText($kat['etiket'], $kalin, ['spaceAfter' => 0]);
            $fbTablo->addCell(6800)->addText($kat['nedenler'] !== [] ? implode(' · ', $kat['nedenler']) : '—', [], ['spaceAfter' => 0]);
        }

        $section->addTextBreak(1);
        $hiyerarsi = $r->kontrolHiyerarsisiOzeti();
        $section->addText('5. DÜZELTİCİ VE ÖNLEYİCİ FAALİYETLER (DÖF — 5 BASAMAKLI KONTROL HİYERARŞİSİ)', $bolum, ['spaceAfter' => 30]);
        $section->addText($hiyerarsi['baslik'].' — '.$hiyerarsi['mesaj'], ['size' => 8.5, 'italic' => true, 'color' => '334155'], ['spaceAfter' => 50]);
        $dofTablo = $section->addTable($tabloStil);
        $dofTablo->addRow();
        foreach ([['#', 500], ['Kontrol Hiyerarşisi', 2100], ['Düzeltici / Önleyici Faaliyet', 3800], ['Sorumlu', 1600], ['Hedef Tarih', 1600]] as [$h, $w]) {
            $dofTablo->addCell($w, ['bgColor' => '991B1B'])->addText($h, ['bold' => true, 'color' => 'FFFFFF', 'size' => 8.5], ['spaceAfter' => 0]);
        }
        $doflar = $r->dofSatirlari();
        if ($doflar === []) {
            $dofTablo->addRow();
            $dofTablo->addCell(9600, ['gridSpan' => 5])->addText('DÖF maddesi girilmemiş.', ['italic' => true], ['spaceAfter' => 0]);
        } else {
            foreach ($doflar as $i => $d) {
                $dofTablo->addRow();
                $dofTablo->addCell(500)->addText((string) ($i + 1), $kalin, ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
                $dofTablo->addCell(2100)->addText($r->dofTipEtiketi($d['tip'] ?? null), ['size' => 8.5], ['spaceAfter' => 0]);
                $dofTablo->addCell(3800)->addText((string) ($d['aciklama'] ?? '—'), [], ['spaceAfter' => 0]);
                $dofTablo->addCell(1600)->addText((string) ($d['sorumlu'] ?? '—'), [], ['spaceAfter' => 0]);
                $dofTablo->addCell(1600)->addText((string) ($d['hedef_tarih'] ?? '—'), [], ['spaceAfter' => 0]);
            }
        }

        if (filled($r->kritik_notlar)) {
            $section->addTextBreak(1);
            $section->addText('6. KRİTİK NOTLAR VE GÖZLEMLER', $bolum, ['spaceAfter' => 40]);
            $section->addText((string) $r->kritik_notlar, [], ['alignment' => Jc::BOTH, 'spaceAfter' => 60]);
        }

        $section->addTextBreak(2);
        $imza = $section->addTable(['borderSize' => 0, 'cellMargin' => 60]);
        $imza->addRow();
        $imza->addCell(3200)->addText("İŞ GÜVENLİĞİ UZMANI\n".($r->rapor_hazirlayan ?: ($firma?->igu?->ad_soyad ?: '........................'))."\nİmza", ['size' => 9], ['alignment' => Jc::CENTER]);
        $imza->addCell(3200)->addText("İŞYERİ HEKİMİ\n".($r->isyeri_hekimi_adi ?: ($firma?->isyeriHekimi?->ad_soyad ?: '........................'))."\nİmza", ['size' => 9], ['alignment' => Jc::CENTER]);
        $imza->addCell(3200)->addText("İŞVEREN / VEKİLİ\n".($firma?->isveren_vekili ?: ($firma?->isveren_ad ?: '........................'))."\nKaşe / İmza", ['size' => 9], ['alignment' => Jc::CENTER]);

        $gecici = tempnam(sys_get_temp_dir(), 'mehse-ikr').'.docx';
        IOFactory::createWriter($phpWord, 'Word2007')->save($gecici);

        $ad = 'is-kazasi-raporu-'.Str::slug($firma?->unvan ?? 'firma').'.docx';

        return response()->streamDownload(function () use ($gecici) {
            echo file_get_contents($gecici);
            @unlink($gecici);
        }, $ad, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ]);
    }

    /**
     * 5 Sekmeli İş Kazası & Kök Neden Analizi Excel (.xlsx) çıktısı:
     * 1) Kaza Ozeti  2) Zaman Cizelgesi  3) 5 Neden ve Kok Neden  4) Balik Kilcigi 6M  5) DOF ve Onlemler
     */
    public static function excel(IsKazasiRaporu $r): StreamedResponse
    {
        ExcelBellek::artir();
        $r->loadMissing(['firma.igu', 'firma.isyeriHekimi']);
        $firma = $r->firma;

        $kitap = new Spreadsheet;
        $kenarlik = [
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => 'CBD5E1'],
                ],
            ],
        ];

        // ---- SEKME 1: KAZA ÖZETİ ----
        $s1 = $kitap->getActiveSheet();
        $s1->setTitle('Kaza Ozeti');
        $s1->setCellValue('A1', 'MEHSE İSG · İŞ KAZASI İNCELEME VE KÖK NEDEN ANALİZ RAPORU');
        $s1->mergeCells('A1:B1');
        $s1->getStyle('A1')->getFont()->setBold(true)->setSize(12.5)->getColor()->setRGB('FFFFFF');
        $s1->getStyle('A1:B1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('991B1B');

        $hiyerarsi = $r->kontrolHiyerarsisiOzeti();
        $yaralanmaMetin = collect($r->yaralanmaSatirlari())
            ->map(fn (array $y) => $y['bolge'].' — '.$y['tur'].($y['aciklama'] ? " ({$y['aciklama']})" : ''))
            ->implode("\n") ?: 'Belirtilmedi';
        $kinneyMetin = $r->kinneyDoluMu()
            ? $r->kinneySonucu()['puan'].' — '.$r->kinneySonucu()['duzey']." (O:{$r->kinney_olasilik} × F:{$r->kinney_frekans} × Ş:{$r->kinney_siddet})"
            : 'Girilmedi';

        $ozetSatirlar = [
            ['Belge No / Durum', ($r->belge_no ?: '—').' / '.$r->durumEtiketi()],
            ['İşyeri Unvanı / SGK Sicil', ($firma?->unvan ?: '—').' / '.($firma?->sgk_sicil_no ?: '—')],
            ['Kazazede Ad Soyad / T.C.', ($r->kazazede_ad_soyad ?: '—').' / '.($r->kazazede_tc ?: '—')],
            ['Görev / Kıdem', ($r->kazazede_gorev ?: '—').' / '.($r->kazazede_kidem ?: '—')],
            ['Kaza Tarihi / Saati / Yeri', ($r->kaza_tarihi?->format('d.m.Y') ?? '—').' '.($r->kaza_saati ?: '').' — '.($r->kaza_yeri ?: '—')],
            ['Kaza Türü / Ağırlık / Kayıp Gün', $r->kazaTuruEtiketi().' / '.$r->agirlikDerecesiEtiketi().' / '.($r->kayip_gun_sayisi !== null ? $r->kayip_gun_sayisi.' gün' : '—')],
            ['Kaza Özeti', (string) ($r->kaza_tanimi ?: '—')],
            ['Yaralanma(lar)', $yaralanmaMetin],
            ['Fine-Kinney Risk Puanı', $kinneyMetin],
            ['SGK 3 İş Günü Bildirim', $r->sgk_bildirimi_yapildi ? 'Yapıldı ('.($r->sgk_bildirim_tarihi?->format('d.m.Y') ?? '—').')' : 'Bekliyor · Son Gün: '.($r->sgkSonTarih()?->format('d.m.Y') ?? '—')],
            ['Kontrol Hiyerarşisi Değerlendirmesi', $hiyerarsi['baslik'].' — '.$hiyerarsi['mesaj']],
            ['Kritik Notlar', (string) ($r->kritik_notlar ?: '—')],
        ];
        $row = 3;
        foreach ($ozetSatirlar as [$k, $v]) {
            $s1->setCellValue("A{$row}", $k);
            $s1->setCellValue("B{$row}", $v);
            $s1->getStyle("A{$row}")->getFont()->setBold(true);
            $s1->getStyle("A{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FEF2F2');
            $s1->getStyle("A{$row}:B{$row}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
            $row++;
        }
        $s1->getStyle('A3:B'.($row - 1))->applyFromArray($kenarlik);
        $s1->getColumnDimension('A')->setWidth(32);
        $s1->getColumnDimension('B')->setWidth(78);

        // ---- SEKME 2: ZAMAN ÇİZELGESİ ----
        $s2 = $kitap->createSheet();
        $s2->setTitle('Zaman Cizelgesi');
        $s2->fromArray(['#', 'Saat', 'Olay Anı?', 'Olay Adımı / Kronolojik Açıklama'], null, 'A1');
        $s2->getStyle('A1:D1')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $s2->getStyle('A1:D1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('991B1B');
        $r2 = 2;
        foreach ($r->zamanCizelgesiSatirlari() as $idx => $z) {
            $s2->fromArray([$idx + 1, $z['saat'] ?: '—', $z['olay_ani'] ? 'OLAY ANI' : 'Adım', $z['aciklama']], null, "A{$r2}");
            if ($z['olay_ani']) {
                $s2->getStyle("A{$r2}:D{$r2}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FEE2E2');
                $s2->getStyle("B{$r2}:C{$r2}")->getFont()->setBold(true)->getColor()->setRGB('991B1B');
            }
            $s2->getStyle("A{$r2}:D{$r2}")->getAlignment()->setWrapText(true);
            $r2++;
        }
        if ($r2 === 2) {
            $s2->setCellValue('A2', 'Zaman çizelgesi adımı girilmemiş.');
            $s2->mergeCells('A2:D2');
            $r2 = 3;
        }
        $s2->getStyle('A1:D'.($r2 - 1))->applyFromArray($kenarlik);
        foreach (['A' => 6, 'B' => 12, 'C' => 14, 'D' => 74] as $col => $w) {
            $s2->getColumnDimension($col)->setWidth($w);
        }
        $s2->freezePane('A2');

        // ---- SEKME 3: 5 NEDEN & PARALEL KÖK NEDEN ZİNCİRLERİ ----
        $s3 = $kitap->createSheet();
        $s3->setTitle('5 Neden ve Kok Neden');
        $s3->fromArray(['Zincir', 'Adım', 'Soru / Başlangıç', 'Yanıt / Kök Neden'], null, 'A1');
        $s3->getStyle('A1:D1')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $s3->getStyle('A1:D1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('B45309');
        $r3 = 2;
        foreach ($r->besNedenSatirlari() as $satir) {
            $s3->fromArray(['Ana 5 Neden', $satir['no'].'. Neden', $satir['soru'], $satir['yanit'] ?: '—'], null, "A{$r3}");
            if ($satir['no'] === 5) {
                $s3->getStyle("A{$r3}:D{$r3}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FEF9C3');
                $s3->getStyle("A{$r3}:D{$r3}")->getFont()->setBold(true);
            }
            $s3->getStyle("A{$r3}:D{$r3}")->getAlignment()->setWrapText(true);
            $r3++;
        }
        foreach ($r->ekKokNedenZincirleri() as $zIdx => $zincir) {
            foreach ($zincir['adimlar'] as $aIdx => $adim) {
                $sonMu = $aIdx === count($zincir['adimlar']) - 1;
                $s3->fromArray([
                    'Ek Zincir #'.($zIdx + 1),
                    $sonMu ? 'Kök Neden' : ($aIdx + 1).'. Neden',
                    $zincir['baslangic'],
                    $adim,
                ], null, "A{$r3}");
                if ($sonMu) {
                    $s3->getStyle("A{$r3}:D{$r3}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FEF9C3');
                    $s3->getStyle("A{$r3}:D{$r3}")->getFont()->setBold(true);
                }
                $s3->getStyle("A{$r3}:D{$r3}")->getAlignment()->setWrapText(true);
                $r3++;
            }
        }
        $s3->getStyle('A1:D'.($r3 - 1))->applyFromArray($kenarlik);
        foreach (['A' => 16, 'B' => 14, 'C' => 36, 'D' => 58] as $col => $w) {
            $s3->getColumnDimension($col)->setWidth($w);
        }
        $s3->freezePane('A2');

        // ---- SEKME 4: BALIK KILÇIĞI (6M) ----
        $s4 = $kitap->createSheet();
        $s4->setTitle('Balik Kilcigi 6M');
        $s4->fromArray(['6M Kategorisi', 'Bulgu Sayısı', 'Tespit Edilen Nedenler'], null, 'A1');
        $s4->getStyle('A1:C1')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $s4->getStyle('A1:C1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1E293B');
        $r4 = 2;
        foreach ($r->balikKilcigiKategorileri() as $kat) {
            $s4->fromArray([
                $kat['etiket'],
                count($kat['nedenler']),
                $kat['nedenler'] !== [] ? implode("\n", array_map(fn ($n) => '• '.$n, $kat['nedenler'])) : '—',
            ], null, "A{$r4}");
            $s4->getStyle("A{$r4}:C{$r4}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
            $s4->getStyle("A{$r4}")->getFont()->setBold(true);
            $r4++;
        }
        $s4->getStyle('A1:C'.($r4 - 1))->applyFromArray($kenarlik);
        foreach (['A' => 28, 'B' => 14, 'C' => 70] as $col => $w) {
            $s4->getColumnDimension($col)->setWidth($w);
        }
        $s4->freezePane('A2');

        // ---- SEKME 5: DÖF & ÖNLEM HİYERARŞİSİ ----
        $s5 = $kitap->createSheet();
        $s5->setTitle('DOF ve Onlemler');
        $s5->fromArray(['#', 'Basamak', 'Kontrol Hiyerarşisi', 'Düzeltici / Önleyici Faaliyet', 'Sorumlu', 'Hedef Tarih', 'Durum'], null, 'A1');
        $s5->getStyle('A1:G1')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $s5->getStyle('A1:G1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('15803D');
        $r5 = 2;
        foreach ($r->dofSatirlari() as $i => $d) {
            $anahtar = KokNedenAnalizMotoru::hiyerarsiAnahtari($d['tip'] ?? null);
            $seviye = KokNedenAnalizMotoru::KONTROL_HIYERARSISI[$anahtar]['seviye'] ?? 4;
            $s5->fromArray([
                $i + 1,
                $seviye.'. Basamak',
                $r->dofTipEtiketi($d['tip'] ?? null),
                (string) ($d['aciklama'] ?? ''),
                (string) ($d['sorumlu'] ?? '—'),
                ! empty($d['hedef_tarih']) ? Carbon::parse($d['hedef_tarih'])->format('d.m.Y') : '—',
                $r->dofDurumEtiketi($d['durum'] ?? null),
            ], null, "A{$r5}");
            $s5->getStyle("A{$r5}:G{$r5}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
            $r5++;
        }
        if ($r5 === 2) {
            $s5->setCellValue('A2', 'DÖF maddesi tanımlanmamış.');
            $s5->mergeCells('A2:G2');
            $r5 = 3;
        }
        $s5->getStyle('A1:G'.($r5 - 1))->applyFromArray($kenarlik);
        foreach (['A' => 6, 'B' => 13, 'C' => 30, 'D' => 50, 'E' => 20, 'F' => 14, 'G' => 14] as $col => $w) {
            $s5->getColumnDimension($col)->setWidth($w);
        }
        $s5->freezePane('A2');

        $kitap->setActiveSheetIndex(0);
        $gecici = tempnam(sys_get_temp_dir(), 'mehse-ikr').'.xlsx';
        (new Xlsx($kitap))->save($gecici);

        $ad = 'is-kazasi-kok-neden-'.Str::slug($firma?->unvan ?? 'firma').'.xlsx';

        return response()->streamDownload(function () use ($gecici) {
            echo file_get_contents($gecici);
            @unlink($gecici);
        }, $ad);
    }

    /**
     * 6331 s.K. m.14 & 5510 s.K. m.13 uyarınca kazadan sonraki 3 iş günü son bildirim tarihi.
     * Hafta sonları ve Türkiye resmî / dinî bayram tatilleri (SgkBildirimSayaci) atlanarak hesaplanır.
     */
    public static function sgkSonBildirimTarihi(?CarbonInterface $kazaTarihi): ?Carbon
    {
        if (! $kazaTarihi) {
            return null;
        }

        return SgkBildirimSayaci::isGunuEkle(
            \Illuminate\Support\Carbon::parse($kazaTarihi->toDateString()),
            SgkBildirimSayaci::IS_GUNU,
        );
    }

    /**
     * İş Kazası Sonrası İşe Dönüş Eğitimi Tutanağı (Eğitim Yönetmeliği m.6/4).
     *
     * @param  array{egitim_tarihi?: ?string, ise_donus_tarihi?: ?string, egitim_suresi?: ?string, istirahat_baslangic?: ?string, istirahat_bitis?: ?string, ek_not?: ?string}  $ek
     */
    public static function donusEgitimiPdf(IsKazasiRaporu $r, array $ek = []): StreamedResponse
    {
        $r->loadMissing(['firma.igu', 'firma.isyeriHekimi']);

        $pdf = Pdf::loadView('pdf.is-kazasi-donus-egitimi', [
            'rapor' => $r,
            'firma' => $r->firma,
            'ek' => $ek,
        ])->setPaper('a4');

        $ad = 'is-kazasi-ise-donus-egitimi-'.Str::slug($r->kazazede_ad_soyad ?: ($r->firma?->unvan ?? 'firma')).'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $ad);
    }

    /**
     * SGK İl Müdürlüğü'ne İş Kazası Bildirim Üst Yazısı (PDF) — 5510 m.13 / 6331 m.14.
     */
    public static function sgkBildirimYazisiPdf(IsKazasiRaporu $r): StreamedResponse
    {
        $r->loadMissing(['firma.igu', 'firma.isyeriHekimi']);
        $sonTarih = static::sgkSonBildirimTarihi($r->kaza_tarihi);

        $pdf = Pdf::loadView('pdf.is-kazasi-sgk-bildirim', [
            'rapor' => $r,
            'firma' => $r->firma,
            'sonBildirimTarihi' => $sonTarih,
        ])->setPaper('a4');

        $ad = 'sgk-is-kazasi-bildirim-ust-yazisi-'.Str::slug($r->kazazede_ad_soyad ?: ($r->firma?->unvan ?? 'firma')).'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $ad);
    }

    /**
     * SGK İl Müdürlüğü'ne İş Kazası Bildirim Üst Yazısı — düzenlenebilir Word (.docx).
     */
    public static function sgkBildirimYazisiWord(IsKazasiRaporu $r): StreamedResponse
    {
        $r->loadMissing(['firma.igu', 'firma.isyeriHekimi']);
        $firma = $r->firma;
        $sonTarih = static::sgkSonBildirimTarihi($r->kaza_tarihi);

        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName('Calibri');
        $phpWord->setDefaultFontSize(10.5);

        $section = $phpWord->addSection([
            'marginTop' => 900,
            'marginBottom' => 900,
            'marginLeft' => 1100,
            'marginRight' => 1100,
        ]);

        $baslikStil = ['bold' => true, 'size' => 12];
        $altBaslik = ['bold' => true, 'size' => 10.5];
        $kalin = ['bold' => true];
        $soluk = ['size' => 9, 'color' => '555555'];

        $section->addText('T.C.', $baslikStil, ['alignment' => Jc::CENTER, 'spaceAfter' => 20]);
        $section->addText('SOSYAL GÜVENLİK KURUMU BAŞKANLIĞI', $baslikStil, ['alignment' => Jc::CENTER, 'spaceAfter' => 20]);
        $section->addText(
            mb_strtoupper(($firma?->il ?: '................').' SOSYAL GÜVENLİK İL MÜDÜRLÜĞÜNE', 'UTF-8'),
            $baslikStil,
            ['alignment' => Jc::CENTER, 'spaceAfter' => 200]
        );

        $ustBilgi = $section->addTable(['borderSize' => 0, 'cellMargin' => 60, 'width' => 100 * 50]);
        $ustBilgi->addRow();
        $ustBilgi->addCell(6200)->addText('Sayı: '.($r->belge_no ?: 'İK-SGK').'   |   Konu: İş Kazası Bildirimi (5510 s.K. m.13 / 6331 s.K. m.14)', $kalin);
        $ustBilgi->addCell(2800)->addText('Tarih: '.now()->format('d.m.Y'), $kalin, ['alignment' => Jc::END]);

        $section->addTextBreak(1);

        $ilgiMetni = 'İlgi: 5510 sayılı Sosyal Sigortalar ve Genel Sağlık Sigortası Kanununun 13 üncü maddesi ve 6331 sayılı İş Sağlığı ve Güvenliği Kanununun 14 üncü maddesi.';
        $section->addText($ilgiMetni, $soluk, ['spaceAfter' => 140]);

        $kazaTarihStr = $r->kaza_tarihi?->format('d.m.Y') ?? '..../..../20..';
        $kazaSaatStr = $r->kaza_saati ?: '....:....';
        $unvan = $firma?->unvan ?: '................................................';
        $sgkNo = $firma?->sgk_sicil_no ?: '................................';

        $govde = "Müdürlüğünüzde {$sgkNo} işyeri sicil numarası ile işlem görmekte olan {$unvan} unvanlı işyerimizde çalışan {$r->kazazede_ad_soyad} (T.C. Kimlik No: ".($r->kazazede_tc ?: '....................')."), {$kazaTarihStr} tarihinde saat {$kazaSaatStr} sıralarında iş kazası geçirmiştir.";
        $section->addText($govde, [], ['alignment' => Jc::BOTH, 'spaceAfter' => 120]);

        $bildirimMetni = 'Söz konusu iş kazası, 5510 sayılı Kanunun 13 üncü maddesi ve 6331 sayılı Kanunun 14 üncü maddesi uyarınca kazadan sonraki 3 (üç) iş günü yasal süresi içerisinde (Son Yasal Bildirim Tarihi: '.($sonTarih?->format('d.m.Y') ?? '—').') Kurumunuz e-SGK İş Kazası ve Meslek Hastalığı Bildirim Sistemi üzerinden bildirilmiş olup, olaya ilişkin özet bilgiler ve inceleme evrakı bilgilerinize ve gereğine arz olunur.';
        $section->addText($bildirimMetni, [], ['alignment' => Jc::BOTH, 'spaceAfter' => 160]);

        $section->addText('İŞYERİ VE İŞ KAZASI ÖZET BİLGİLERİ', $altBaslik, ['spaceAfter' => 80]);

        $tablo = $section->addTable([
            'borderSize' => 6,
            'borderColor' => '999999',
            'cellMargin' => 70,
        ]);
        $satirlar = [
            ['İşyeri Unvanı', $unvan],
            ['SGK İşyeri Sicil No', $sgkNo],
            ['İşyeri Adresi', $firma?->adres ?: '—'],
            ['Kazazede Adı Soyadı / T.C.', trim(($r->kazazede_ad_soyad ?: '—').' / '.($r->kazazede_tc ?: '—'))],
            ['Görevi / Kıdemi', trim(($r->kazazede_gorev ?: '—').' / '.($r->kazazede_kidem ?: '—'))],
            ['Kaza Tarihi / Saati / Yeri', "{$kazaTarihStr} — {$kazaSaatStr} — ".($r->kaza_yeri ?: '—')],
            ['Kaza Türü / Ağırlık', ($r->kazaTuruEtiketi() ?: '—').' / '.($r->agirlikDerecesiEtiketi() ?: '—')],
            ['Tahmini Kayıp Gün / İstirahat', $r->kayip_gun_sayisi !== null ? $r->kayip_gun_sayisi.' gün' : 'Belirleniyor / Rapor bekleniyor'],
            ['Kaza Özeti', $r->kaza_tanimi ?: '—'],
            ['SGK e-Bildirim Durumu', $r->sgk_bildirimi_yapildi ? 'Yapıldı ('.($r->sgk_bildirim_tarihi?->format('d.m.Y') ?? 'tarih belirtilmedi').')' : '3 iş günü içinde tamamlanacak (Son: '.($sonTarih?->format('d.m.Y') ?? '—').')'],
        ];

        foreach ($satirlar as [$etiket, $deger]) {
            $tablo->addRow();
            $tablo->addCell(3200, ['bgColor' => 'F3F4F6'])->addText($etiket, $kalin, ['spaceAfter' => 0]);
            $tablo->addCell(6200)->addText((string) $deger, [], ['spaceAfter' => 0]);
        }

        $section->addTextBreak(1);
        $section->addText('EKLER:', $altBaslik, ['spaceAfter' => 40]);
        $section->addText('1. İş Kazası İnceleme ve Kök Neden Analiz Raporu (Belge No: '.($r->belge_no ?: '—').')', [], ['spaceAfter' => 20]);
        $section->addText('2. SGK e-Bildirim Çıktısı / İş Kazası Bildirim Formu', [], ['spaceAfter' => 20]);
        $section->addText('3. Varsa Tanık İfade Tutanakları ve Hastane / İş Göremezlik Raporu Fotokopisi', [], ['spaceAfter' => 200]);

        $imza = $section->addTable(['borderSize' => 0, 'cellMargin' => 60]);
        $imza->addRow();
        $imza->addCell(4700)->addText(
            "İş Güvenliği Uzmanı\n".($r->rapor_hazirlayan ?: ($firma?->igu?->ad_soyad ?: '........................'))."\nİmza",
            ['size' => 9.5],
            ['alignment' => Jc::CENTER]
        );
        $imza->addCell(4700)->addText(
            "İşveren / İşveren Vekili\n".($firma?->isveren_vekili ?: ($firma?->isveren_ad ?: '........................'))."\nKaşe / İmza",
            ['size' => 9.5],
            ['alignment' => Jc::CENTER]
        );

        $gecici = tempnam(sys_get_temp_dir(), 'mehse-sgk-yazi').'.docx';
        IOFactory::createWriter($phpWord, 'Word2007')->save($gecici);

        $ad = 'sgk-is-kazasi-bildirim-ust-yazisi-'.Str::slug($r->kazazede_ad_soyad ?: ($firma?->unvan ?? 'firma')).'.docx';

        return response()->streamDownload(function () use ($gecici) {
            echo file_get_contents($gecici);
            @unlink($gecici);
        }, $ad, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ]);
    }
}
