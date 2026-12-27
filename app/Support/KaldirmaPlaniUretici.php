<?php

namespace App\Support;

use App\Models\KaldirmaPlani;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class KaldirmaPlaniUretici
{
    /** Yüklü ekipman / saha referans fotoğrafını DomPDF uyumlu base64 Data URI'ye dönüştürür. */
    public static function fotoDataUri(KaldirmaPlani $plan): ?string
    {
        $yol = $plan->ekVeriler()['ekipman_foto_yolu'] ?? null;
        if (! is_string($yol) || ! str_starts_with($yol, 'kaldirma-plani-foto/') || str_contains($yol, '..')) {
            return null;
        }
        if (! Storage::disk('public')->exists($yol)) {
            return null;
        }
        $bytes = Storage::disk('public')->get($yol);
        if ($bytes === null || $bytes === '') {
            return null;
        }
        $ext = strtolower(pathinfo($yol, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };

        return 'data:'.$mime.';base64,'.base64_encode($bytes);
    }

    /** Hızlı tek sayfa A4 dikey saha formu PDF içeriği. */
    public static function pdfIcerik(KaldirmaPlani $plan): string
    {
        $plan->loadMissing(['firma.igu', 'ekipman']);
        $hesap = $plan->hesapOzeti();
        $ek = $plan->ekVeriler();
        $veri = $plan->toArray();
        $veri['ek_veriler'] = $ek;
        $semaUri = KaldirmaPlaniSemaUretici::dataUri($veri);

        return Pdf::loadView('pdf.kaldirma-plani', [
            'plan' => $plan,
            'firma' => $plan->firma,
            'hesap' => $hesap,
            'semaUri' => $semaUri,
            'fotoUri' => self::fotoDataUri($plan),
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
        $veri = $plan->toArray();
        $veri['ek_veriler'] = $ek;
        $semaUri = KaldirmaPlaniSemaUretici::dataUri($veri);
        $grafikUri = KaldirmaPlaniGrafikUretici::dataUri($veri);

        return Pdf::loadView('pdf.kaldirma-plani-paket', [
            'plan' => $plan,
            'firma' => $plan->firma,
            'hesap' => $hesap,
            'ek' => $ek,
            'semaUri' => $semaUri,
            'grafikUri' => $grafikUri,
            'fotoUri' => self::fotoDataUri($plan),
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
