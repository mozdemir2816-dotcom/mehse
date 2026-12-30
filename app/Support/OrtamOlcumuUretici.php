<?php

namespace App\Support;

use App\Models\OrtamOlcumu;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpWord\IOFactory as WordIOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ortam Ölçümleri çıktıları:
 * - PDF Değerlendirme & Takip Raporu (dompdf, A4 yatay)
 * - Word (.docx) Düzenlenebilir Değerlendirme Raporu (PhpWord, A4 yatay)
 * - Ölçüm Defteri Excel'i (güncel ölçümler + aksiyonlar + geçmiş ölçümler sayfası).
 */
class OrtamOlcumuUretici
{
    public static function pdf(
        OrtamOlcumu $olcum,
        ?string $degerlendirmeGorusu = null,
        ?string $labYetkiDurumu = null,
    ): StreamedResponse {
        $olcum->loadMissing(['firma.igu', 'firma.isyeriHekimi']);
        $satirlar = $olcum->olcumler ?? [];
        $yetki = $labYetkiDurumu ?: self::satirlardanYetkiDurumu($satirlar);
        $gorus = filled($degerlendirmeGorusu)
            ? trim((string) $degerlendirmeGorusu)
            : OrtamOlcumHesapMotoru::otomatikDegerlendirmeGorusu($satirlar, $yetki);

        $pdf = Pdf::loadView('pdf.ortam-olcumleri', [
            'olcum' => $olcum,
            'firma' => $olcum->firma,
            'sonuclar' => config('isg.ortam_olcum.sonuclar'),
            'labYetkiDurumu' => $yetki,
            'labYetkiBilgi' => OrtamOlcumHesapMotoru::labYetkiSecenekleri()[$yetki] ?? null,
            'kategoriOzeti' => OrtamOlcumHesapMotoru::kategoriOzeti($satirlar),
            'kimyasalSinerji' => OrtamOlcumHesapMotoru::kimyasalToplamEtkiAnalizi($satirlar),
            'degerlendirmeGorusu' => $gorus,
            'dayanaklar' => OrtamOlcumHesapMotoru::mevzuatDayanaklari($satirlar),
        ])->setPaper('a4', 'landscape');

        $ad = 'ortam-olcumleri-'.Str::slug($olcum->firma?->unvan ?? 'firma').'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $ad);
    }

    /** Düzenlenebilir A4 Yatay İş Hijyeni / Ortam Ölçümleri Değerlendirme Raporu Word (.docx). */
    public static function word(
        OrtamOlcumu $olcum,
        ?string $degerlendirmeGorusu = null,
        ?string $labYetkiDurumu = null,
    ): StreamedResponse {
        $olcum->loadMissing(['firma.igu', 'firma.isyeriHekimi']);
        $firma = $olcum->firma;
        $satirlar = $olcum->olcumler ?? [];
        $sonuclar = config('isg.ortam_olcum.sonuclar', []);
        $terminler = config('isg.ortam_olcum.termin_durumlari', []);
        $yetki = $labYetkiDurumu ?: self::satirlardanYetkiDurumu($satirlar);
        $yetkiBilgi = OrtamOlcumHesapMotoru::labYetkiSecenekleri()[$yetki] ?? null;
        $gorus = filled($degerlendirmeGorusu)
            ? trim((string) $degerlendirmeGorusu)
            : OrtamOlcumHesapMotoru::otomatikDegerlendirmeGorusu($satirlar, $yetki);
        $katOzeti = OrtamOlcumHesapMotoru::kategoriOzeti($satirlar);
        $sinerji = OrtamOlcumHesapMotoru::kimyasalToplamEtkiAnalizi($satirlar);
        $dayanaklar = OrtamOlcumHesapMotoru::mevzuatDayanaklari($satirlar);

        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName('Calibri');
        $phpWord->setDefaultFontSize(8.5);

        $section = $phpWord->addSection([
            'orientation' => 'landscape',
            'marginTop' => 650, 'marginBottom' => 650, 'marginLeft' => 650, 'marginRight' => 650,
        ]);

        $section->addText('İŞ HİJYENİ / ORTAM ÖLÇÜMLERİ DEĞERLENDİRME VE TAKİP RAPORU', ['bold' => true, 'size' => 13, 'color' => '0F766E'], ['alignment' => Jc::CENTER, 'spaceAfter' => 30]);
        $section->addText(
            ($firma?->unvan ?: 'İşyeri').'  ·  SGK: '.($firma?->sgk_sicil_no ?: '—').'  ·  Tarih: '.now('Europe/Istanbul')->format('d.m.Y'),
            ['size' => 8.5, 'color' => '475569'],
            ['alignment' => Jc::CENTER, 'spaceAfter' => 100]
        );

        if ($yetkiBilgi && filled($yetkiBilgi['uyari'] ?? null)) {
            $section->addText(
                $yetkiBilgi['uyari'],
                ['bold' => true, 'size' => 8.5, 'color' => $yetki === 'hayir' ? 'B91C1C' : 'B45309'],
                ['spaceAfter' => 80]
            );
        }

        // Değerlendirme Görüşü
        $section->addText('1. DEĞERLENDİRME GÖRÜŞÜ', ['bold' => true, 'size' => 9.5, 'color' => '0F766E'], ['spaceAfter' => 30]);
        $section->addText($gorus, ['size' => 8.5], ['spaceAfter' => 80]);

        // Kategori Özeti Tablosu
        if ($katOzeti !== []) {
            $section->addText('2. KATEGORİ BAZLI UYGUNLUK ÖZETİ', ['bold' => true, 'size' => 9.5, 'color' => '0F766E'], ['spaceAfter' => 30]);
            $ozetT = $section->addTable(['borderSize' => 4, 'borderColor' => '94A3B8', 'cellMargin' => 35, 'width' => 100 * 50, 'unit' => 'pct']);
            $ozetT->addRow(null, ['tblHeader' => true]);
            foreach (['Kategori', 'Toplam', 'Uygun', 'Önlem Gerekli', 'Sınır Dışı', 'Ölçüm Bekliyor'] as $b) {
                $ozetT->addCell(2400, ['bgColor' => '0F766E'])->addText($b, ['bold' => true, 'color' => 'FFFFFF', 'size' => 8], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
            }
            foreach ($katOzeti as $ko) {
                $ozetT->addRow();
                $ozetT->addCell(3600)->addText($ko['ad'], ['bold' => true, 'size' => 8], ['spaceAfter' => 0]);
                $ozetT->addCell(1800)->addText((string) $ko['toplam'], ['size' => 8], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
                $ozetT->addCell(1800)->addText((string) $ko['uygun'], ['size' => 8, 'color' => '15803D'], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
                $ozetT->addCell(2200)->addText((string) $ko['sinir'], ['size' => 8, 'color' => 'B45309'], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
                $ozetT->addCell(2200)->addText((string) $ko['asim'], ['bold' => $ko['asim'] > 0, 'size' => 8, 'color' => 'B91C1C'], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
                $ozetT->addCell(2200)->addText((string) $ko['bekliyor'], ['size' => 8], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
            }
            $section->addTextBreak(1);
        }

        // Çoklu Kimyasal Toplam Etki Oranı
        if ($sinerji !== []) {
            $section->addText('ÇOKLU KİMYASAL TOPLAM ETKİ ORANI (∑ Ci/OELi)', ['bold' => true, 'size' => 9, 'color' => 'B91C1C'], ['spaceAfter' => 25]);
            foreach ($sinerji as $sin) {
                $section->addText('• '.$sin['mesaj'], ['size' => 8, 'color' => $sin['asim'] ? '991B1B' : '92400E'], ['spaceAfter' => 20]);
            }
            $section->addTextBreak(1);
        }

        // Ölçüm Sonuçları Tablosu
        $section->addText('3. ÖLÇÜM SONUÇLARI VE TERMİN TAKİBİ', ['bold' => true, 'size' => 9.5, 'color' => '0F766E'], ['spaceAfter' => 30]);
        $tablo = $section->addTable(['borderSize' => 4, 'borderColor' => '94A3B8', 'cellMargin' => 35, 'width' => 100 * 50, 'unit' => 'pct']);
        $tablo->addRow(null, ['tblHeader' => true]);
        foreach (['#', 'Parametre', 'Bölge / Kişi', 'Ölçüm Tarihi', 'Laboratuvar / Rapor', 'Ölçülen / Sınır', 'Sonuç', 'Sonraki / Durum'] as $b) {
            $tablo->addCell(1800, ['bgColor' => '1E3A8A'])->addText($b, ['bold' => true, 'color' => 'FFFFFF', 'size' => 7.5], ['spaceAfter' => 0]);
        }

        foreach ($satirlar as $i => $m) {
            $sonucKod = $m['sonuc'] ?? 'bekliyor';
            $bg = match ($sonucKod) { 'asim' => 'FEE2E2', 'sinir' => 'FEF3C7', 'uygun' => 'DCFCE7', default => 'FFFFFF' };
            $tablo->addRow();
            $tablo->addCell(500)->addText((string) ($i + 1), ['size' => 7.5], ['spaceAfter' => 0]);
            $tablo->addCell(2400)->addText((string) ($m['parametre'] ?? ''), ['bold' => true, 'size' => 7.5], ['spaceAfter' => 0]);
            $tablo->addCell(1900)->addText(trim(($m['bolge'] ?? '—').(filled($m['calisan_ad'] ?? null) ? "\nKişi: ".$m['calisan_ad'] : '')), ['size' => 7.5], ['spaceAfter' => 0]);
            $tablo->addCell(1300)->addText(filled($m['olcum_tarihi'] ?? null) ? Carbon::parse($m['olcum_tarihi'])->format('d.m.Y') : '—', ['size' => 7.5], ['spaceAfter' => 0]);
            $tablo->addCell(2100)->addText(trim(($m['laboratuvar'] ?? '—').(filled($m['rapor_no'] ?? null) ? "\n".$m['rapor_no'] : '')), ['size' => 7.5], ['spaceAfter' => 0]);
            $tablo->addCell(2000)->addText(trim(($m['olculen_deger'] ?? '—').' '.($m['birim'] ?? '').(filled($m['sinir_deger'] ?? null) ? "\nSınır: ".$m['sinir_deger'] : '')), ['size' => 7.5], ['spaceAfter' => 0]);
            $tablo->addCell(1800, ['bgColor' => $bg])->addText((string) ($sonuclar[$sonucKod] ?? $sonucKod), ['bold' => $sonucKod === 'asim', 'size' => 7.5], ['spaceAfter' => 0]);
            $sonraki = filled($m['sonraki_olcum_tarihi'] ?? null) ? Carbon::parse($m['sonraki_olcum_tarihi'])->format('d.m.Y') : '—';
            $durumEt = $terminler[OrtamOlcumu::terminDurumu($m)] ?? '';
            $tablo->addCell(1700)->addText($sonraki."\n".$durumEt, ['size' => 7.5], ['spaceAfter' => 0]);
        }

        // Yapılacaklar / Aksiyon Planı
        $aksiyonlar = array_values(array_filter($satirlar, fn (array $m) => in_array($m['sonuc'] ?? '', ['asim', 'sinir'], true) || filled($m['eylem_onlemler'] ?? null)));
        if ($aksiyonlar !== []) {
            $section->addTextBreak(1);
            $section->addText('4. YAPILACAKLAR VE DÜZELTİCİ FAALİYET PLANI', ['bold' => true, 'size' => 9.5, 'color' => 'B91C1C'], ['spaceAfter' => 30]);
            $akT = $section->addTable(['borderSize' => 4, 'borderColor' => '94A3B8', 'cellMargin' => 35, 'width' => 100 * 50, 'unit' => 'pct']);
            $akT->addRow(null, ['tblHeader' => true]);
            foreach (['No', 'Yer ve Ölçüm', 'Ölçülen / Sınır', 'Alınacak Önlemler', 'Sorumlu', 'Bitiş Tarihi'] as $b) {
                $akT->addCell(2000, ['bgColor' => '991B1B'])->addText($b, ['bold' => true, 'color' => 'FFFFFF', 'size' => 7.5], ['spaceAfter' => 0]);
            }
            foreach ($aksiyonlar as $idx => $a) {
                $akT->addRow();
                $akT->addCell(500)->addText((string) ($idx + 1), ['size' => 7.5], ['spaceAfter' => 0]);
                $akT->addCell(2600)->addText(trim(($a['bolge'] ?? '—').' · '.($a['parametre'] ?? '')), ['bold' => true, 'size' => 7.5], ['spaceAfter' => 0]);
                $akT->addCell(1700)->addText(trim(($a['olculen_deger'] ?? '—').' / '.($a['sinir_deger'] ?? '—').' '.($a['birim'] ?? '')), ['size' => 7.5], ['spaceAfter' => 0]);
                $akT->addCell(5200)->addText(filled($a['eylem_onlemler'] ?? null) ? (string) $a['eylem_onlemler'] : ($a['not'] ?? 'Kaynakta mühendislik önlemi + uygun KKD + kontrol ölçümü'), ['size' => 7.5], ['spaceAfter' => 0]);
                $akT->addCell(1800)->addText((string) ($a['eylem_sorumlu'] ?? 'İşveren / İSG'), ['size' => 7.5], ['spaceAfter' => 0]);
                $akT->addCell(1500)->addText(filled($a['eylem_termin'] ?? null) ? Carbon::parse($a['eylem_termin'])->format('d.m.Y') : '—', ['size' => 7.5], ['spaceAfter' => 0]);
            }
        }

        // Dayanak Mevzuat
        $section->addTextBreak(1);
        $section->addText('5. MEVZUAT VE STANDART DAYANAKLARI', ['bold' => true, 'size' => 9, 'color' => '334155'], ['spaceAfter' => 25]);
        foreach ($dayanaklar as $d) {
            $section->addText('• '.$d, ['size' => 7.5, 'color' => '475569'], ['spaceAfter' => 12]);
        }

        $section->addTextBreak(1);
        $imza = $section->addTable(['borderSize' => 0, 'cellMargin' => 40, 'width' => 100 * 50, 'unit' => 'pct']);
        $imza->addRow();
        $imza->addCell(4800)->addText("İş Güvenliği Uzmanı\n".($firma?->igu?->ad_soyad ?: '........................')."\nİmza / Tarih", ['size' => 8], ['alignment' => Jc::CENTER]);
        $imza->addCell(4800)->addText("İşyeri Hekimi\n".($firma?->isyeriHekimi?->ad_soyad ?: '........................')."\nİmza / Tarih", ['size' => 8], ['alignment' => Jc::CENTER]);
        $imza->addCell(4800)->addText("İşveren / İşveren Vekili\n".($firma?->isveren_vekili ?: ($firma?->isveren_ad ?: '........................'))."\nKaşe / İmza", ['size' => 8], ['alignment' => Jc::CENTER]);

        $tmp = tempnam(sys_get_temp_dir(), 'mehse-ort').'.docx';
        WordIOFactory::createWriter($phpWord, 'Word2007')->save($tmp);

        return response()->streamDownload(function () use ($tmp) {
            echo file_get_contents($tmp);
            @unlink($tmp);
        }, 'ortam-olcumleri-'.Str::slug($firma?->unvan ?? 'firma').'.docx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ]);
    }

    public static function excel(OrtamOlcumu $olcum): StreamedResponse
    {
        ExcelBellek::artir();
        $olcum->loadMissing('firma');

        $sonuclar = config('isg.ortam_olcum.sonuclar');
        $terminler = config('isg.ortam_olcum.termin_durumlari');
        $tarih = fn ($t) => filled($t) ? Carbon::parse($t)->format('d.m.Y') : null;

        $kitap = new Spreadsheet;

        $defter = $kitap->getActiveSheet();
        $defter->setTitle('Ölçüm Defteri');
        self::tablo($defter, [
            'Grup', 'Parametre', 'Yer / Ölçüm Noktası', 'Ölçüm Tarihi', 'Değer', 'Birim', 'Limit',
            'Sonuç', 'Laboratuvar', 'Rapor No', 'Periyot (ay)', 'Sonraki Ölçüm', 'Durum', 'Not', 'TÜRKAK / İSGÜM Yetki No',
            'Alınacak Önlemler', 'Sorumlu', 'Bitiş Tarihi',
        ], collect($olcum->olcumler ?? [])->map(fn (array $m) => [
            $m['grup'] ?? null,
            $m['parametre'] ?? null,
            $m['bolge'] ?? null,
            $tarih($m['olcum_tarihi'] ?? null),
            $m['olculen_deger'] ?? null,
            $m['birim'] ?? null,
            $m['sinir_deger'] ?? null,
            $sonuclar[$m['sonuc'] ?? 'bekliyor'] ?? null,
            $m['laboratuvar'] ?? null,
            $m['rapor_no'] ?? null,
            $m['periyot_ay'] ?? null,
            $tarih($m['sonraki_olcum_tarihi'] ?? null),
            $terminler[OrtamOlcumu::terminDurumu($m)],
            $m['not'] ?? null,
            $m['yetki_no'] ?? null,
            $m['eylem_onlemler'] ?? null,
            $m['eylem_sorumlu'] ?? null,
            $tarih($m['eylem_termin'] ?? null),
        ])->all());

        $gecmis = $kitap->createSheet();
        $gecmis->setTitle('Geçmiş Ölçümler');
        self::tablo($gecmis, [
            'Parametre', 'Yer / Ölçüm Noktası', 'Ölçüm Tarihi', 'Değer', 'Birim', 'Limit', 'Sonuç', 'Laboratuvar', 'Rapor No',
        ], collect($olcum->olcumler ?? [])->flatMap(fn (array $m) => collect($m['gecmis'] ?? [])->map(fn (array $g) => [
            $m['parametre'] ?? null,
            $m['bolge'] ?? null,
            $tarih($g['olcum_tarihi'] ?? null),
            $g['olculen_deger'] ?? null,
            $g['birim'] ?? null,
            $g['sinir_deger'] ?? null,
            $sonuclar[$g['sonuc'] ?? 'bekliyor'] ?? null,
            $g['laboratuvar'] ?? null,
            $g['rapor_no'] ?? null,
        ]))->all());

        $kitap->setActiveSheetIndex(0);

        $tmp = tempnam(sys_get_temp_dir(), 'ort').'.xlsx';
        (new Xlsx($kitap))->save($tmp);

        return response()->streamDownload(function () use ($tmp) {
            echo file_get_contents($tmp);
            @unlink($tmp);
        }, 'ortam-olcum-defteri-'.Str::slug($olcum->firma?->unvan ?? 'firma').'.xlsx');
    }

    private static function satirlardanYetkiDurumu(array $satirlar): string
    {
        $bulunan = collect($satirlar)->pluck('lab_yetki_durumu')->filter()->first();

        return in_array($bulunan, ['evet', 'bilmiyorum', 'hayir'], true) ? $bulunan : 'evet';
    }

    /** @param  array<int, array<int, mixed>>  $satirlar */
    private static function tablo(Worksheet $s, array $basliklar, array $satirlar): void
    {
        $son = Coordinate::stringFromColumnIndex(count($basliklar));
        $s->fromArray($basliklar, null, 'A1');
        $s->getStyle("A1:{$son}1")->getFont()->setBold(true);
        $s->getStyle("A1:{$son}1")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E8E5F2');

        foreach ($satirlar as $i => $satir) {
            $s->fromArray($satir, null, 'A'.($i + 2));
        }

        foreach (range(1, count($basliklar)) as $i) {
            $s->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
        }
        $s->freezePane('A2');
    }
}
