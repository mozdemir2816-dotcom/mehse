<?php

namespace App\Support;

use App\Models\KaldirmaPlani;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class KaldirmaPlaniUretici
{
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

    public static function pdf(KaldirmaPlani $plan): StreamedResponse
    {
        $pdf = self::pdfIcerik($plan);
        $ad = 'kaldirma-plani-'.Str::slug($plan->firma?->unvan ?: 'firma').'-'.Str::slug($plan->belgeNo()).'.pdf';

        return response()->streamDownload(fn () => print ($pdf), $ad);
    }
}
