<?php

namespace App\Support;

use App\Models\KaldirmaPlani;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class KaldirmaPlaniUretici
{
    /** Hızlı tek sayfa A4 dikey saha formu PDF içeriği. */
    public static function pdfIcerik(KaldirmaPlani $plan): string
    {
        $plan->loadMissing(['firma.igu', 'ekipman']);
        $hesap = $plan->hesapOzeti();
        $semaUri = KaldirmaPlaniSemaUretici::dataUri($plan->toArray());

        return Pdf::loadView('pdf.kaldirma-plani', [
            'plan' => $plan,
            'firma' => $plan->firma,
            'hesap' => $hesap,
            'semaUri' => $semaUri,
        ])->setPaper('a4', 'portrait')->output();
    }

    /** Hızlı tek sayfa A4 dikey saha formu PDF indir. */
    public static function pdf(KaldirmaPlani $plan): StreamedResponse
    {
        $pdf = self::pdfIcerik($plan);
        $ad = 'kaldirma-plani-saha-'.Str::slug($plan->firma?->unvan ?: 'firma').'-'.Str::slug($plan->belgeNo()).'.pdf';

        return response()->streamDownload(fn () => print ($pdf), $ad);
    }

    /** Tam Metot Beyanı (Method Statement) + F01–F06 Ekler Paketi (çok sayfalı A4 PDF). */
    public static function tamPaketPdfIcerik(KaldirmaPlani $plan): string
    {
        $plan->loadMissing(['firma.igu', 'ekipman']);
        $hesap = $plan->hesapOzeti();
        $ek = $plan->ekVeriler();
        $semaUri = KaldirmaPlaniSemaUretici::dataUri($plan->toArray());

        return Pdf::loadView('pdf.kaldirma-plani-paket', [
            'plan' => $plan,
            'firma' => $plan->firma,
            'hesap' => $hesap,
            'ek' => $ek,
            'semaUri' => $semaUri,
        ])->setPaper('a4', 'portrait')->output();
    }

    /** Tam Metot Beyanı + F01–F06 Ekler Paketi PDF indir. */
    public static function tamPaketPdf(KaldirmaPlani $plan): StreamedResponse
    {
        $pdf = self::tamPaketPdfIcerik($plan);
        $ad = 'kaldirma-metot-beyani-paket-'.Str::slug($plan->firma?->unvan ?: 'firma').'-'.Str::slug($plan->belgeNo()).'.pdf';

        return response()->streamDownload(fn () => print ($pdf), $ad);
    }
}
