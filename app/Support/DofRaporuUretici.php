<?php

namespace App\Support;

use App\Models\DofRaporu;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * DÖF (Düzeltici ve Önleyici Faaliyet) Raporu PDF ve düzenlenebilir Word (.docx) üretimi.
 */
class DofRaporuUretici
{
    /** @param  bool  $imzali  false = imzasız (matbu): kaşe/imza görselleri basılmaz */
    public static function pdf(DofRaporu $d, bool $imzali = true): StreamedResponse
    {
        $d->loadMissing('firma');

        $pdf = Pdf::loadView('pdf.dof-raporu', [
            'imzali' => $imzali,
            'rapor' => $d,
            'firma' => $d->firma,
        ])->setPaper('a4', 'landscape');

        $ad = 'dof-raporu-'.Str::slug($d->firma?->unvan ?? 'firma').'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $ad);
    }

    /**
     * Düzeltici ve Önleyici Faaliyetler (DÖF) Raporu — yatay düzenlenebilir Word (.docx).
     */
    public static function word(DofRaporu $d): StreamedResponse
    {
        $d->loadMissing(['firma.igu', 'firma.isyeriHekimi']);
        $firma = $d->firma;

        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName('Calibri');
        $phpWord->setDefaultFontSize(9.5);

        $section = $phpWord->addSection([
            'orientation' => 'landscape',
            'marginTop' => 650,
            'marginBottom' => 650,
            'marginLeft' => 700,
            'marginRight' => 700,
        ]);

        $baslik = ['bold' => true, 'size' => 13.5, 'color' => '0F766E'];
        $kalin = ['bold' => true];
        $tabloStil = ['borderSize' => 6, 'borderColor' => '999999', 'cellMargin' => 55];

        $section->addText('DÜZELTİCİ VE ÖNLEYİCİ FAALİYET (DÖF) RAPORU', $baslik, ['alignment' => Jc::CENTER, 'spaceAfter' => 25]);
        $section->addText(
            ($firma?->unvan ?: 'İşyeri').'  ·  Belge No: '.($d->belge_no ?: 'DOF').'  ·  Tarih: '.($d->rapor_tarihi?->format('d.m.Y') ?? now()->format('d.m.Y')),
            ['size' => 9, 'color' => '555555'],
            ['alignment' => Jc::CENTER, 'spaceAfter' => 120]
        );

        $kunye = $section->addTable($tabloStil);
        $kunye->addRow();
        $kunye->addCell(2400, ['bgColor' => 'F0FDFA'])->addText('İşyeri Unvanı', $kalin, ['spaceAfter' => 0]);
        $kunye->addCell(5100)->addText((string) ($firma?->unvan ?: '—'), [], ['spaceAfter' => 0]);
        $kunye->addCell(2400, ['bgColor' => 'F0FDFA'])->addText('SGK Sicil / Tehlike Sınıfı', $kalin, ['spaceAfter' => 0]);
        $kunye->addCell(4800)->addText(($firma?->sgk_sicil_no ?: '—').' / '.($firma?->tehlikeSinifiEtiketi() ?: '—'), [], ['spaceAfter' => 0]);

        $kunye->addRow();
        $kunye->addCell(2400, ['bgColor' => 'F0FDFA'])->addText('İşyeri Adresi', $kalin, ['spaceAfter' => 0]);
        $kunye->addCell(5100)->addText((string) ($firma?->adres ?: '—'), [], ['spaceAfter' => 0]);
        $kunye->addCell(2400, ['bgColor' => 'F0FDFA'])->addText('Hazırlayan (İGU)', $kalin, ['spaceAfter' => 0]);
        $kunye->addCell(4800)->addText((string) ($d->hazirlayan ?: ($firma?->igu?->ad_soyad ?: '—')), [], ['spaceAfter' => 0]);

        $section->addTextBreak(1);

        $t = $section->addTable($tabloStil);
        $t->addRow();
        foreach ([
            ['#', 550],
            ['Bölüm / Konum', 1900],
            ['Tespit Edilen Uygunsuzluk', 3500],
            ['Önerilen Düzeltici / Önleyici Faaliyet', 3850],
            ['Sorumlu', 1800],
            ['Termin', 1200],
            ['Öncelik', 950],
            ['Durum', 950],
        ] as [$h, $w]) {
            $t->addCell($w, ['bgColor' => '0F766E'])->addText($h, ['bold' => true, 'color' => 'FFFFFF', 'size' => 8.5], ['spaceAfter' => 0]);
        }

        $maddeler = is_array($d->maddeler) ? $d->maddeler : [];
        if ($maddeler === []) {
            $t->addRow();
            $t->addCell(14700, ['gridSpan' => 8])->addText('DÖF maddesi bulunmuyor.', ['italic' => true], ['spaceAfter' => 0]);
        } else {
            foreach ($maddeler as $i => $m) {
                $t->addRow();
                $t->addCell(550)->addText((string) ($i + 1), ['bold' => true], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
                $t->addCell(1900)->addText((string) ($m['bolum'] ?? ($m['lokasyon'] ?? '—')), ['size' => 8.8], ['spaceAfter' => 0]);
                $t->addCell(3500)->addText((string) ($m['tespit'] ?? ($m['uygunsuzluk'] ?? '—')), ['size' => 8.8], ['spaceAfter' => 0]);
                $t->addCell(3850)->addText((string) ($m['oneri'] ?? ($m['aksiyon'] ?? '—')), ['size' => 8.8], ['spaceAfter' => 0]);
                $t->addCell(1800)->addText((string) ($m['sorumlu'] ?? '—'), ['size' => 8.8], ['spaceAfter' => 0]);
                $t->addCell(1200)->addText((string) ($m['termin'] ?? ($m['hedef_tarih'] ?? '—')), ['size' => 8.5], ['spaceAfter' => 0]);
                $t->addCell(950)->addText((string) ($m['oncelik'] ?? 'Normal'), ['size' => 8.5], ['spaceAfter' => 0]);
                $t->addCell(950)->addText((string) ($m['durum'] ?? 'Açık'), ['size' => 8.5], ['spaceAfter' => 0]);
            }
        }

        $section->addTextBreak(1);
        $imza = $section->addTable(['borderSize' => 0, 'cellMargin' => 60]);
        $imza->addRow();
        $imza->addCell(7350)->addText("HAZIRLAYAN (İŞ GÜVENLİĞİ UZMANI)\n".($d->hazirlayan ?: ($firma?->igu?->ad_soyad ?: '........................'))."\nKaşe / İmza", ['size' => 9], ['alignment' => Jc::CENTER]);
        $imza->addCell(7350)->addText("ONAYLAYAN (İŞVEREN / VEKİLİ)\n".($firma?->isveren_vekili ?: ($firma?->isveren_ad ?: '........................'))."\nKaşe / İmza", ['size' => 9], ['alignment' => Jc::CENTER]);

        $gecici = tempnam(sys_get_temp_dir(), 'mehse-dof').'.docx';
        IOFactory::createWriter($phpWord, 'Word2007')->save($gecici);

        $ad = 'dof-raporu-'.Str::slug($firma?->unvan ?? 'firma').'.docx';

        return response()->streamDownload(function () use ($gecici) {
            echo file_get_contents($gecici);
            @unlink($gecici);
        }, $ad, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ]);
    }
}
