<?php

namespace App\Support;

use App\Models\IsyeriHesabi;
use App\Models\Teblig;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A4 "Tebliğ ve Tebellüğ Belgesi" (Hukuki İspat PDF'i) üreticisi.
 * Her indirme işlemini değiştirilemez teblig_loglari tablosuna PDF_DOWNLOADED olarak işler.
 */
class TebligBelgesiUretici
{
    public static function pdf(Teblig $teblig, User|IsyeriHesabi|null $aktor = null, ?Request $request = null): StreamedResponse
    {
        $teblig->loadMissing(['firma.igu', 'firma.isyeriHekimi', 'gonderen', 'ekler', 'loglar', 'ustTeblig']);

        if (! $teblig->taslakMi()) {
            TebligServisi::logla($teblig, 'PDF_DOWNLOADED', $aktor, [
                'content_hash' => $teblig->content_hash,
                'integrity_valid' => $teblig->butunlukDogrula(),
            ], $request);
            $teblig->load('loglar');
        }

        $html = view('pdf.teblig-ispat-belgesi', [
            'teblig' => $teblig,
            'firma' => $teblig->firma,
            'butunlukGecerli' => $teblig->butunlukDogrula(),
        ])->render();

        $dosyaAdi = strtolower($teblig->teblig_no).'-teblig-tebellug-belgesi.pdf';

        return response()->streamDownload(function () use ($html): void {
            echo Pdf::loadHTML($html)->setPaper('a4', 'portrait')->output();
        }, $dosyaAdi, ['Content-Type' => 'application/pdf']);
    }
}
