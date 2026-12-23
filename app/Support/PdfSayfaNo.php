<?php

namespace App\Support;

use Barryvdh\DomPDF\PDF;

/**
 * Her sayfanın sağ altına "Sayfa X / Y" basar. Blade içindeki <script type="text/php">
 * dompdf'te kapalı olduğu (enable_php=false) için numara üreticide tuvale yazılır.
 */
class PdfSayfaNo
{
    public static function ekle(PDF $pdf): PDF
    {
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $tuval = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $tuval->page_text($tuval->get_width() - 84, $tuval->get_height() - 14, 'Sayfa {PAGE_NUM} / {PAGE_COUNT}', $font, 6.5, [0.35, 0.4, 0.48]);

        return $pdf;
    }
}
