<?php

namespace App\Support;

use App\Models\KkdZimmetFormu;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * KKD Zimmet Formu PDF üretimi (dompdf). isgpratik 71-75.jpg. Her çalışan
 * için ayrı teslim tutanağı sayfası; seçilen KKD seti hepsinde aynıdır.
 */
class KkdZimmetFormuUretici
{
    public static function pdf(KkdZimmetFormu $form, ?string $canliImza = null): StreamedResponse
    {
        $form->loadMissing('firma');

        $pdf = Pdf::loadView('pdf.kkd-zimmet-formu', [
            'form' => $form,
            'firma' => $form->firma,
            'canliImza' => $canliImza,
        ])->setPaper('a4');

        static::sayfaNumarasiBas($pdf);

        $ad = 'kkd-zimmet-formu-'.Str::slug($form->firma?->unvan ?? 'firma').'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $ad);
    }

    /** Sayfa sayacı belgenin gerçek sayfa sayısından basılır ("Sayfa 1 / 2"); zimmet şablonunu basan her yol çağırır. */
    public static function sayfaNumarasiBas(\Barryvdh\DomPDF\PDF $pdf): void
    {
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $tuval = $dompdf->getCanvas();
        $tuval->page_text($tuval->get_width() - 90, $tuval->get_height() - 22, 'Sayfa {PAGE_NUM} / {PAGE_COUNT}',
            $dompdf->getFontMetrics()->getFont('DejaVu Sans'), 8, [0.28, 0.33, 0.41]);
    }
}
