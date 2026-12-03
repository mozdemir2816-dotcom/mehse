<?php

namespace App\Support;

use App\Models\Sertifika;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * Sertifika PDF üretimi (dompdf) — isgpratik 66-68.jpg. Katılımcı başına
 * ayrı bir sayfa üretilir; ayrıca zip() ile her katılımcıya ayrı PDF dosyası
 * tek ZIP arşivi olarak indirilebilir.
 */
class SertifikaUretici
{
    /** @param  bool  $imzali  false = imzasız (matbu): eğitici kaşe/imza görselleri basılmaz */
    public static function pdf(Sertifika $s, bool $imzali = true, bool $tcMaskele = false, bool $arkaliOnlu = false): StreamedResponse
    {
        $s->loadMissing('firma');

        $pdf = Pdf::loadView('pdf.sertifika', [
            'sertifika' => $s,
            'firma' => $s->firma,
            'imzali' => $imzali,
            'tcMaskele' => $tcMaskele,
            'arkaliOnlu' => $arkaliOnlu,
        ])->setPaper('a4', 'landscape');

        $ek = $arkaliOnlu ? '-arkali-onlu' : '';
        $ad = 'sertifika-'.Str::slug($s->tipEtiketi()).'-'.Str::slug($s->firma?->unvan ?? 'firma').$ek.'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $ad);
    }

    /**
     * Seçilen dağıtım şekline göre PDF indirir:
     * - toplu ($tekTek = false): tüm katılımcılar tek PDF dosyasında
     * - tek tek ($tekTek = true): tek katılımcıda kişi adıyla PDF, çoklu katılımcıda isimle ayrılmış PDF'ler (ZIP)
     */
    public static function indir(
        Sertifika $s,
        bool $imzali = true,
        bool $tcMaskele = false,
        bool $arkaliOnlu = false,
        bool $tekTek = false,
    ): StreamedResponse|BinaryFileResponse {
        if (! $tekTek) {
            return self::pdf($s, $imzali, $tcMaskele, $arkaliOnlu);
        }

        $katilimcilar = array_values($s->katilimcilar ?? []);

        if (count($katilimcilar) <= 1) {
            $s->loadMissing('firma');

            $pdf = Pdf::loadView('pdf.sertifika', [
                'sertifika' => $s,
                'firma' => $s->firma,
                'imzali' => $imzali,
                'tcMaskele' => $tcMaskele,
                'arkaliOnlu' => $arkaliOnlu,
            ])->setPaper('a4', 'landscape');

            $kisiAd = Str::slug((string) ($katilimcilar[0]['ad_soyad'] ?? '')) ?: 'katilimci';

            return response()->streamDownload(fn () => print ($pdf->output()), $kisiAd.'.pdf');
        }

        return self::zip($s, $imzali, $tcMaskele, $arkaliOnlu);
    }

    /** Katılımcı başına ayrı PDF dosyası üreterek tek ZIP arşivi olarak indirir. */
    public static function zip(Sertifika $s, bool $imzali = true, bool $tcMaskele = false, bool $arkaliOnlu = false): BinaryFileResponse
    {
        $s->loadMissing('firma');
        $katilimcilar = array_values($s->katilimcilar ?? []);

        $hamYol = tempnam(sys_get_temp_dir(), 'mehse_sertifika_');
        $geciciYol = $hamYol.'.zip';
        @unlink($hamYol);

        $zip = new ZipArchive;
        $zip->open($geciciYol, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $kullanilan = [];

        foreach ($katilimcilar as $i => $k) {
            $tekil = $s->replicate();
            $tekil->katilimcilar = [$k];
            $tekil->setRelation('firma', $s->firma);

            $pdf = Pdf::loadView('pdf.sertifika', [
                'sertifika' => $tekil,
                'firma' => $s->firma,
                'imzali' => $imzali,
                'tcMaskele' => $tcMaskele,
                'arkaliOnlu' => $arkaliOnlu,
            ])->setPaper('a4', 'landscape');

            $dosyaAdi = self::benzersizDosyaAdi((string) ($k['ad_soyad'] ?? ''), $i + 1, $kullanilan);
            $zip->addFromString($dosyaAdi, $pdf->output());
        }

        $zip->close();

        $zipAdi = 'sertifikalar-'.Str::slug($s->tipEtiketi()).'-'.Str::slug($s->firma?->unvan ?? 'firma').'.zip';

        return response()->download($geciciYol, $zipAdi)->deleteFileAfterSend(true);
    }

    /** @param  array<string, int>  $kullanilan */
    private static function benzersizDosyaAdi(string $adSoyad, int $sira, array &$kullanilan): string
    {
        $temel = Str::slug($adSoyad) ?: 'katilimci-'.$sira;
        $kullanilan[$temel] = ($kullanilan[$temel] ?? 0) + 1;

        return $kullanilan[$temel] === 1
            ? $temel.'.pdf'
            : $temel.'-'.$kullanilan[$temel].'.pdf';
    }
}
