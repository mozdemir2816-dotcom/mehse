<?php

namespace App\Support;

use App\Models\Firma;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 6331 s.K. m.23 & Alt İşverenlik Yönetmeliği — Asıl İşveren / Alt İşveren
 * İSG Koordinasyon Toplantısı Tutanağı (PDF & düzenlenebilir Word .docx).
 */
class TaseronKoordinasyonUretici
{
    public static function pdf(Firma $firma): StreamedResponse
    {
        $firma->loadMissing(['igu', 'isyeriHekimi']);
        $taseronlar = $firma->taseronlar()->where('aktif', true)->with(['calisanlar', 'belgeler'])->orderBy('unvan')->get();

        $pdf = Pdf::loadView('pdf.taseron-koordinasyon', [
            'firma' => $firma,
            'taseronlar' => $taseronlar,
            'tarih' => now()->format('d.m.Y'),
        ])->setPaper('a4', 'portrait');

        $ad = 'isg-koordinasyon-tutanagi-'.Str::slug($firma->unvan ?: 'firma').'-'.now()->format('Y-m-d').'.pdf';
        $icerik = $pdf->output();

        // 6331 m.23: Üretilen koordinasyon tutanağını firma arşivine kalıcı olarak kaydet (Denetim ZIP'ine de girer)
        if (\Illuminate\Support\Facades\Schema::hasTable('arsiv_dosyalari')) {
            $arsivYol = 'arsiv/taseron-koordinasyon/'.$firma->id.'/'.now()->format('Y-m-d-His').'-'.$ad;
            \Illuminate\Support\Facades\Storage::disk('public')->put($arsivYol, $icerik);
            \App\Models\ArsivDosya::create([
                'firma_id' => $firma->id,
                'kategori' => 'taseron_koordinasyon',
                'baslik' => 'Asıl-Alt İşveren İSG Koordinasyon Tutanağı ('.now()->format('d.m.Y').')',
                'dosya_adi' => $ad,
                'dosya_yolu' => $arsivYol,
                'boyut' => strlen($icerik),
                'baslangic_tarihi' => now()->toDateString(),
                'aktif' => true,
            ]);
        }

        return response()->streamDownload(static function () use ($icerik): void {
            echo $icerik;
        }, $ad, ['Content-Type' => 'application/pdf']);
    }

    public static function word(Firma $firma): StreamedResponse
    {
        $firma->loadMissing(['igu', 'isyeriHekimi']);
        $taseronlar = $firma->taseronlar()->where('aktif', true)->with(['calisanlar', 'belgeler'])->orderBy('unvan')->get();

        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName('DejaVu Sans');
        $phpWord->setDefaultFontSize(9.5);

        $sec = $phpWord->addSection(['marginTop' => 700, 'marginBottom' => 700, 'marginLeft' => 800, 'marginRight' => 800]);
        $sec->addText('ASIL İŞVEREN – ALT İŞVEREN İSG KOORDİNASYON TOPLANTISI TUTANAĞI', ['bold' => true, 'size' => 13], ['alignment' => Jc::CENTER]);
        $sec->addText('6331 Sayılı İSG Kanunu m.22/2 ve m.23 · Alt İşverenlik Yönetmeliği', ['size' => 8.5, 'color' => '475569'], ['alignment' => Jc::CENTER, 'spaceAfter' => 160]);

        $tblStyle = ['borderSize' => 6, 'borderColor' => '94A3B8', 'cellMargin' => 60];
        $k = $sec->addTable($tblStyle);
        $k->addRow();
        $k->addCell(2400, ['bgColor' => 'F1F5F9'])->addText('Asıl İşveren', ['bold' => true]);
        $k->addCell(7200)->addText((string) $firma->unvan);
        $k->addRow();
        $k->addCell(2400, ['bgColor' => 'F1F5F9'])->addText('SGK Sicil / NACE', ['bold' => true]);
        $k->addCell(7200)->addText(($firma->sgk_sicil_no ?: '—').' / '.($firma->nace_kodu ?: '—'));
        $k->addRow();
        $k->addCell(2400, ['bgColor' => 'F1F5F9'])->addText('Toplantı Tarihi', ['bold' => true]);
        $k->addCell(7200)->addText(now()->format('d.m.Y'));

        $sec->addText('1. Koordinasyona Katılan Alt İşveren / Taşeron Firmalar ve Evrak Durumu', ['bold' => true, 'size' => 10.5, 'color' => '0F766E'], ['spaceBefore' => 180, 'spaceAfter' => 80]);

        $t = $sec->addTable($tblStyle);
        $t->addRow();
        foreach (['#', 'Alt İşveren Unvanı', 'İş Konusu', 'Çalışan', 'Tespit Edilen Eksikler'] as $i => $h) {
            $w = [500, 2600, 2000, 900, 3600][$i];
            $t->addCell($w, ['bgColor' => 'E2E8F0'])->addText($h, ['bold' => true, 'size' => 8.5]);
        }

        if ($taseronlar->isEmpty()) {
            $t->addRow();
            $t->addCell(9600, ['gridSpan' => 5])->addText('Aktif alt işveren kaydı bulunmuyor.');
        } else {
            foreach ($taseronlar->values() as $idx => $ts) {
                $eksikler = $ts->eksikler();
                $t->addRow();
                $t->addCell(500)->addText((string) ($idx + 1), ['size' => 8.5]);
                $t->addCell(2600)->addText((string) $ts->unvan, ['bold' => true, 'size' => 8.5]);
                $t->addCell(2000)->addText((string) ($ts->faaliyet ?: '—'), ['size' => 8.5]);
                $t->addCell(900)->addText((string) $ts->calisanlar->count(), ['size' => 8.5]);
                $t->addCell(3600)->addText($eksikler ? implode('; ', array_slice($eksikler, 0, 5)) : 'Eksik yok', ['size' => 8]);
            }
        }

        $sec->addText('2. Ortak Çalışma Alanı Koordinasyon Kararları (6331 m.23)', ['bold' => true, 'size' => 10.5, 'color' => '0F766E'], ['spaceBefore' => 180, 'spaceAfter' => 60]);
        foreach ([
            'Aynı çalışma alanını paylaşan asıl işveren ve alt işverenler risk değerlendirmelerini, acil durum planlarını ve saha tehlikelerini karşılıklı olarak paylaşır.',
            'Alt işveren çalışanları sahaya girmeden önce SGK işe giriş, İSG eğitimi, EK-2 sağlık raporu, MYK/operatör belgesi ve KKD zimmet tutanakları asıl işverene ibraz edilir.',
            'Yüksekte çalışma, sıcak iş, kapalı alan ve elektrik/LOTO işleri asıl işverenin Çalışma İzni (PTW) onayı olmadan başlatılamaz.',
            'İş ekipmanlarının EK-III periyodik kontrol raporları güncel olmayan makine/araç sahaya alınmaz.',
            'İş kazası ve ramak kala olaylar derhal asıl işveren İSG birimine bildirilir; 3 iş günü içinde SGK bildirimi yapılır.',
        ] as $i => $karar) {
            $sec->addText(($i + 1).'. '.$karar, ['size' => 9], ['spaceAfter' => 50]);
        }

        $sec->addText('3. İmzalar', ['bold' => true, 'size' => 10.5, 'color' => '0F766E'], ['spaceBefore' => 200, 'spaceAfter' => 80]);
        $imza = $sec->addTable($tblStyle);
        $imza->addRow();
        foreach (['Asıl İşveren / Vekili', 'İş Güvenliği Uzmanı', 'İşyeri Hekimi', 'Alt İşveren Yetkilisi'] as $rol) {
            $imza->addCell(2400, ['bgColor' => 'F8FAFC'])->addText($rol."\n\n\nİmza / Kaşe", ['size' => 8.5], ['alignment' => Jc::CENTER]);
        }

        $tmp = tempnam(sys_get_temp_dir(), 'tkoord').'.docx';
        IOFactory::createWriter($phpWord, 'Word2007')->save($tmp);
        $ad = 'isg-koordinasyon-tutanagi-'.Str::slug($firma->unvan ?: 'firma').'-'.now()->format('Y-m-d').'.docx';

        return response()->streamDownload(function () use ($tmp) {
            echo file_get_contents($tmp);
            @unlink($tmp);
        }, $ad);
    }
}
