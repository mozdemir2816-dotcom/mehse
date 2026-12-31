<?php

namespace App\Support;

use App\Models\KurtarmaEkipmanKontrolu;
use App\Models\KurtarmaPlani;
use Barryvdh\DomPDF\Facade\Pdf;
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
 * İSG Kurtarma Planı Çıktı Üreticisi — PDF (DomPDF), Word (.docx — PhpWord)
 * ve 3 sekmeli Excel (.xlsx — PhpSpreadsheet).
 */
class KurtarmaPlaniUretici
{
    public static function pdf(KurtarmaPlani $plan): StreamedResponse
    {
        $plan->loadMissing(['firma.igu', 'firma.isyeriHekimi', 'isIzinFormu', 'ekipUyeleri', 'ekipmanKontrolleri']);

        $pdf = Pdf::loadView('pdf.kurtarma-plani', [
            'plan' => $plan,
            'firma' => $plan->firma,
            'senaryo' => $plan->senaryoBilgisi() ?? [],
            'kategoriler' => config('kurtarma_senaryolari.ekipman_kategorileri', []),
            'durumlar' => KurtarmaEkipmanKontrolu::DURUMLAR,
        ])->setPaper('a4', 'portrait');

        $ad = 'kurtarma-plani-'.Str::slug($plan->plan_kodu.'-'.($plan->firma?->unvan ?? 'firma')).'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $ad);
    }

    /** Düzenlenebilir A4 Dikey İSG Kurtarma Planı Word (.docx) çıktısı. */
    public static function word(KurtarmaPlani $plan): StreamedResponse
    {
        $plan->loadMissing(['firma.igu', 'firma.isyeriHekimi', 'isIzinFormu', 'ekipUyeleri', 'ekipmanKontrolleri']);
        $firma = $plan->firma;
        $senaryo = $plan->senaryoBilgisi() ?? [];
        $kategoriler = config('kurtarma_senaryolari.ekipman_kategorileri', []);
        $durumlar = KurtarmaEkipmanKontrolu::DURUMLAR;

        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName('Calibri');
        $phpWord->setDefaultFontSize(9);

        $section = $phpWord->addSection([
            'marginTop' => 650, 'marginBottom' => 650, 'marginLeft' => 700, 'marginRight' => 700,
        ]);

        $section->addText('İSG ACİL KURTARMA PLANI', ['bold' => true, 'size' => 14, 'color' => '991B1B'], ['alignment' => Jc::CENTER, 'spaceAfter' => 25]);
        $section->addText(
            $plan->plan_kodu.'  ·  '.$plan->baslik.'  ·  '.($firma?->unvan ?: 'İşyeri'),
            ['size' => 9, 'color' => '475569'],
            ['alignment' => Jc::CENTER, 'spaceAfter' => 90]
        );

        // Bloklayıcı Hazırlık Kapısı Uyarısı
        if ($plan->blokluMu()) {
            $blokT = $section->addTable(['borderSize' => 12, 'borderColor' => 'DC2626', 'cellMargin' => 70, 'width' => 100 * 50, 'unit' => 'pct']);
            $blokT->addRow();
            $cell = $blokT->addCell(9500, ['bgColor' => 'FEF2F2']);
            $cell->addText('BLOKLAYICI HAZIRLIK KAPISI — PLAN UYGULANAMAZ', ['bold' => true, 'size' => 9.5, 'color' => '991B1B'], ['spaceAfter' => 20]);
            $cell->addText((string) $plan->blokMesaji(), ['bold' => true, 'size' => 8.5, 'color' => '991B1B'], ['spaceAfter' => 0]);
            $section->addTextBreak(1);
        }

        // 1. Plan Künyesi
        $section->addText('1. SENARYO VE ÇALIŞMA ALANI BİLGİLERİ', ['bold' => true, 'size' => 10, 'color' => '0F766E'], ['spaceAfter' => 30]);
        $kunye = $section->addTable(['borderSize' => 4, 'borderColor' => '94A3B8', 'cellMargin' => 45, 'width' => 100 * 50, 'unit' => 'pct']);
        foreach ([
            ['Plan Kodu / Tarih', $plan->plan_kodu.' / '.now('Europe/Istanbul')->format('d.m.Y'), 'Risk Seviyesi', KurtarmaPlani::RISK_SEVIYELERI[$plan->risk_seviyesi] ?? $plan->risk_seviyesi],
            ['Senaryo', (string) ($senaryo['ad'] ?? $plan->senaryo_kodu), 'Hedef Müdahale', '≤ '.$plan->hedef_mudahale_dakika.' dakika'],
            ['Çalışma Alanı', $plan->calisma_alani, 'Hazırlık Durumu', KurtarmaPlani::HAZIRLIK_DURUMLARI[$plan->hazirlik_durumu] ?? $plan->hazirlik_durumu],
            ['Bağlı İş İzni (PTW)', $plan->isIzinFormu?->izin_no ?: 'Bağımsız Plan', 'Tatbikat Tarihi', $plan->tatbikat_tarihi?->format('d.m.Y') ?: 'Planlanacak'],
        ] as [$k1, $v1, $k2, $v2]) {
            $kunye->addRow();
            $kunye->addCell(1900, ['bgColor' => 'F1F5F9'])->addText($k1, ['bold' => true, 'size' => 8], ['spaceAfter' => 0]);
            $kunye->addCell(2850)->addText($v1, ['size' => 8], ['spaceAfter' => 0]);
            $kunye->addCell(1900, ['bgColor' => 'F1F5F9'])->addText($k2, ['bold' => true, 'size' => 8], ['spaceAfter' => 0]);
            $kunye->addCell(2850)->addText($v2, ['size' => 8], ['spaceAfter' => 0]);
        }
        if (filled($plan->fizyolojik_esik_notu)) {
            $section->addText('Fizyolojik Eşik: '.$plan->fizyolojik_esik_notu, ['italic' => true, 'size' => 8.3, 'color' => '7F1D1D'], ['spaceBefore' => 40, 'spaceAfter' => 70]);
        }

        // 2. Kurtarma Ekibi
        $section->addText('2. KURTARMA EKİBİ VE ROLLER', ['bold' => true, 'size' => 10, 'color' => '0F766E'], ['spaceBefore' => 60, 'spaceAfter' => 30]);
        $ekipT = $section->addTable(['borderSize' => 4, 'borderColor' => '94A3B8', 'cellMargin' => 40, 'width' => 100 * 50, 'unit' => 'pct']);
        $ekipT->addRow(null, ['tblHeader' => true]);
        foreach (['Rol', 'Ad Soyad', 'Telefon', 'Yetkinlik', 'Tip'] as $b) {
            $ekipT->addCell(1900, ['bgColor' => '1E3A8A'])->addText($b, ['bold' => true, 'color' => 'FFFFFF', 'size' => 8], ['spaceAfter' => 0]);
        }
        foreach ($plan->ekipUyeleri as $u) {
            $ekipT->addRow();
            $ekipT->addCell(2200)->addText($u->rol_adi, ['bold' => true, 'size' => 8], ['spaceAfter' => 0]);
            $ekipT->addCell(2400)->addText($u->ad_soyad, ['size' => 8], ['spaceAfter' => 0]);
            $ekipT->addCell(1600)->addText($u->telefon ?: '—', ['size' => 8], ['spaceAfter' => 0]);
            $ekipT->addCell(2500)->addText($u->yetkinlik_notu ?: '—', ['size' => 8], ['spaceAfter' => 0]);
            $ekipT->addCell(800)->addText($u->yedek_mi ? 'Yedek' : 'Asil', ['size' => 8], ['spaceAfter' => 0]);
        }

        // 3. Ekipman Kontrol Listesi
        $section->addText('3. KURTARMA EKİPMANI HAZIRLIK KONTROLÜ', ['bold' => true, 'size' => 10, 'color' => '0F766E'], ['spaceBefore' => 80, 'spaceAfter' => 30]);
        $ekipmanT = $section->addTable(['borderSize' => 4, 'borderColor' => '94A3B8', 'cellMargin' => 40, 'width' => 100 * 50, 'unit' => 'pct']);
        $ekipmanT->addRow(null, ['tblHeader' => true]);
        foreach (['Ekipman', 'Kategori', 'Zorunlu', 'Durum', 'Adet', 'Son Kontrol / Not'] as $b) {
            $ekipmanT->addCell(1600, ['bgColor' => '0F766E'])->addText($b, ['bold' => true, 'color' => 'FFFFFF', 'size' => 8], ['spaceAfter' => 0]);
        }
        foreach ($plan->ekipmanKontrolleri as $e) {
            $bg = match ($e->durum) { 'var' => 'DCFCE7', 'eksik' => 'FEE2E2', default => 'F1F5F9' };
            $ekipmanT->addRow();
            $ekipmanT->addCell(2800)->addText($e->ekipman_adi, ['bold' => true, 'size' => 8], ['spaceAfter' => 0]);
            $ekipmanT->addCell(1600)->addText($kategoriler[$e->kategori] ?? $e->kategori, ['size' => 7.8], ['spaceAfter' => 0]);
            $ekipmanT->addCell(900)->addText($e->zorunlu_mu ? 'Evet' : 'Hayır', ['size' => 7.8], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
            $ekipmanT->addCell(1300, ['bgColor' => $bg])->addText($durumlar[$e->durum] ?? $e->durum, ['bold' => true, 'size' => 7.8], ['spaceAfter' => 0]);
            $ekipmanT->addCell(700)->addText((string) $e->adet, ['size' => 7.8], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
            $ekipmanT->addCell(2200)->addText(trim(($e->son_kontrol_tarihi?->format('d.m.Y') ?: '—').($e->not ? ' · '.$e->not : '')), ['size' => 7.8], ['spaceAfter' => 0]);
        }

        // 4. Adımlar ve Yapılmayacaklar
        if (! empty($senaryo['adimlar'])) {
            $section->addText('4. ADIM ADIM KURTARMA PROTOKOLÜ', ['bold' => true, 'size' => 10, 'color' => '0F766E'], ['spaceBefore' => 80, 'spaceAfter' => 30]);
            foreach ($senaryo['adimlar'] as $adim) {
                $section->addText($adim, ['size' => 8.3], ['spaceAfter' => 20]);
            }
        }

        if (! empty($plan->yapilmayacaklar)) {
            $section->addText('5. YAPILMAYACAKLAR (KRİTİK GÜVENLİK YASAKLARI)', ['bold' => true, 'size' => 10, 'color' => '991B1B'], ['spaceBefore' => 70, 'spaceAfter' => 25]);
            foreach ($plan->yapilmayacaklar as $y) {
                $section->addText('• '.$y, ['bold' => true, 'size' => 8.3, 'color' => '7F1D1D'], ['spaceAfter' => 20]);
            }
        }

        if (filled($plan->tatbikat_notlari)) {
            $section->addText('Tatbikat Notları: '.$plan->tatbikat_notlari, ['size' => 8.2], ['spaceBefore' => 50, 'spaceAfter' => 50]);
        }

        // İmza Bloğu
        $section->addTextBreak(1);
        $imzalar = (array) ($plan->imza_durumu ?? []);
        $imzaT = $section->addTable(['borderSize' => 0, 'cellMargin' => 40, 'width' => 100 * 50, 'unit' => 'pct']);
        $imzaT->addRow();
        foreach ([
            ['Kurtarma Lideri', $imzalar['lider']['ad'] ?? ''],
            ['Kurtarıcı', $imzalar['kurtarici']['ad'] ?? ''],
            ['İş Güvenliği Uzmanı', ($imzalar['igu']['ad'] ?? '') ?: ($firma?->igu?->ad_soyad ?? '')],
            ['İşveren / Vekili', ($imzalar['isveren']['ad'] ?? '') ?: ($firma?->isveren_vekili ?: ($firma?->isveren_ad ?? ''))],
        ] as [$rol, $ad]) {
            $imzaT->addCell(2375)->addText($rol."\n".($ad ?: '..................')."\nİmza / Tarih", ['size' => 8], ['alignment' => Jc::CENTER]);
        }

        $tmp = tempnam(sys_get_temp_dir(), 'mehse-kp').'.docx';
        WordIOFactory::createWriter($phpWord, 'Word2007')->save($tmp);

        return response()->streamDownload(function () use ($tmp) {
            echo file_get_contents($tmp);
            @unlink($tmp);
        }, 'kurtarma-plani-'.Str::slug($plan->plan_kodu.'-'.($firma?->unvan ?? 'firma')).'.docx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ]);
    }

    /** 3 Sekmeli İSG Kurtarma Planı Excel (.xlsx) çıktısı. */
    public static function excel(KurtarmaPlani $plan): StreamedResponse
    {
        ExcelBellek::artir();
        $plan->loadMissing(['firma', 'isIzinFormu', 'ekipUyeleri', 'ekipmanKontrolleri']);
        $senaryo = $plan->senaryoBilgisi() ?? [];
        $kategoriler = config('kurtarma_senaryolari.ekipman_kategorileri', []);
        $durumlar = KurtarmaEkipmanKontrolu::DURUMLAR;

        $kitap = new Spreadsheet;

        // Sekme 1: Kurtarma Planı Özeti
        $s1 = $kitap->getActiveSheet();
        $s1->setTitle('Kurtarma Planı');
        self::tablo($s1, ['Alan', 'Değer'], [
            ['Plan Kodu', $plan->plan_kodu],
            ['Firma', $plan->firma?->unvan ?: '—'],
            ['Başlık', $plan->baslik],
            ['Senaryo', (string) ($senaryo['ad'] ?? $plan->senaryo_kodu)],
            ['Çalışma Alanı', $plan->calisma_alani],
            ['Risk Seviyesi', KurtarmaPlani::RISK_SEVIYELERI[$plan->risk_seviyesi] ?? $plan->risk_seviyesi],
            ['Hedef Müdahale Süresi (dk)', $plan->hedef_mudahale_dakika],
            ['Hazırlık Durumu', KurtarmaPlani::HAZIRLIK_DURUMLARI[$plan->hazirlik_durumu] ?? $plan->hazirlik_durumu],
            ['Eksik Zorunlu Ekipman Sayısı', $plan->eksik_ekipman_sayisi],
            ['Bloklayıcı Uyarı', $plan->blokMesaji() ?: 'Yok — Plan uygulanabilir'],
            ['Bağlı İş İzni (PTW)', $plan->isIzinFormu?->izin_no ?: '—'],
            ['Fizyolojik Eşik', $plan->fizyolojik_esik_notu ?: '—'],
            ['Tatbikat Tarihi', $plan->tatbikat_tarihi?->format('d.m.Y') ?: '—'],
            ['Tatbikat Notları', $plan->tatbikat_notlari ?: '—'],
            ['Yapılmayacaklar', implode(' | ', (array) ($plan->yapilmayacaklar ?? []))],
        ]);

        // Sekme 2: Ekip ve Roller
        $s2 = $kitap->createSheet();
        $s2->setTitle('Ekip ve Roller');
        self::tablo($s2, ['Rol Kodu', 'Rol Adı', 'Ad Soyad', 'Telefon', 'Yetkinlik Notu', 'Asil / Yedek'], $plan->ekipUyeleri->map(fn ($u) => [
            $u->rol_kodu,
            $u->rol_adi,
            $u->ad_soyad,
            $u->telefon,
            $u->yetkinlik_notu,
            $u->yedek_mi ? 'Yedek' : 'Asil',
        ])->all());

        // Sekme 3: Ekipman Kontrolü
        $s3 = $kitap->createSheet();
        $s3->setTitle('Ekipman Kontrolü');
        self::tablo($s3, ['Ekipman Kodu', 'Ekipman Adı', 'Kategori', 'Zorunlu mu', 'Durum', 'Adet', 'Son Kontrol', 'Not'], $plan->ekipmanKontrolleri->map(fn ($e) => [
            $e->ekipman_kodu,
            $e->ekipman_adi,
            $kategoriler[$e->kategori] ?? $e->kategori,
            $e->zorunlu_mu ? 'Evet' : 'Hayır',
            $durumlar[$e->durum] ?? $e->durum,
            $e->adet,
            $e->son_kontrol_tarihi?->format('d.m.Y'),
            $e->not,
        ])->all());

        $kitap->setActiveSheetIndex(0);

        $tmp = tempnam(sys_get_temp_dir(), 'mehse-kp').'.xlsx';
        (new Xlsx($kitap))->save($tmp);

        return response()->streamDownload(function () use ($tmp) {
            echo file_get_contents($tmp);
            @unlink($tmp);
        }, 'kurtarma-plani-'.Str::slug($plan->plan_kodu.'-'.($plan->firma?->unvan ?? 'firma')).'.xlsx');
    }

    /** @param  array<int, array<int, mixed>>  $satirlar */
    private static function tablo(Worksheet $s, array $basliklar, array $satirlar): void
    {
        $son = Coordinate::stringFromColumnIndex(count($basliklar));
        $s->fromArray($basliklar, null, 'A1');
        $s->getStyle("A1:{$son}1")->getFont()->setBold(true);
        $s->getStyle("A1:{$son}1")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FEE2E2');

        foreach ($satirlar as $i => $satir) {
            $s->fromArray($satir, null, 'A'.($i + 2));
        }

        foreach (range(1, count($basliklar)) as $i) {
            $s->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
        }
        $s->freezePane('A2');
    }
}
