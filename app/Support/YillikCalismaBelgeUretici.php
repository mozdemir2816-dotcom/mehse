<?php

namespace App\Support;

use App\Models\YillikPlan;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Yıllık Çalışma Planı (YÇP) kurumsal A4 Yatay PDF ve düzenlenebilir Word (.docx) üreticisi.
 * İçerir: Firma künyesi, 31 Aralık yasal geçerlilik notu, 50+ çalışanlı işyerlerinde Kurul onayı,
 * SHA-256 belge doğrulama özeti, 12 aylık P/G matrisi ve İGU/İşyeri Hekimi belge numaralı imza bloğu.
 */
class YillikCalismaBelgeUretici
{
    /** @return array<string, mixed> */
    public static function veri(YillikPlan $plan, bool $imzali = true, ?Carbon $hazirlanma = null): array
    {
        $plan->loadMissing(['firma.igu', 'firma.isyeriHekimi', 'firma.user']);
        $firma = $plan->firma;
        $igu = $firma?->igu;
        $hekim = $firma?->isyeriHekimi;
        $hesapSahibi = $firma?->user;

        $gorselUri = static function (?string $yol): ?string {
            if (! $yol) {
                return null;
            }
            $tam = storage_path('app/public/'.$yol);
            if (! is_file($tam)) {
                return null;
            }
            $ext = strtolower(pathinfo($tam, PATHINFO_EXTENSION));
            $mime = in_array($ext, ['jpg', 'jpeg'], true) ? 'image/jpeg' : 'image/png';

            return 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($tam));
        };

        $kaseUri = $imzali ? [
            'isveren' => $gorselUri($firma?->isveren_kase_gorseli ?: $firma?->isveren_imza_gorseli),
            'igu' => $gorselUri($igu?->kase_gorseli ?: ($igu?->imza_gorseli ?: ($hesapSahibi?->kase_gorseli ?: $hesapSahibi?->imza_gorseli))),
            'hekim' => $gorselUri($hekim?->kase_gorseli ?: $hekim?->imza_gorseli),
        ] : ['isveren' => null, 'igu' => null, 'hekim' => null];

        return [
            'plan' => $plan,
            'firma' => $firma,
            'hazirlanma' => ($hazirlanma ?? Carbon::today())->copy(),
            'imzali' => $imzali,
            'belgeNo' => $plan->belgeNo('calisma'),
            'belgeHash' => $plan->calismaBelgeHash(),
            'kurulOnay' => $plan->kurulOnayOzeti(),
            'analiz' => $plan->calismaAnalizi(),
            'logoUri' => $gorselUri($firma?->logo),
            'isverenAdi' => $firma?->isveren_vekili ?: $firma?->isveren_ad,
            'iguAdi' => $igu?->ad_soyad ?: $hesapSahibi?->name,
            'iguBelge' => $igu?->sertifika_no,
            'hekimAdi' => $hekim?->ad_soyad,
            'hekimBelge' => $hekim?->sertifika_no,
            'kaseUri' => $kaseUri,
        ];
    }

    public static function pdfIcerik(YillikPlan $plan, bool $imzali = true, ?Carbon $hazirlanma = null): string
    {
        $veri = self::veri($plan, $imzali, $hazirlanma);

        return Pdf::loadView('pdf.yillik-calisma-plani', $veri)
            ->setPaper('a4', 'landscape')
            ->output();
    }

    public static function pdf(YillikPlan $plan, bool $imzali = true, ?Carbon $hazirlanma = null): StreamedResponse
    {
        $icerik = self::pdfIcerik($plan, $imzali, $hazirlanma);
        $ad = 'yillik-calisma-plani-'.Str::slug($plan->firma?->unvan ?? 'firma').'-'.$plan->yil.($imzali ? '' : '-imzasiz').'.pdf';

        return response()->streamDownload(fn () => print ($icerik), $ad, ['Content-Type' => 'application/pdf']);
    }

    public static function word(YillikPlan $plan, bool $imzali = true, ?Carbon $hazirlanma = null): StreamedResponse
    {
        $v = self::veri($plan, $imzali, $hazirlanma);
        $firma = $v['firma'];
        $analiz = $v['analiz'];

        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName('Calibri');
        $phpWord->setDefaultFontSize(8.5);

        $section = $phpWord->addSection([
            'orientation' => 'landscape',
            'marginTop' => 480,
            'marginBottom' => 480,
            'marginLeft' => 480,
            'marginRight' => 480,
        ]);

        $ustTablo = $section->addTable(['borderSize' => 4, 'borderColor' => 'CBD5E1', 'cellMargin' => 60]);
        $ustRow = $ustTablo->addRow();
        $logoCell = $ustRow->addCell(2600, ['valign' => 'center']);
        if ($logoYolu = MarkaLogosu::firmaVeyaMehseYolu($firma)) {
            $logoCell->addImage($logoYolu, ['height' => 28, 'alignment' => Jc::CENTER]);
        }
        $baslikCell = $ustRow->addCell(10300, ['valign' => 'center']);
        $baslikCell->addText(
            'İŞ SAĞLIĞI VE GÜVENLİĞİ YILLIK ÇALIŞMA PLANI — '.$plan->yil,
            ['bold' => true, 'size' => 12.5, 'color' => '1E3A8A'],
            ['alignment' => Jc::CENTER, 'spaceAfter' => 30]
        );
        $baslikCell->addText(
            (string) ($firma?->unvan ?: '—'),
            ['bold' => true, 'size' => 9.5, 'color' => '334155'],
            ['alignment' => Jc::CENTER, 'spaceAfter' => 0]
        );
        $metaCell = $ustRow->addCell(2600, ['valign' => 'center']);
        $metaCell->addText($v['belgeNo'], ['bold' => true, 'size' => 8, 'color' => '1E3A8A'], ['alignment' => Jc::RIGHT, 'spaceAfter' => 15]);
        $metaCell->addText('Tarih: '.$v['hazirlanma']->format('d.m.Y'), ['size' => 7.5, 'color' => '475569'], ['alignment' => Jc::RIGHT, 'spaceAfter' => 0]);
        $section->addTextBreak(1, ['size' => 4]);

        $tabloStil = ['borderSize' => 4, 'borderColor' => '94A3B8', 'cellMargin' => 45];
        $kunye = $section->addTable($tabloStil);
        $kunyeSatirlari = [
            ['Belge No', $v['belgeNo'], 'Hazırlanma / Geçerlilik', $v['hazirlanma']->format('d.m.Y').' / 31.12.'.$plan->yil],
            ['SGK Sicil No', $firma?->sgk_sicil_no ?: '—', 'Tehlike Sınıfı / Çalışan', ($firma?->tehlikeSinifiEtiketi() ?: '—').' / '.($firma?->calisan_sayisi ?? '—').' kişi'],
            ['Adres', $firma?->adres ?: '—', 'İSG Kurulu / Bütünlük', ($v['kurulOnay'] ?: '50 çalışan altı').' · SHA-256: '.strtoupper(substr($v['belgeHash'], 0, 14))],
        ];
        foreach ($kunyeSatirlari as [$e1, $d1, $e2, $d2]) {
            $row = $kunye->addRow();
            $row->addCell(2100, ['bgColor' => 'F1F5F9'])->addText($e1, ['bold' => true, 'size' => 8]);
            $row->addCell(5300)->addText((string) $d1, ['size' => 8]);
            $row->addCell(2400, ['bgColor' => 'F1F5F9'])->addText($e2, ['bold' => true, 'size' => 8]);
            $row->addCell(5700)->addText((string) $d2, ['size' => 8]);
        }

        $section->addText(
            sprintf(
                'Özet: %d Faaliyet · %d Planlı (P) · %d Gerçekleşen (G) · %d Geciken · Vadesi Gelen Gerçekleşme: %s',
                $analiz['satir_sayisi'],
                $analiz['planlanan_toplam'],
                $analiz['gerceklesen'],
                $analiz['geciken'],
                $analiz['oran'] !== null ? '%'.$analiz['oran'] : '—'
            ),
            ['bold' => true, 'size' => 8.5, 'color' => '1E3A8A'],
            ['spaceBefore' => 100, 'spaceAfter' => 100]
        );

        $aylar = ['Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'];
        $tablo = $section->addTable($tabloStil);
        $baslik = $tablo->addRow(null, ['tblHeader' => true]);
        $baslikHucre = ['bgColor' => '1E3A8A'];
        $baslikYazi = ['bold' => true, 'size' => 7.5, 'color' => 'FFFFFF'];

        $baslik->addCell(450, $baslikHucre)->addText('No', $baslikYazi, ['alignment' => Jc::CENTER]);
        $baslik->addCell(1550, $baslikHucre)->addText('Ana Konu', $baslikYazi);
        $baslik->addCell(3200, $baslikHucre)->addText('Planlanan Faaliyet', $baslikYazi);
        $baslik->addCell(1150, $baslikHucre)->addText('Periyot', $baslikYazi, ['alignment' => Jc::CENTER]);
        $baslik->addCell(1400, $baslikHucre)->addText('Sorumlu', $baslikYazi);
        foreach ($aylar as $ay) {
            $baslik->addCell(420, $baslikHucre)->addText($ay, $baslikYazi, ['alignment' => Jc::CENTER]);
        }
        $baslik->addCell(1950, $baslikHucre)->addText('Mevzuat Dayanağı', $baslikYazi);
        $baslik->addCell(820, $baslikHucre)->addText('Durum', $baslikYazi, ['alignment' => Jc::CENTER]);

        foreach (($plan->faaliyetler ?? []) as $i => $f) {
            $row = $tablo->addRow();
            $satirAylari = $f['aylar'] ?? array_fill(0, 12, 'bos');
            $row->addCell(450)->addText((string) ($i + 1), ['size' => 7.5], ['alignment' => Jc::CENTER]);
            $row->addCell(1550)->addText((string) ($f['ana_konu'] ?? ''), ['bold' => true, 'size' => 7]);
            $row->addCell(3200)->addText((string) ($f['faaliyet'] ?? ''), ['size' => 7.5]);
            $row->addCell(1150)->addText((string) ($f['frekans'] ?? '—'), ['size' => 7], ['alignment' => Jc::CENTER]);
            $row->addCell(1400)->addText((string) ($f['sorumlu'] ?? '—'), ['size' => 7]);

            foreach (range(0, 11) as $ai) {
                $d = $satirAylari[$ai] ?? 'bos';
                $kod = $d === 'tamamlandi' ? 'P/G' : ($d === 'planlandi' ? 'P' : '');
                $bg = $d === 'tamamlandi' ? 'DCFCE7' : ($d === 'planlandi' ? 'FEF3C7' : null);
                $row->addCell(420, $bg ? ['bgColor' => $bg] : [])->addText($kod, ['bold' => true, 'size' => 6.8], ['alignment' => Jc::CENTER]);
            }

            $kurulMuaf = YillikPlan::kurulMuafMi($f, $firma);
            $mevzuatNotu = trim((string) ($f['yasal_gereklilik'] ?? ''));
            if ($kurulMuaf) {
                $mevzuatNotu .= ($mevzuatNotu !== '' ? ' · ' : '').'Muafiyet: '.YillikPlan::KURUL_MUAF_ACIKLAMA;
            }
            if (filled($f['kayit_notu'] ?? null)) {
                $mevzuatNotu .= ($mevzuatNotu !== '' ? ' · ' : '').'Not: '.$f['kayit_notu'];
            }
            $row->addCell(1950)->addText($mevzuatNotu, ['size' => 6.8]);
            $row->addCell(820)->addText($kurulMuaf ? 'Muaf (<50)' : YillikPlan::faaliyetDurumu($satirAylari), ['bold' => true, 'size' => 7], ['alignment' => Jc::CENTER]);
        }

        $section->addText(
            '6331 s.K., İGU Yönetmeliği md.9/2-ç ve İşyeri Hekimi Yönetmeliği md.9/2-ç uyarınca hazırlanmıştır; 31.12.'.$plan->yil.' tarihinde sona erer.',
            ['italic' => true, 'size' => 7.5, 'color' => '475569'],
            ['spaceBefore' => 120, 'spaceAfter' => 120]
        );

        $imzaTablo = $section->addTable($tabloStil);
        $imzaSatir = $imzaTablo->addRow(900);
        foreach ([
            ['İŞVEREN / İŞVEREN VEKİLİ', $v['isverenAdi'] ?: '............................', 'Kaşe / İmza'],
            ['İŞ GÜVENLİĞİ UZMANI', $v['iguAdi'] ?: '............................', $v['iguBelge'] ? 'Belge No: '.$v['iguBelge'] : 'Kaşe / İmza'],
            ['İŞYERİ HEKİMİ', $v['hekimAdi'] ?: '............................', $v['hekimBelge'] ? 'Belge No: '.$v['hekimBelge'] : 'Kaşe / İmza'],
        ] as [$rol, $ad, $alt]) {
            $cell = $imzaSatir->addCell(5160);
            $cell->addText($rol, ['bold' => true, 'size' => 8, 'color' => '1E3A8A'], ['alignment' => Jc::CENTER]);
            $cell->addText($ad, ['bold' => true, 'size' => 8], ['alignment' => Jc::CENTER]);
            $cell->addText($alt, ['size' => 7.5, 'color' => '64748B'], ['alignment' => Jc::CENTER]);
        }

        $gecici = tempnam(sys_get_temp_dir(), 'ycpw');
        IOFactory::createWriter($phpWord, 'Word2007')->save($gecici);
        $ad = 'yillik-calisma-plani-'.Str::slug($firma?->unvan ?? 'firma').'-'.$plan->yil.'.docx';

        return response()->streamDownload(function () use ($gecici) {
            echo file_get_contents($gecici);
            @unlink($gecici);
        }, $ad, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']);
    }
}
