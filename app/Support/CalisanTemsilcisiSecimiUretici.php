<?php

namespace App\Support;

use App\Models\CalisanTemsilcisiSecimi;
use App\Models\Firma;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * Çalışan Temsilcisi Seçim süreci belgeleri — isgpratik ATAMA YAZISI/ÇALIŞAN
 * TEMSİLCİSİ referansı (Seçim Duyuru İlanı, Aday Başvuru Dilekçesi, Kesin
 * Aday Listesi, Oy Pusulası, Atama Tutanağı). Hepsi tek bir `dompdf` şablon
 * ailesinde (`pdf.calisan-temsilcisi-*`), atama-yazisi.blade.php ile aynı
 * görsel dilde üretilir.
 */
class CalisanTemsilcisiSecimiUretici
{
    public static function duyuruPdf(CalisanTemsilcisiSecimi $secim): StreamedResponse
    {
        return static::indir($secim, 'duyuru', 'pdf.calisan-temsilcisi-duyuru');
    }

    public static function basvuruDilekcesiPdf(CalisanTemsilcisiSecimi $secim): StreamedResponse
    {
        return static::indir($secim, 'aday-basvuru-dilekcesi', 'pdf.calisan-temsilcisi-basvuru');
    }

    public static function adayListesiPdf(CalisanTemsilcisiSecimi $secim): StreamedResponse
    {
        return static::indir($secim, 'aday-listesi', 'pdf.calisan-temsilcisi-aday-listesi');
    }

    public static function oyPusulasiPdf(CalisanTemsilcisiSecimi $secim): StreamedResponse
    {
        return static::indir($secim, 'oy-pusulasi', 'pdf.calisan-temsilcisi-oy-pusulasi');
    }

    public static function tutanakPdf(CalisanTemsilcisiSecimi $secim): StreamedResponse
    {
        return static::indir($secim, 'atama-tutanagi', 'pdf.calisan-temsilcisi-tutanak');
    }

    /**
     * 6331 s.K. m.20/1-2: Aday çıkmaması veya seçimle belirlenememesi halinde
     * işveren tarafından atama yoluyla Çalışan Temsilcisi görevlendirme tutanağı (PDF).
     *
     * @param  array{atanan_ad_soyad?: ?string, atanan_tc?: ?string, atanan_unvan?: ?string, atama_tarihi?: ?string, gerekce?: ?string}  $ek
     */
    public static function secimsizAtamaPdf(CalisanTemsilcisiSecimi $secim, array $ek = []): StreamedResponse
    {
        $secim->loadMissing('firma.igu');

        $pdf = Pdf::loadView('pdf.calisan-temsilcisi-secimsiz-atama', [
            'secim' => $secim,
            'firma' => $secim->firma,
            'ek' => $ek,
        ])->setPaper('a4');

        $dosyaAdi = 'calisan-temsilcisi-secimsiz-atama-'.Str::slug($secim->firma?->unvan ?? 'firma').'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $dosyaAdi);
    }

    /**
     * B4 — Çalışan Temsilcisi Seçim Sonucu İşyeri İlan Panosu Duyurusu (Tebliğ m.4/5).
     */
    public static function secimSonucDuyurusuPdf(CalisanTemsilcisiSecimi $secim): StreamedResponse
    {
        return static::indir($secim, 'sonuc-duyurusu', 'pdf.calisan-temsilcisi-sonuc-duyurusu');
    }

    private static function indir(CalisanTemsilcisiSecimi $secim, string $ad, string $view): StreamedResponse
    {
        $secim->loadMissing('firma');

        $pdf = Pdf::loadView($view, ['secim' => $secim, 'firma' => $secim->firma])->setPaper('a4');

        $dosyaAdi = 'calisan-temsilcisi-'.$ad.'-'.Str::slug($secim->firma?->unvan ?? 'firma').'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $dosyaAdi);
    }

    /**
     * Firmadan/kayıttan bağımsız, elle doldurulmak üzere "boş şablon" seti —
     * firma adı ve aday/çalışan listeleri boş bırakılır (fiziksel olarak
     * basılıp elle doldurulacak evrak istendiği için). Her 5 belge de aynı
     * blade'i `bos=true` ile render eder; şablonlar kendi içinde firma/aday
     * alanlarını boş çizgi/hücreyle değiştirir.
     *
     * @return array<string, string> dosya adı => PDF içeriği (5 boş seçim belgesi)
     */
    public static function bosBelgeler(?Firma $firma = null): array
    {
        $secim = new CalisanTemsilcisiSecimi;
        $cikti = [];

        foreach ([
            'secim-duyuru-ilani-bos.pdf' => 'pdf.calisan-temsilcisi-duyuru',
            'aday-basvuru-dilekcesi-bos.pdf' => 'pdf.calisan-temsilcisi-basvuru',
            'kesin-aday-listesi-bos.pdf' => 'pdf.calisan-temsilcisi-aday-listesi',
            'oy-pusulasi-bos.pdf' => 'pdf.calisan-temsilcisi-oy-pusulasi',
            'atama-tutanagi-bos.pdf' => 'pdf.calisan-temsilcisi-tutanak',
        ] as $dosyaAdi => $view) {
            $cikti[$dosyaAdi] = Pdf::loadView($view, ['secim' => $secim, 'firma' => $firma, 'bos' => true])->setPaper('a4')->output();
        }

        return $cikti;
    }

    /** Firma verilirse boş belgelerde firma adı/adresi basılır, kişi alanları boş kalır. */
    public static function bosSablonZip(?Firma $firma = null): StreamedResponse
    {
        $secim = new CalisanTemsilcisiSecimi;

        $zipYolu = tempnam(sys_get_temp_dir(), 'mehse-ct-bos').'.zip';
        $zip = new ZipArchive;
        $zip->open($zipYolu, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach (static::bosBelgeler($firma) as $dosyaAdi => $icerik) {
            $zip->addFromString($dosyaAdi, $icerik);
        }

        $zip->close();

        return response()->streamDownload(function () use ($zipYolu) {
            echo file_get_contents($zipYolu);
            @unlink($zipYolu);
        }, 'calisan-temsilcisi-secimi-bos-sablon-seti.zip');
    }
}
