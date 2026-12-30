<?php

namespace App\Support;

use App\Models\Firma;
use App\Models\KimyasalUrun;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Kimyasal Ürün Envanter Listesi üreticisi — geriye dönük uyumlu PDF/Excel +
 * 35 sütun seçicili Excel, 2 biçimli PDF (Özet Tablo + Madde Kartları / Tablo)
 * ve toplu Excel şablonu / içe aktarıcı.
 */
class KimyasalEnvanterUretici
{
    public static function pdf(Firma $firma): StreamedResponse
    {
        $urunler = $firma->kimyasalUrunler()->where('aktif', true)->orderBy('urun_adi')->get();

        $pdf = Pdf::loadView('pdf.kimyasal-envanter', [
            'firma' => $firma,
            'urunler' => $urunler,
            'ghsTanim' => config('isg.kimyasal.ghs'),
        ])->setPaper('a4', 'landscape');

        $ad = 'kimyasal-envanter-'.Str::slug($firma->unvan ?? 'firma').'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $ad);
    }

    /** Sahaya asılabilir TRGS 510 (2021) N×N Kimyasal Depolama Uyumluluk Matrisi & Yerleşim Planı PDF'i (A4 yatay). */
    public static function depolamaMatrisiPdf(Firma $firma): StreamedResponse
    {
        $urunler = $firma->kimyasalUrunler()->where('aktif', true)->orderBy('urun_adi')->limit(24)->get();
        $matris = KimyasalKatalogVerisi::depolamaMatrisi($urunler);
        $uyumsuzluklar = KimyasalKatalogVerisi::depolamaUyumsuzluklari($urunler);
        $analiz = KimyasalDepolamaMotoru::analizEt($urunler);

        $pdf = Pdf::loadView('pdf.kimyasal-depolama-matrisi', [
            'firma' => $firma,
            'matris' => $matris,
            'uyumsuzluklar' => $uyumsuzluklar,
            'analiz' => $analiz,
        ])->setPaper('a4', 'landscape');

        $ad = 'kimyasal-depolama-matrisi-'.Str::slug($firma->unvan ?? 'firma').'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $ad, ['Content-Type' => 'application/pdf']);
    }

    /** TRGS 510 (2021) 3 sekmeli Kimyasal Depolama Uyumluluk & Yerleşim Planı Excel (.xlsx) çıktısı. */
    public static function depolamaMatrisiExcel(Firma $firma): StreamedResponse
    {
        ExcelBellek::artir();

        $urunler = $firma->kimyasalUrunler()->where('aktif', true)->orderBy('urun_adi')->get();
        $analiz = KimyasalDepolamaMotoru::analizEt($urunler);
        $ozet = $analiz['ozet'];

        $kitap = new Spreadsheet;
        $inceKenarlik = [
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => 'CBD5E1'],
                ],
            ],
        ];

        // ---- SEKME 1: ÖNERİLEN DEPO BÖLÜMLERİ (A–G) ----
        $s1 = $kitap->getActiveSheet();
        $s1->setTitle('Depo Bolumleri A-G');

        $s1->setCellValue('A1', 'MEHSE İSG · TRGS 510 (2021) KİMYASAL DEPOLAMA YERLEŞİM PLANI');
        $s1->mergeCells('A1:F1');
        $s1->getStyle('A1')->getFont()->setBold(true)->setSize(13)->getColor()->setRGB('FFFFFF');
        $s1->getStyle('A1:F1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('0F766E');

        $s1->setCellValue('A2', 'Firma: '.($firma->unvan ?: 'İşyeri').' · Tarih: '.now('Europe/Istanbul')->format('d.m.Y H:i')
            ." · Toplam: {$ozet['toplam']} madde · Önerilen Bölüm: {$ozet['bolge_sayisi']} · Yasak Çift: {$ozet['yasak_sayisi']} (Aynı Depo: {$ozet['ayni_depo_sayisi']}) · Şartlı: {$ozet['sartli_sayisi']}");
        $s1->mergeCells('A2:F2');
        $s1->getStyle('A2')->getFont()->setSize(9)->getColor()->setRGB('334155');
        $s1->getStyle('A2:F2')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F1F5F9');

        $s1Baslik = ['Bölüm', 'Önerilen Depo / Dolap Adı', 'TRGS 510 LGK Sınıfları', 'Madde Sayısı', 'Kimyasallar (CAS · Mevcut Depo)', 'Güvenlik ve Depolama Önlemi'];
        $s1->fromArray($s1Baslik, null, 'A4');
        $s1->getStyle('A4:F4')->getFont()->setBold(true)->getColor()->setRGB('0F172A');
        $s1->getStyle('A4:F4')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('CCFBF1');

        $satir = 5;
        foreach ($analiz['bolgeler'] as $b) {
            $maddeMetin = collect($b['maddeler'])
                ->map(fn (array $m) => $m['ad'].' [LGK '.$m['lgk'].']'.($m['cas'] ? " ({$m['cas']})" : '')." — {$m['depo']}")
                ->implode("\n");
            $s1->fromArray([
                'Bölüm '.$b['kod'],
                $b['ad'],
                implode(', ', array_map(fn ($l) => 'LGK '.$l, $b['lgkler'])),
                count($b['maddeler']),
                $maddeMetin,
                $b['onlem'],
            ], null, "A{$satir}");
            $s1->getStyle("A{$satir}:F{$satir}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
            $s1->getStyle("A{$satir}")->getFont()->setBold(true);
            $satir++;
        }
        if ($satir === 5) {
            $s1->setCellValue('A5', 'Aktif kimyasal kaydı bulunmamaktadır.');
            $s1->mergeCells('A5:F5');
            $satir = 6;
        }
        $s1->getStyle('A4:F'.($satir - 1))->applyFromArray($inceKenarlik);
        $s1->getColumnDimension('A')->setWidth(12);
        $s1->getColumnDimension('B')->setWidth(32);
        $s1->getColumnDimension('C')->setWidth(20);
        $s1->getColumnDimension('D')->setWidth(14);
        $s1->getColumnDimension('E')->setWidth(48);
        $s1->getColumnDimension('F')->setWidth(52);
        $s1->freezePane('A5');

        // ---- SEKME 2: N×N UYUMLULUK MATRİSİ ----
        $s2 = $kitap->createSheet();
        $s2->setTitle('NxN Uyumluluk Matrisi');

        $maddeler = $analiz['maddeler'];
        $hucreler = $analiz['hucreler'];
        $n = count($maddeler);

        $s2->setCellValue('A1', '# / Kimyasal Madde');
        $s2->setCellValue('B1', 'LGK');
        $s2->setCellValue('C1', 'Bölüm');
        $s2->setCellValue('D1', 'Mevcut Depo');
        for ($j = 0; $j < $n; $j++) {
            $kol = Coordinate::stringFromColumnIndex($j + 5);
            $s2->setCellValue("{$kol}1", ($j + 1)."\nLGK ".$maddeler[$j]['lgk']);
            $s2->getColumnDimension($kol)->setWidth(9);
        }
        $sonKol = Coordinate::stringFromColumnIndex(max(4, $n + 4));
        $s2->getStyle("A1:{$sonKol}1")->getFont()->setBold(true);
        $s2->getStyle("A1:{$sonKol}1")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E2E8F0');
        $s2->getStyle("A1:{$sonKol}1")->getAlignment()->setWrapText(true)->setHorizontal(Alignment::HORIZONTAL_CENTER);

        foreach ($maddeler as $i => $m) {
            $r = $i + 2;
            $s2->setCellValue("A{$r}", ($i + 1).'. '.$m['ad']);
            $s2->setCellValue("B{$r}", 'LGK '.$m['lgk']);
            $s2->setCellValue("C{$r}", 'Bölüm '.($m['bolge_kod'] ?? '-'));
            $s2->setCellValue("D{$r}", $m['depo']);
            $s2->getStyle("B{$r}:C{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            for ($j = 0; $j < $n; $j++) {
                $kol = Coordinate::stringFromColumnIndex($j + 5);
                $durum = $hucreler[$i][$j] ?? 'uyumlu';
                [$simge, $bg, $fg] = match ($durum) {
                    'kendi' => ['—', 'E2E8F0', '64748B'],
                    'yasak' => ['×', 'FEE2E2', '991B1B'],
                    'sartli' => ['!', 'FEF3C7', '92400E'],
                    default => ['+', 'DCFCE7', '166534'],
                };
                $s2->setCellValue("{$kol}{$r}", $simge);
                $s2->getStyle("{$kol}{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $s2->getStyle("{$kol}{$r}")->getFont()->setBold(true)->getColor()->setRGB($fg);
                $s2->getStyle("{$kol}{$r}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($bg);
            }
        }
        $s2->getStyle('A1:'.$sonKol.max(1, $n + 1))->applyFromArray($inceKenarlik);
        $s2->getColumnDimension('A')->setWidth(30);
        $s2->getColumnDimension('B')->setWidth(10);
        $s2->getColumnDimension('C')->setWidth(10);
        $s2->getColumnDimension('D')->setWidth(22);
        $s2->freezePane('E2');

        // ---- SEKME 3: YASAK VE ŞARTLI ÇİFTLER ----
        $s3 = $kitap->createSheet();
        $s3->setTitle('Yasak ve Sartli Ciftler');

        $s3Baslik = [
            'Durum', 'Aynı Depo?', '1. Madde', 'LGK 1', 'Mevcut Depo 1',
            '2. Madde', 'LGK 2', 'Mevcut Depo 2', 'Kural / Dayanak', 'Tehlike / Açıklama', 'Gerekli Önlem / Koşul',
        ];
        $s3->fromArray($s3Baslik, null, 'A1');
        $s3->getStyle('A1:K1')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $s3->getStyle('A1:K1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('991B1B');

        $r3 = 2;
        foreach (array_merge($analiz['yasak_ciftler'], $analiz['sartli_ciftler']) as $c) {
            $yasakMi = $c['durum'] === 'yasak';
            $s3->fromArray([
                $yasakMi ? '× YASAK' : '! ŞARTLI',
                $c['ayni_depo'] ? 'EVET (ACİL AYIR!)' : 'Farklı / Belirsiz',
                $c['a'],
                'LGK '.$c['a_lgk'],
                $c['a_depo'],
                $c['b'],
                'LGK '.$c['b_lgk'],
                $c['b_depo'],
                $c['kural'],
                $c['baslik'].' — '.$c['aciklama'],
                $c['kosul'],
            ], null, "A{$r3}");
            $bg = $yasakMi ? ($c['ayni_depo'] ? 'FECACA' : 'FEF2F2') : 'FFFBEB';
            $s3->getStyle("A{$r3}:K{$r3}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($bg);
            $s3->getStyle("A{$r3}:K{$r3}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
            $s3->getStyle("A{$r3}")->getFont()->setBold(true)->getColor()->setRGB($yasakMi ? '991B1B' : '92400E');
            $r3++;
        }
        if ($r3 === 2) {
            $s3->setCellValue('A2', 'Yasak veya şartlı depolama çakışması tespit edilmedi.');
            $s3->mergeCells('A2:K2');
            $r3 = 3;
        }
        $s3->getStyle('A1:K'.($r3 - 1))->applyFromArray($inceKenarlik);
        foreach (['A' => 12, 'B' => 18, 'C' => 24, 'D' => 10, 'E' => 18, 'F' => 24, 'G' => 10, 'H' => 18, 'I' => 26, 'J' => 42, 'K' => 44] as $kol => $w) {
            $s3->getColumnDimension($kol)->setWidth($w);
        }
        $s3->freezePane('A2');

        $kitap->setActiveSheetIndex(0);

        $tmp = tempnam(sys_get_temp_dir(), 'kdm').'.xlsx';
        (new Xlsx($kitap))->save($tmp);

        return response()->streamDownload(function () use ($tmp) {
            echo file_get_contents($tmp);
            @unlink($tmp);
        }, 'kimyasal-depolama-uyumluluk-'.Str::slug($firma->unvan ?? 'firma').'.xlsx');
    }

    /**
     * 2 biçimli profesyonel Kimyasal Envanter PDF'i:
     * - 'belge': 1) Özet tablo + 2) Her madde için GHS görselli tam teknik Madde Kartları (ÖNERİLEN)
     * - 'tablo': Seçili sütunlarla yatay A4 tablo
     *
     * @param  array<int, string>  $sutunlar
     */
    public static function belgePdf(Firma $firma, array $sutunlar = [], string $bicim = 'belge'): StreamedResponse
    {
        $urunler = $firma->kimyasalUrunler()->where('aktif', true)->orderBy('urun_adi')->get();
        $secili = $sutunlar ?: KimyasalKatalogVerisi::varsayilanCiktiSutunlari();
        $tumSutunlar = static::duzSutunHaritasi();
        $secili = array_values(array_filter($secili, fn ($k) => isset($tumSutunlar[$k])));
        if (! $secili) {
            $secili = ['urun_adi', 'cas_no', 'fiziksel_hal', 'sinyal_kelime', 'h_ifadeleri'];
        }

        $ghsDataUri = [];
        foreach (array_keys(KimyasalKatalogVerisi::GHS_PIKTOGRAMLARI) as $kod) {
            $yol = resource_path("images/ghs/{$kod}.png");
            if (is_file($yol)) {
                $ghsDataUri[$kod] = 'data:image/png;base64,'.base64_encode((string) file_get_contents($yol));
            }
        }

        $satirlar = $urunler->map(function (KimyasalUrun $u): array {
            $detay = KimyasalKatalogVerisi::detayOku($u);

            return [
                'model' => $u,
                'detay' => $detay,
                'uyarilar' => KimyasalKatalogVerisi::uyarilar($u, $detay),
                'h_listesi' => KimyasalKatalogVerisi::hKodlariniCoz($detay['h_ifadeleri'] ?? ''),
                'degerler' => static::satirDegerleri($u, $detay),
            ];
        });

        $uyumsuzluklar = KimyasalKatalogVerisi::depolamaUyumsuzluklari($urunler);

        $pdf = Pdf::loadView('pdf.kimyasal-envanter-belge', [
            'firma' => $firma,
            'satirlar' => $satirlar,
            'seciliSutunlar' => $secili,
            'sutunEtiketleri' => $tumSutunlar,
            'bicim' => $bicim === 'tablo' ? 'tablo' : 'belge',
            'ghsDataUri' => $ghsDataUri,
            'uyumsuzluklar' => $uyumsuzluklar,
            'tarih' => now()->format('d.m.Y H:i'),
            'gbfTarihsiz' => $urunler->filter(fn ($u) => $u->sds_tarihi === null)->count(),
            'gbfDosyasiz' => $urunler->reject->sdsVarMi()->count(),
        ])->setPaper('a4', 'landscape');

        $ek = $bicim === 'tablo' ? 'tablo' : 'belge';
        $ad = "kimyasal-envanter-{$ek}-".Str::slug($firma->unvan ?? 'firma').'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $ad);
    }

    /** SDS / GBF sicili Excel'i (geriye dönük uyumlu 13 sütunlu standart çıktı). */
    public static function excel(Firma $firma): StreamedResponse
    {
        ExcelBellek::artir();

        $kitap = new Spreadsheet;
        $s = $kitap->getActiveSheet();
        $s->setTitle('SDS Sicili');

        $basliklar = [
            'Ürün', 'CAS', 'Tedarikçi', 'Fiziksel Hal', 'Kullanım Alanı', 'Miktar', 'GHS / CLP',
            'SDS', 'SDS Tarihi', 'Sonraki Gözden Geçirme', 'Durum', 'Depolama', 'Açıklama',
        ];
        $son = Coordinate::stringFromColumnIndex(count($basliklar));
        $s->fromArray($basliklar, null, 'A1');
        $s->getStyle("A1:{$son}1")->getFont()->setBold(true);
        $s->getStyle("A1:{$son}1")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E8E5F2');

        $durum = ['gecikmis' => 'Gecikmiş', 'yaklasan' => 'Yaklaşıyor'];

        foreach ($firma->kimyasalUrunler()->where('aktif', true)->orderBy('urun_adi')->get()->values() as $i => $u) {
            $s->fromArray([
                $u->urun_adi,
                $u->cas_no,
                $u->tedarikci,
                config('isg.kimyasal.fiziksel_hal.'.$u->fiziksel_hal),
                $u->kullanim_alani,
                $u->miktar,
                implode(', ', $u->ghsEtiketleri()),
                $u->sdsVarMi() ? 'Var' : 'Eksik',
                $u->sds_tarihi?->format('d.m.Y'),
                $u->sonraki_gozden_gecirme?->format('d.m.Y'),
                $durum[$u->gozdenGecirmeDurumu()] ?? 'Güncel',
                $u->depolama,
                $u->aciklama,
            ], null, 'A'.($i + 2));
        }

        for ($i = 1; $i <= count($basliklar); $i++) {
            $s->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
        }
        $s->freezePane('A2');

        $tmp = tempnam(sys_get_temp_dir(), 'sds').'.xlsx';
        (new Xlsx($kitap))->save($tmp);

        return response()->streamDownload(function () use ($tmp) {
            echo file_get_contents($tmp);
            @unlink($tmp);
        }, 'sds-sicili-'.Str::slug($firma->unvan ?? 'firma').'.xlsx');
    }

    /**
     * 35 sütun seçicili özel Excel (.xlsx) çıktısı.
     *
     * @param  array<int, string>  $sutunlar
     */
    public static function ozelExcel(Firma $firma, array $sutunlar = []): StreamedResponse
    {
        ExcelBellek::artir();

        $tumSutunlar = static::duzSutunHaritasi();
        $secili = array_values(array_filter(
            $sutunlar ?: KimyasalKatalogVerisi::varsayilanCiktiSutunlari(),
            fn ($k) => isset($tumSutunlar[$k])
        ));
        if (! $secili) {
            $secili = ['urun_adi', 'cas_no', 'fiziksel_hal', 'sinyal_kelime', 'h_ifadeleri'];
        }

        $kitap = new Spreadsheet;
        $s = $kitap->getActiveSheet();
        $s->setTitle('Kimyasal Envanter');

        $basliklar = array_map(fn ($k) => $tumSutunlar[$k], $secili);
        $son = Coordinate::stringFromColumnIndex(count($basliklar));
        $s->fromArray($basliklar, null, 'A1');
        $s->getStyle("A1:{$son}1")->getFont()->setBold(true);
        $s->getStyle("A1:{$son}1")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('CCFBF1');

        $urunler = $firma->kimyasalUrunler()->where('aktif', true)->orderBy('urun_adi')->get()->values();
        foreach ($urunler as $i => $u) {
            $detay = KimyasalKatalogVerisi::detayOku($u);
            $degerler = static::satirDegerleri($u, $detay);
            $satir = array_map(fn ($k) => $degerler[$k] ?? '', $secili);
            $s->fromArray($satir, null, 'A'.($i + 2));
        }

        for ($i = 1; $i <= count($basliklar); $i++) {
            $s->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
        }
        $s->freezePane('A2');

        $tmp = tempnam(sys_get_temp_dir(), 'kim').'.xlsx';
        (new Xlsx($kitap))->save($tmp);

        return response()->streamDownload(function () use ($tmp) {
            echo file_get_contents($tmp);
            @unlink($tmp);
        }, 'kimyasal-envanter-'.Str::slug($firma->unvan ?? 'firma').'.xlsx');
    }

    /** Toplu kimyasal yükleme Excel şablonu. */
    public static function sablonIndir(): StreamedResponse
    {
        $kitap = new Spreadsheet;
        $s = $kitap->getActiveSheet();
        $s->setTitle('KİMYASAL ENVANTER');

        $basliklar = [
            'Madde Adı *', 'CAS No', 'Üretici / Tedarikçi', 'Fiziksel Hâl', 'Miktar', 'Birim',
            'Kullanım Alanı', 'Depolama Yeri', 'Sinyal Kelimesi', 'H İfadeleri', 'Gerekli KKD',
            'Birlikte Depolanmamalı', 'GBF Tarihi (GG.AA.YYYY)', 'GBF Sürümü', 'UN No',
        ];

        $s->fromArray($basliklar, null, 'A1');
        $s->fromArray([
            'Aseton', '67-64-1', 'Örnek Kimya A.Ş.', 'Sıvı', '200', 'L',
            'Boyahane Temizlik', 'Yanıcı Dolap 1', 'Tehlike', 'H225, H319, H336',
            'A tipi maske, butil eldiven, gözlük', 'Kuvvetli oksitleyiciler', now()->subMonths(3)->format('d.m.Y'), 'Rev.2', '1090',
        ], null, 'A2');
        $s->fromArray([
            'Hidroklorik Asit (%32-37)', '7647-01-0', 'Örnek Kimya A.Ş.', 'Sıvı', '50', 'L',
            'Yüzey Temizleme', 'Asit Dolabı', 'Tehlike', 'H290, H314, H335',
            'E tipi maske, neopren eldiven, yüz siperi', 'Bazlar, çamaşır suyu (klor gazı!)', now()->subMonths(5)->format('d.m.Y'), 'Rev.1', '1789',
        ], null, 'A3');

        $son = Coordinate::stringFromColumnIndex(count($basliklar));
        $s->getStyle("A1:{$son}1")->getFont()->setBold(true);
        $s->getStyle("A1:{$son}1")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('CCFBF1');
        $s->freezePane('A2');
        for ($i = 1; $i <= count($basliklar); $i++) {
            $s->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
        }

        $yazici = new Xlsx($kitap);

        return response()->streamDownload(fn () => $yazici->save('php://output'), 'kimyasal-toplu-yukleme-sablonu.xlsx');
    }

    /**
     * Excel / CSV'den firmaya toplu kimyasal aktarımı (katalogla otomatik zenginleştirir).
     *
     * @return array{basarili: int, guncellenen: int, hatalar: array<int, string>}
     */
    public static function excelIceAktar(string $dosyaYolu, Firma $firma): array
    {
        ExcelBellek::artir();

        $reader = IOFactory::createReaderForFile($dosyaYolu);
        $reader->setReadDataOnly(true);
        $satirlar = $reader->load($dosyaYolu)->getActiveSheet()->toArray(null, true, false, false);

        if (count($satirlar) < 2) {
            return ['basarili' => 0, 'guncellenen' => 0, 'hatalar' => ['Dosyada veri satırı bulunamadı.']];
        }

        $eslesme = [
            'maddeadi' => 'urun_adi', 'urunadi' => 'urun_adi', 'kimyasaladi' => 'urun_adi', 'urun' => 'urun_adi', 'madde' => 'urun_adi',
            'casno' => 'cas_no', 'cas' => 'cas_no',
            'ureticitedarikci' => 'tedarikci', 'tedarikci' => 'tedarikci', 'uretici' => 'tedarikci',
            'fizikselhal' => 'fiziksel_hal', 'hal' => 'fiziksel_hal',
            'miktar' => 'miktar_sayi', 'birim' => 'birim',
            'kullanimalani' => 'kullanim_alani', 'kullanimamaci' => 'kullanim_alani', 'bolum' => 'kullanim_alani',
            'depolamayeri' => 'depolama_yeri', 'depolama' => 'depolama',
            'sinyalkelimesi' => 'sinyal_kelime', 'sinyal' => 'sinyal_kelime',
            'hifadeleri' => 'h_ifadeleri', 'hkodlari' => 'h_ifadeleri',
            'pifadeleri' => 'p_ifadeleri',
            'gereklikkd' => 'kkd', 'kkd' => 'kkd',
            'birliktedepolanmamali' => 'uyumsuz', 'uyumsuz' => 'uyumsuz',
            'gbftarihiggaayyyy' => 'sds_tarihi', 'gbftarihi' => 'sds_tarihi', 'sdstarihi' => 'sds_tarihi',
            'gbfsurumu' => 'gbf_surumu', 'unno' => 'un_no', 'ecno' => 'ec_no',
        ];

        $baslik = array_shift($satirlar);
        $sutunlar = [];
        foreach ($baslik as $i => $b) {
            $sutunlar[$i] = $eslesme[static::norm((string) $b)] ?? null;
        }

        if (! in_array('urun_adi', $sutunlar, true)) {
            return ['basarili' => 0, 'guncellenen' => 0, 'hatalar' => ['"Madde Adı *" sütunu bulunamadı.']];
        }

        $basarili = 0;
        $guncellenen = 0;
        $hatalar = [];

        foreach ($satirlar as $idx => $satir) {
            $no = $idx + 2;
            if (collect($satir)->every(fn ($h) => blank(is_string($h) ? trim($h) : $h))) {
                continue;
            }

            $v = [];
            foreach ($sutunlar as $i => $alan) {
                if ($alan === null) {
                    continue;
                }
                $deger = is_string($satir[$i] ?? null) ? trim($satir[$i]) : ($satir[$i] ?? null);
                if ($deger === '' || $deger === null) {
                    continue;
                }
                $v[$alan] = $alan === 'sds_tarihi' ? static::tarihCoz($deger) : (string) $deger;
            }

            if (blank($v['urun_adi'] ?? null)) {
                $hatalar[] = "Satır {$no}: Madde Adı boş, atlandı.";

                continue;
            }

            try {
                // Katalogdan eksik teknik bilgileri otomatik zenginleştir
                $katalog = KimyasalKatalogVerisi::katalogAra($v['cas_no'] ?? $v['urun_adi'], 1)[0] ?? null;

                $hal = static::halCoz($v['fiziksel_hal'] ?? ($katalog['hal'] ?? ''));
                $miktarBirlesik = trim(($v['miktar_sayi'] ?? '').' '.($v['birim'] ?? '')) ?: null;

                $ozet = [
                    'ec_no' => $v['ec_no'] ?? ($katalog['ec'] ?? ''),
                    'gbf_surumu' => $v['gbf_surumu'] ?? '',
                    'formul' => $katalog['formul'] ?? '',
                    'un_no' => $v['un_no'] ?? ($katalog['un'] ?? ''),
                    'miktar_sayi' => $v['miktar_sayi'] ?? '',
                    'birim' => $v['birim'] ?? '',
                    'depolama_yeri' => $v['depolama_yeri'] ?? '',
                    'uyumsuz' => $v['uyumsuz'] ?? ($katalog['uyumsuz'] ?? ''),
                    'sinyal_kelime' => $v['sinyal_kelime'] ?? ($katalog['sinyal'] ?? ''),
                    'h_ifadeleri' => $v['h_ifadeleri'] ?? ($katalog['h_ifadeleri'] ?? ''),
                    'p_ifadeleri' => $v['p_ifadeleri'] ?? ($katalog['p_ifadeleri'] ?? ''),
                    'zararlilik_sinifi' => $katalog['zararlilik_sinifi'] ?? '',
                    'maruziyet' => $katalog['maruziyet'] ?? '',
                    'kkd' => $v['kkd'] ?? ($katalog['kkd'] ?? ''),
                    'ilk_yardim' => $katalog['ilk_yardim'] ?? '',
                    'dokulme' => $katalog['dokulme'] ?? '',
                    'kanserojenlik' => $katalog['kanserojenlik'] ?? '',
                    'parlama_noktasi' => $katalog['parlama_noktasi'] ?? '',
                    'lel' => $katalog['lel'] ?? '',
                    'uel' => $katalog['uel'] ?? '',
                    'otoyanma' => $katalog['otoyanma'] ?? '',
                    'buhar_yogunlugu' => $katalog['buhar_yogunlugu'] ?? '',
                    'nfpa' => $katalog['nfpa'] ?? '',
                    'yangin' => $katalog['yangin'] ?? '',
                    'veri_kaynagi' => $katalog ? 'Excel + MEHSE Katalog' : 'Excel yükleme',
                    'kaynak_notu' => $katalog['kaynak_notu'] ?? '',
                ];

                $kayit = [
                    'firma_id' => $firma->id,
                    'urun_adi' => $v['urun_adi'],
                    'cas_no' => $v['cas_no'] ?? ($katalog['cas'] ?? null),
                    'tedarikci' => $v['tedarikci'] ?? null,
                    'fiziksel_hal' => $hal ?: null,
                    'kullanim_alani' => $v['kullanim_alani'] ?? null,
                    'miktar' => $miktarBirlesik,
                    'depolama' => $v['depolama'] ?? ($katalog['depolama'] ?? null),
                    'ghs' => $katalog['ghs'] ?? [],
                    'sds_tarihi' => $v['sds_tarihi'] ?? null,
                    'aktif' => true,
                ];

                $mevcut = filled($kayit['cas_no'])
                    ? KimyasalUrun::where('firma_id', $firma->id)->where('cas_no', $kayit['cas_no'])->where('urun_adi', $kayit['urun_adi'])->first()
                    : KimyasalUrun::where('firma_id', $firma->id)->where('urun_adi', $kayit['urun_adi'])->first();

                if ($mevcut) {
                    $kayit['ozet'] = KimyasalKatalogVerisi::ozetBirlestir($mevcut->ozet ?? [], array_filter($ozet, fn ($x) => $x !== ''));
                    $mevcut->update(array_filter($kayit, fn ($x) => $x !== null && $x !== []));
                    $guncellenen++;
                } else {
                    $kayit['ozet'] = $ozet;
                    KimyasalUrun::create($kayit);
                    $basarili++;
                }
            } catch (Throwable $e) {
                $hatalar[] = "Satır {$no}: {$e->getMessage()}";
            }
        }

        return ['basarili' => $basarili, 'guncellenen' => $guncellenen, 'hatalar' => $hatalar];
    }

    /** @return array<string, string> */
    public static function duzSutunHaritasi(): array
    {
        $duz = [];
        foreach (KimyasalKatalogVerisi::ciktiSutunGruplari() as $alanlar) {
            foreach ($alanlar as $k => $v) {
                $duz[$k] = $v;
            }
        }

        return $duz;
    }

    /** @return array<string, string> */
    public static function satirDegerleri(KimyasalUrun $u, array $d): array
    {
        $uyarilar = KimyasalKatalogVerisi::uyarilar($u, $d);

        return [
            'urun_adi' => (string) $u->urun_adi,
            'cas_no' => (string) ($u->cas_no ?: '—'),
            'tedarikci' => (string) ($u->tedarikci ?: '—'),
            'ec_no' => $d['ec_no'] ?: '—',
            'sds_tarihi' => $u->sds_tarihi?->format('d.m.Y') ?: '—',
            'gbf_surumu' => $d['gbf_surumu'] ?: '—',
            'kdu_ad_soyad' => $d['kdu_ad_soyad'] ?: '—',
            'kdu_sertifika_no' => $d['kdu_sertifika_no'] ?: '—',
            'fiziksel_hal' => KimyasalKatalogVerisi::FIZIKSEL_HALLER[$u->fiziksel_hal ?? ''] ?? ($u->fiziksel_hal ?: '—'),
            'formul' => $d['formul'] ?: '—',
            'un_no' => $d['un_no'] ?: '—',
            'miktar_sayi' => $d['miktar_sayi'] ?: '—',
            'birim' => KimyasalKatalogVerisi::BIRIMLER[$d['birim'] ?? ''] ?? ($d['birim'] ?: '—'),
            'kullanim_alani' => (string) ($u->kullanim_alani ?: '—'),
            'depolama_yeri' => $d['depolama_yeri'] ?: '—',
            'depolama' => (string) ($u->depolama ?: '—'),
            'uyumsuz' => $d['uyumsuz'] ?: '—',
            'sinyal_kelime' => $d['sinyal_kelime'] ?: '—',
            'ghs' => implode(', ', array_map('strtoupper', $u->ghsKodlari())) ?: '—',
            'h_ifadeleri' => $d['h_ifadeleri'] ?: '—',
            'p_ifadeleri' => $d['p_ifadeleri'] ?: '—',
            'zararlilik_sinifi' => $d['zararlilik_sinifi'] ?: '—',
            'uyarilar' => implode(' · ', array_column($uyarilar, 'metin')) ?: '—',
            'maruziyet' => $d['maruziyet'] ?: '—',
            'kkd' => $d['kkd'] ?: '—',
            'ilk_yardim' => $d['ilk_yardim'] ?: '—',
            'dokulme' => $d['dokulme'] ?: '—',
            'kanserojenlik' => $d['kanserojenlik'] ?: '—',
            'sorumlu' => $d['sorumlu'] ?: '—',
            'sds_durumu' => $u->sdsVarMi() ? 'Yüklü' : 'Eksik',
            'veri_kaynagi' => $d['veri_kaynagi'] ?: '—',
            'parlama_noktasi' => $d['parlama_noktasi'] ?: '—',
            'lel' => $d['lel'] ?: '—',
            'uel' => $d['uel'] ?: '—',
            'otoyanma' => $d['otoyanma'] ?: '—',
            'buhar_yogunlugu' => $d['buhar_yogunlugu'] ?: '—',
            'nfpa' => $d['nfpa'] ?: '—',
            'yangin' => $d['yangin'] ?: '—',
        ];
    }

    private static function halCoz(string $ham): string
    {
        $n = static::norm($ham);

        return match (true) {
            str_contains($n, 'sivi') => 'sivi',
            str_contains($n, 'kati') => 'kati',
            str_contains($n, 'gaz') => 'gaz',
            str_contains($n, 'aerosol') || str_contains($n, 'sprey') => 'aerosol',
            str_contains($n, 'toz') => 'toz',
            str_contains($n, 'macun') || str_contains($n, 'jel') => 'macun',
            default => '',
        };
    }

    private static function tarihCoz(mixed $deger): ?string
    {
        try {
            if (is_numeric($deger)) {
                return Date::excelToDateTimeObject((float) $deger)->format('Y-m-d');
            }

            return Carbon::parse((string) $deger)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    private static function norm(string $s): string
    {
        $s = strtr($s, ['Ç' => 'c', 'ç' => 'c', 'Ğ' => 'g', 'ğ' => 'g', 'İ' => 'i', 'I' => 'i', 'ı' => 'i', 'Ö' => 'o', 'ö' => 'o', 'Ş' => 's', 'ş' => 's', 'Ü' => 'u', 'ü' => 'u']);

        return preg_replace('/[^a-z0-9]/', '', mb_strtolower($s)) ?? '';
    }
}
