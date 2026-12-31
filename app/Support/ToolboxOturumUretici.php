<?php

namespace App\Support;

use App\Models\ToolboxOturumu;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Kayıtlı Toolbox Saha Oturumu için Tek Sayfa A4 PDF Katılım Tutanağı Üreticisi.
 */
class ToolboxOturumUretici
{
    public static function pdf(ToolboxOturumu $oturum): StreamedResponse
    {
        $oturum->loadMissing(['firma', 'katilimcilar.calisan']);

        $fotoDataUri = null;
        if (filled($oturum->foto_yolu) && Storage::disk('public')->exists($oturum->foto_yolu)) {
            $tamYol = Storage::disk('public')->path($oturum->foto_yolu);
            $uzanti = strtolower(pathinfo($tamYol, PATHINFO_EXTENSION));
            $mime = match ($uzanti) {
                'png' => 'image/png',
                'webp' => 'image/webp',
                default => 'image/jpeg',
            };
            $icerik = @file_get_contents($tamYol);
            if ($icerik !== false) {
                $fotoDataUri = 'data:'.$mime.';base64,'.base64_encode($icerik);
            }
        }

        $kategoriler = ToolboxKartlari::kategoriler();
        $kategoriEtiket = $kategoriler[$oturum->kategori] ?? $oturum->kategori;

        $pdf = Pdf::loadView('pdf.toolbox-oturum-tutanagi', [
            'oturum' => $oturum,
            'firma' => $oturum->firma,
            'kategoriEtiket' => $kategoriEtiket,
            'fotoDataUri' => $fotoDataUri,
        ])->setPaper('a4', 'portrait');

        $dosya = 'toolbox-katilim-tutanagi-'.Str::slug($oturum->baslik ?: 'oturum').'-'.($oturum->tarih?->format('Y-m-d') ?? now()->format('Y-m-d')).'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $dosya, [
            'Content-Type' => 'application/pdf',
        ]);
    }
}
