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
 * A4 yatayda tam 2 dengeli sayfaya sığacak biçimde düzenlenir; her sayfada
 * üst başlık, firma künyesi ve imza bloğu yer alır.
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

        $sayfalar = YillikPlanUretici::sayfalaraBol($plan->degerlendirmeler ?? []);
        $sayfaAdet = count($sayfalar);
        $logoYolu = MarkaLogosu::firmaVeyaMehseYolu($firma);

        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName('Calibri');
        $phpWord->setDefaultFontSize(7.5);

        $section = $phpWord->addSection([
            'orientation' => 'landscape',
            'marginTop' => 300,
            'marginBottom' => 300,
            'marginLeft' => 340,
            'marginRight' => 340,
        ]);

        $tabloStil = ['borderSize' => 4, 'borderColor' => '94A3B8', 'cellMargin' => 25];

        foreach ($sayfalar as $sayfaIdx => $sayfa) {
            $sayfaNo = $sayfaIdx + 1;
            $sonSayfa = $sayfaNo === $sayfaAdet;

            if ($sayfaIdx > 0) {
                $section->addPageBreak();
            }

            $ustTablo = $section->addTable(['borderSize' => 4, 'borderColor' => 'CBD5E1', 'cellMargin' => 40]);
            $ustRow = $ustTablo->addRow();
            $logoCell = $ustRow->addCell(2500, ['valign' => 'center']);
            if ($logoYolu) {
                $logoCell->addImage($logoYolu, ['height' => 24, 'alignment' => Jc::CENTER]);
            }
            $baslikCell = $ustRow->addCell(10600, ['valign' => 'center']);
            $baslikCell->addText(
                'İŞ SAĞLIĞI VE GÜVENLİĞİ YILLIK DEĞERLENDİRME RAPORU — '.$plan->yil,
                ['bold' => true, 'size' => 11.5, 'color' => '1E3A8A'],
                ['alignment' => Jc::CENTER, 'spaceAfter' => 20]
            );
            $baslikCell->addText(
                (string) ($firma?->unvan ?: '—'),
                ['bold' => true, 'size' => 8.5, 'color' => '334155'],
                ['alignment' => Jc::CENTER, 'spaceAfter' => 0]
            );
            $metaCell = $ustRow->addCell(2700, ['valign' => 'center']);
            $metaCell->addText($belgeNo.' · Sayfa '.$sayfaNo.'/'.$sayfaAdet, ['bold' => true, 'size' => 7.2, 'color' => '1E3A8A'], ['alignment' => Jc::RIGHT, 'spaceAfter' => 10]);
            $metaCell->addText('Tarih: '.$tarih->format('d.m.Y'), ['size' => 6.8, 'color' => '475569'], ['alignment' => Jc::RIGHT, 'spaceAfter' => 0]);
            $section->addTextBreak(1, ['size' => 2]);

            $kunyeTablo = $section->addTable($tabloStil);
            foreach ([
                ['SGK Sicil No', $firma?->sgk_sicil_no ?: '—', 'Dönem / Tehlike', $kunye['donem'].' · '.($firma?->tehlikeSinifiEtiketi() ?: '—')],
                ['NACE / Adres', trim(($kunye['nace'] ? $kunye['nace'].' · ' : '').($firma?->adres ?: '')) ?: '—', 'Çalışan / Kurul', 'E:'.$kunye['erkek'].' K:'.$kunye['kadin'].' T:'.$kunye['toplam'].' · '.($kurulOnay ?: '50 çalışan altı')],
            ] as [$e1, $d1, $e2, $d2]) {
                $row = $kunyeTablo->addRow();
                $row->addCell(1900, ['bgColor' => 'F1F5F9'])->addText($e1, ['bold' => true, 'size' => 7], ['spaceAfter' => 0]);
                $row->addCell(5900)->addText((string) $d1, ['size' => 7], ['spaceAfter' => 0]);
                $row->addCell(2100, ['bgColor' => 'F1F5F9'])->addText($e2, ['bold' => true, 'size' => 7], ['spaceAfter' => 0]);
                $row->addCell(5900)->addText((string) $d2, ['size' => 7], ['spaceAfter' => 0]);
            }

            if ($sayfaIdx === 0) {
                $section->addText(
                    sprintf(
                        'Plan ↔ Gerçekleşen Özeti — Çalışma Planı: %s (%d G / %d P) · Eğitim Planı: %s (%d G / %d P) · Rapor Kayıtları: %d Sistemden / %d Toplam · SHA-256: %s',
                        $ycp['oran'] !== null ? '%'.$ycp['oran'] : '—',
                        $ycp['gerceklesen'],
                        $ycp['planlanan_toplam'],
                        $yep['oran'] !== null ? '%'.$yep['oran'] : '—',
                        $yep['gerceklesen'],
                        $yep['planlanan_toplam'],
                        $ydr['otomatik'],
                        $ydr['toplam'],
                        strtoupper(substr($belgeHash, 0, 14))
                    ),
                    ['bold' => true, 'size' => 7.2, 'color' => '1E3A8A'],
                    ['spaceBefore' => 45, 'spaceAfter' => 45]
                );
            } else {
                $section->addTextBreak(1, ['size' => 2]);
            }

            $tablo = $section->addTable($tabloStil);
            $baslik = $tablo->addRow(null, ['tblHeader' => true]);
            $bh = ['bgColor' => '1E3A8A'];
            $by = ['bold' => true, 'size' => 6.8, 'color' => 'FFFFFF'];

            $baslik->addCell(500, $bh)->addText('No', $by, ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
            $baslik->addCell(1650, $bh)->addText('Tarih / Dönem', $by, ['spaceAfter' => 0]);
            $baslik->addCell(2850, $bh)->addText('Yapılan Çalışma', $by, ['spaceAfter' => 0]);
            $baslik->addCell(2200, $bh)->addText('Yapan Kişi / Ünvan', $by, ['spaceAfter' => 0]);
            $baslik->addCell(2500, $bh)->addText('Kullanılan Yöntem / Kanıt', $by, ['spaceAfter' => 0]);
            $baslik->addCell(6100, $bh)->addText('Sonuç ve Yorum', $by, ['spaceAfter' => 0]);

            foreach ($sayfa['calismalar'] as $i => $d) {
                $row = $tablo->addRow();
                $tarihMetin = filled($d['tarih'] ?? null)
                    ? (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $d['tarih']) ? Carbon::parse($d['tarih'])->format('d.m.Y') : (string) $d['tarih'])
                    : '… / … / …';
                $row->addCell(500)->addText((string) ($sayfa['baslangic'] + $i + 1), ['size' => 6.6], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
                $row->addCell(1650)->addText($tarihMetin, ['size' => 6.5], ['spaceAfter' => 0]);
                $row->addCell(2850)->addText((string) ($d['calisma'] ?? ''), ['bold' => true, 'size' => 6.6], ['spaceAfter' => 0]);
                $row->addCell(2200)->addText((string) ($d['yapan_kisi'] ?? ''), ['size' => 6.4], ['spaceAfter' => 0]);
                $row->addCell(2500)->addText((string) ($d['yontem'] ?? ''), ['size' => 6.4], ['spaceAfter' => 0]);
                $row->addCell(6100)->addText((string) ($d['sonuc'] ?? ''), ['size' => 6.4], ['spaceAfter' => 0]);
            }

            if (! empty($sayfa['geneller'])) {
                $section->addText(
                    'GENEL SONUÇ, İYİLEŞTİRME KARARLARI VE GELECEK YIL ÖNERİLERİ',
                    ['bold' => true, 'size' => 7.6, 'color' => '1E3A8A'],
                    ['spaceBefore' => 60, 'spaceAfter' => 30]
                );
                $gTablo = $section->addTable($tabloStil);
                foreach ($sayfa['geneller'] as $g) {
                    $row = $gTablo->addRow();
                    $row->addCell(3200, ['bgColor' => 'F8FAFC'])->addText((string) ($g['calisma'] ?? ''), ['bold' => true, 'size' => 6.6], ['spaceAfter' => 0]);
                    $row->addCell(12600)->addText((string) ($g['sonuc'] ?? ''), ['size' => 6.5], ['spaceAfter' => 0]);
                }
            }

            if ($sonSayfa) {
                $section->addText(
                    '6331 s.K. ve İSG Hizmetleri Yönetmeliği uyarınca hazırlanmış olup işyerinde teftişe hazır muhafaza edilir. ('.($imzali ? 'Kaşeli / İmzalı' : 'Islak İmza').' Nüsha)',
                    ['italic' => true, 'size' => 6.8, 'color' => '475569'],
                    ['spaceBefore' => 50, 'spaceAfter' => 50]
                );
            } else {
                $section->addTextBreak(1, ['size' => 3]);
            }

            $imzaTablo = $section->addTable($tabloStil);
            $imzaSatir = $imzaTablo->addRow(640);
            foreach ([
                ['İŞYERİ HEKİMİ', 'Kaşe / İmza'],
                ['İŞ GÜVENLİĞİ UZMANI', 'Kaşe / İmza'],
                ['İŞVEREN / İŞVEREN VEKİLİ', 'Onay / Kaşe / İmza'],
            ] as [$rol, $alt]) {
                $cell = $imzaSatir->addCell(5260);
                $cell->addText($rol, ['bold' => true, 'size' => 7.4, 'color' => '1E3A8A'], ['alignment' => Jc::CENTER, 'spaceAfter' => 15]);
                $cell->addText($alt, ['size' => 6.8, 'color' => '64748B'], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
            }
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
