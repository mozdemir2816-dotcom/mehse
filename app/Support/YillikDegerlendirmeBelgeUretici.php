<?php

namespace App\Support;

use App\Models\YillikPlan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Yıllık Değerlendirme Raporu (YDR) düzenlenebilir Word (.docx) üreticisi.
 * Plan ↔ Gerçekleşen özet skor tablosu (YÇP + YEP), 36 çalışma satırı + genel sonuçlar,
 * 50+ Kurul onayı ve SHA-256 doğrulama özetiyle birlikte indirilir.
 */
class YillikDegerlendirmeBelgeUretici
{
    public static function word(YillikPlan $plan, bool $imzali = true, ?Carbon $hazirlanma = null): StreamedResponse
    {
        $plan->loadMissing(['firma.igu', 'firma.isyeriHekimi', 'firma.user']);
        $firma = $plan->firma;
        $tarih = ($hazirlanma ?? Carbon::today())->copy();
        $kunye = YillikDegerlendirmeVerisi::kunye($firma, $plan->yil);
        $ycp = $plan->calismaAnalizi();
        $yep = $plan->egitimAnalizi();
        $ydr = $plan->degerlendirmeAnalizi();
        $belgeNo = $plan->belgeNo('degerlendirme');
        $belgeHash = $plan->degerlendirmeBelgeHash();
        $kurulOnay = $plan->kurulOnayOzeti();

        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName('Calibri');
        $phpWord->setDefaultFontSize(8.5);

        $section = $phpWord->addSection([
            'orientation' => 'landscape',
            'marginTop' => 450,
            'marginBottom' => 450,
            'marginLeft' => 450,
            'marginRight' => 450,
        ]);

        $ustTablo = $section->addTable(['borderSize' => 4, 'borderColor' => 'CBD5E1', 'cellMargin' => 60]);
        $ustRow = $ustTablo->addRow();
        $logoCell = $ustRow->addCell(2600, ['valign' => 'center']);
        if ($logoYolu = MarkaLogosu::firmaVeyaMehseYolu($firma)) {
            $logoCell->addImage($logoYolu, ['height' => 28, 'alignment' => Jc::CENTER]);
        }
        $baslikCell = $ustRow->addCell(10300, ['valign' => 'center']);
        $baslikCell->addText(
            'İŞ SAĞLIĞI VE GÜVENLİĞİ YILLIK DEĞERLENDİRME RAPORU — '.$plan->yil,
            ['bold' => true, 'size' => 12.5, 'color' => '1E3A8A'],
            ['alignment' => Jc::CENTER, 'spaceAfter' => 30]
        );
        $baslikCell->addText(
            (string) ($firma?->unvan ?: '—'),
            ['bold' => true, 'size' => 9.5, 'color' => '334155'],
            ['alignment' => Jc::CENTER, 'spaceAfter' => 0]
        );
        $metaCell = $ustRow->addCell(2600, ['valign' => 'center']);
        $metaCell->addText($belgeNo, ['bold' => true, 'size' => 8, 'color' => '1E3A8A'], ['alignment' => Jc::RIGHT, 'spaceAfter' => 15]);
        $metaCell->addText('Tarih: '.$tarih->format('d.m.Y'), ['size' => 7.5, 'color' => '475569'], ['alignment' => Jc::RIGHT, 'spaceAfter' => 0]);
        $section->addTextBreak(1, ['size' => 4]);

        $tabloStil = ['borderSize' => 4, 'borderColor' => '94A3B8', 'cellMargin' => 45];
        $kunyeTablo = $section->addTable($tabloStil);
        foreach ([
            ['Belge No', $belgeNo, 'Rapor Tarihi / Dönem', $tarih->format('d.m.Y').' · '.$kunye['donem']],
            ['SGK Sicil No', $firma?->sgk_sicil_no ?: '—', 'Tehlike / Çalışan', ($firma?->tehlikeSinifiEtiketi() ?: '—').' · E:'.$kunye['erkek'].' K:'.$kunye['kadin'].' T:'.$kunye['toplam']],
            ['NACE / Faaliyet', $kunye['nace'] ?: '—', 'Kurul / Bütünlük', ($kurulOnay ?: '50 çalışan altı').' · SHA-256: '.strtoupper(substr($belgeHash, 0, 14))],
        ] as [$e1, $d1, $e2, $d2]) {
            $row = $kunyeTablo->addRow();
            $row->addCell(2100, ['bgColor' => 'F1F5F9'])->addText($e1, ['bold' => true, 'size' => 8]);
            $row->addCell(5300)->addText((string) $d1, ['size' => 8]);
            $row->addCell(2400, ['bgColor' => 'F1F5F9'])->addText($e2, ['bold' => true, 'size' => 8]);
            $row->addCell(5700)->addText((string) $d2, ['size' => 8]);
        }

        // Plan ↔ Gerçekleşen özet skor tablosu
        $section->addText(
            sprintf(
                'Plan ↔ Gerçekleşen Özeti — Çalışma Planı: %s (%d G / %d P) · Eğitim Planı: %s (%d G / %d P) · Rapor Kayıtları: %d Sistemden / %d Toplam',
                $ycp['oran'] !== null ? '%'.$ycp['oran'] : '—',
                $ycp['gerceklesen'],
                $ycp['planlanan_toplam'],
                $yep['oran'] !== null ? '%'.$yep['oran'] : '—',
                $yep['gerceklesen'],
                $yep['planlanan_toplam'],
                $ydr['otomatik'],
                $ydr['toplam']
            ),
            ['bold' => true, 'size' => 8.2, 'color' => '1E3A8A'],
            ['spaceBefore' => 100, 'spaceAfter' => 100]
        );

        $tablo = $section->addTable($tabloStil);
        $baslik = $tablo->addRow(null, ['tblHeader' => true]);
        $bh = ['bgColor' => '1E3A8A'];
        $by = ['bold' => true, 'size' => 7.6, 'color' => 'FFFFFF'];

        $baslik->addCell(550, $bh)->addText('No', $by, ['alignment' => Jc::CENTER]);
        $baslik->addCell(1750, $bh)->addText('Tarih / Dönem', $by);
        $baslik->addCell(2900, $bh)->addText('Yapılan Çalışma', $by);
        $baslik->addCell(2300, $bh)->addText('Yapan Kişi / Ünvan', $by);
        $baslik->addCell(2700, $bh)->addText('Kullanılan Yöntem / Kanıt', $by);
        $baslik->addCell(5300, $bh)->addText('Sonuç ve Yorum', $by);

        $tum = collect($plan->degerlendirmeler ?? []);
        foreach ($tum->where('tur', '!=', 'genel')->values() as $i => $d) {
            $row = $tablo->addRow();
            $tarihMetin = filled($d['tarih'] ?? null)
                ? (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $d['tarih']) ? Carbon::parse($d['tarih'])->format('d.m.Y') : (string) $d['tarih'])
                : '… / … / …';
            $row->addCell(550)->addText((string) ($i + 1), ['size' => 7.5], ['alignment' => Jc::CENTER]);
            $row->addCell(1750)->addText($tarihMetin, ['size' => 7.4]);
            $row->addCell(2900)->addText((string) ($d['calisma'] ?? ''), ['bold' => true, 'size' => 7.4]);
            $row->addCell(2300)->addText((string) ($d['yapan_kisi'] ?? ''), ['size' => 7.2]);
            $row->addCell(2700)->addText((string) ($d['yontem'] ?? ''), ['size' => 7.2]);
            $row->addCell(5300)->addText((string) ($d['sonuc'] ?? ''), ['size' => 7.2]);
        }

        $geneller = $tum->where('tur', 'genel')->values();
        if ($geneller->isNotEmpty()) {
            $section->addText(
                'GENEL SONUÇ, İYİLEŞTİRME KARARLARI VE GELECEK YIL ÖNERİLERİ',
                ['bold' => true, 'size' => 9, 'color' => '1E3A8A'],
                ['spaceBefore' => 120, 'spaceAfter' => 60]
            );
            $gTablo = $section->addTable($tabloStil);
            foreach ($geneller as $g) {
                $row = $gTablo->addRow();
                $row->addCell(3600, ['bgColor' => 'F8FAFC'])->addText((string) ($g['calisma'] ?? ''), ['bold' => true, 'size' => 7.5]);
                $row->addCell(11900)->addText((string) ($g['sonuc'] ?? ''), ['size' => 7.5]);
            }
        }

        $section->addText(
            '6331 s.K. ve İSG Hizmetleri Yönetmeliği uyarınca hazırlanmış olup işyerinde teftişe hazır muhafaza edilir. ('.($imzali ? 'Kaşeli / İmzalı' : 'Islak İmza').' Nüsha)',
            ['italic' => true, 'size' => 7.5, 'color' => '475569'],
            ['spaceBefore' => 110, 'spaceAfter' => 110]
        );

        $imzaTablo = $section->addTable($tabloStil);
        $imzaSatir = $imzaTablo->addRow(900);
        foreach ([
            ['İŞYERİ HEKİMİ', 'Kaşe / İmza'],
            ['İŞ GÜVENLİĞİ UZMANI', 'Kaşe / İmza'],
            ['İŞVEREN / İŞVEREN VEKİLİ', 'Onay / Kaşe / İmza'],
        ] as [$rol, $alt]) {
            $cell = $imzaSatir->addCell(5160);
            $cell->addText($rol, ['bold' => true, 'size' => 8, 'color' => '1E3A8A'], ['alignment' => Jc::CENTER]);
            $cell->addText($alt, ['size' => 7.5, 'color' => '64748B'], ['alignment' => Jc::CENTER]);
        }

        $gecici = tempnam(sys_get_temp_dir(), 'ydrw');
        IOFactory::createWriter($phpWord, 'Word2007')->save($gecici);
        $ad = 'yillik-degerlendirme-raporu-'.Str::slug($firma?->unvan ?? 'firma').'-'.$plan->yil.'.docx';

        return response()->streamDownload(function () use ($gecici) {
            echo file_get_contents($gecici);
            @unlink($gecici);
        }, $ad, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']);
    }
}
