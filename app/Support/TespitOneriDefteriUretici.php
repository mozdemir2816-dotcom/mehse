<?php

namespace App\Support;

use App\Models\TespitOneriDefteri;
use Barryvdh\DomPDF\Facade\Pdf;
use Dompdf\Dompdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Tespit ve Öneri Defteri PDF üretimi (dompdf). isgpratik 65-66.jpg.
 */
class TespitOneriDefteriUretici
{
    public static function dompdf(TespitOneriDefteri $defter): Dompdf
    {
        $defter->loadMissing('firma.igu', 'firma.isyeriHekimi');

        $fotoSayisi = self::fotoSayfaSayisi($defter);
        $tekSayfaHedef = 1 + $fotoSayisi;

        $uret = static function (int $yogunluk) use ($defter): Dompdf {
            $dompdf = Pdf::loadView('pdf.tespit-oneri-defteri', [
                'defter' => $defter,
                'firma' => $defter->firma,
                'yogunluk' => $yogunluk,
            ])->setPaper('a4')->getDomPDF();
            $dompdf->render();

            return $dompdf;
        };

        $secilen = $uret(0);
        $enAzSayfa = $secilen->getCanvas()->get_page_count();

        if ($enAzSayfa > $tekSayfaHedef) {
            foreach ([1, 2, 3] as $yogunluk) {
                $aday = $uret($yogunluk);
                $adaySayfa = $aday->getCanvas()->get_page_count();

                if ($adaySayfa <= $tekSayfaHedef) {
                    $secilen = $aday;
                    break;
                }

                // Çok sayfalı defterde de gereksiz taşan son sayfayı azalt (y3 yalnızca tek sayfa kurtarmak için kullanılır).
                if ($yogunluk <= 2 && $adaySayfa < $enAzSayfa) {
                    $secilen = $aday;
                    $enAzSayfa = $adaySayfa;
                }
            }
        }

        $secilen->getCanvas()->page_script(function ($pageNumber, $pageCount, $canvas, $fontMetrics): void {
            $font = $fontMetrics->getFont('DejaVu Sans', 'normal');
            $canvas->text(495, 826, "Sayfa {$pageNumber} / {$pageCount}", $font, 7, [0.35, 0.4, 0.48]);
        });

        return $secilen;
    }

    public static function pdf(TespitOneriDefteri $defter): StreamedResponse
    {
        $dompdf = self::dompdf($defter);
        $ad = 'tespit-oneri-defteri-'.Str::slug($defter->firma?->unvan ?? 'firma').'.pdf';

        return response()->streamDownload(fn () => print ($dompdf->output()), $ad);
    }

    private static function fotoSayfaSayisi(TespitOneriDefteri $defter): int
    {
        $sayi = 0;

        foreach ((array) ($defter->maddeler ?? []) as $m) {
            $yol = (string) ($m['foto_yolu'] ?? '');
            if ($yol !== '' && is_file(Storage::disk('public')->path($yol))) {
                $sayi++;
            }
        }

        return $sayi;
    }
}
