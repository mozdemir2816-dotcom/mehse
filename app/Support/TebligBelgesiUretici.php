<?php

namespace App\Support;

use App\Models\IsyeriHesabi;
use App\Models\Teblig;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A4 "Tebliğ ve Tebellüğ Belgesi" (Hukuki İspat PDF'i) üreticisi ve sunucu arşiv yöneticisi.
 *
 * - mehse_teblig_tebellug_sablonu.pdf tasarımını referans alan DejaVu Sans (tam Türkçe) A4 PDF üretir.
 * - İşveren tebliği onayladığında (ACKNOWLEDGED) PDF'i otomatik üretip sunucuda (private local disk) saklar.
 * - Her indirme işlemini değiştirilemez teblig_loglari tablosuna PDF_DOWNLOADED olarak işler.
 */
class TebligBelgesiUretici
{
    /** Onaylanan tebliğin sunucudaki özel (public olmayan) arşiv yolu. */
    public static function arsivYolu(Teblig $teblig): string
    {
        return 'teblig-arsiv/'.$teblig->company_id.'/'.strtolower($teblig->teblig_no).'-teblig-tebellug-belgesi.pdf';
    }

    /** DomPDF ile A4 Türkçe PDF baytlarını üretir. */
    public static function pdfIcerigi(Teblig $teblig): string
    {
        $teblig->load(['firma.igu', 'firma.isyeriHekimi', 'firma.isyeriHesabi', 'gonderen', 'ekler', 'loglar', 'ustTeblig']);

        $html = view('pdf.teblig-ispat-belgesi', [
            'teblig' => $teblig,
            'firma' => $teblig->firma,
            'butunlukGecerli' => $teblig->butunlukDogrula(),
        ])->render();

        return Pdf::loadHTML($html)
            ->setOptions([
                'defaultFont' => 'DejaVu Sans',
                'isHtml5ParserEnabled' => true,
                'isPhpEnabled' => true,
            ])
            ->setPaper('a4', 'portrait')
            ->output();
    }

    /**
     * A4 "Tebliğ ve Tebellüğ Belgesi" PDF'ini üretir ve sunucunun private (local) diskinde saklar.
     *
     * @return array{path: string, sha256: string, size: int}
     */
    public static function uretVeSakla(Teblig $teblig): array
    {
        $icerik = self::pdfIcerigi($teblig);
        $yol = self::arsivYolu($teblig);

        Storage::disk('local')->put($yol, $icerik);

        return [
            'path' => $yol,
            'sha256' => hash('sha256', $icerik),
            'size' => strlen($icerik),
        ];
    }

    /**
     * Hem uzman hem işveren panelindeki "PDF İndir" butonları için indirme yanıtı döner.
     * Onaylı (ACKNOWLEDGED) tebliğlerde sunucuda saklı arşiv kopyasını sunar (yoksa üretip arşivler).
     */
    public static function pdf(Teblig $teblig, User|IsyeriHesabi|null $aktor = null, ?Request $request = null): StreamedResponse
    {
        $teblig->loadMissing(['firma.igu', 'firma.isyeriHekimi', 'firma.isyeriHesabi', 'gonderen', 'ekler', 'loglar', 'ustTeblig']);

        if (! $teblig->taslakMi()) {
            TebligServisi::logla($teblig, 'PDF_DOWNLOADED', $aktor, [
                'content_hash' => $teblig->content_hash,
                'integrity_valid' => $teblig->butunlukDogrula(),
            ], $request);
        }

        $dosyaAdi = strtolower($teblig->teblig_no).'-teblig-tebellug-belgesi.pdf';
        $arsivYolu = self::arsivYolu($teblig);

        if ($teblig->status === 'ACKNOWLEDGED') {
            if (! Storage::disk('local')->exists($arsivYolu)) {
                self::uretVeSakla($teblig);
            }

            $icerik = (string) Storage::disk('local')->get($arsivYolu);
        } else {
            $icerik = self::pdfIcerigi($teblig);
        }

        return response()->streamDownload(static function () use ($icerik): void {
            echo $icerik;
        }, $dosyaAdi, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * 6331 sayılı Kanun m.8/2 gereği hayati tehlike arz eden ve işverence yerine getirilmeyen /
     * tebellüğden imtina edilen tebliğler için ÇSGB / İŞKUR Bildirim Dilekçesi & İmtina Tutanağı PDF'i.
     */
    public static function csgbDilekcePdf(Teblig $teblig, ?User $aktor = null, ?Request $request = null): StreamedResponse
    {
        $teblig->loadMissing(['firma.igu', 'firma.isyeriHekimi', 'gonderen', 'loglar']);

        if (! $teblig->taslakMi()) {
            TebligServisi::logla($teblig, 'MINISTRY_ESCALATED', $aktor, [
                'teblig_no' => $teblig->teblig_no,
                'status_at_escalation' => $teblig->status,
                'content_hash' => $teblig->content_hash,
            ], $request);
            $teblig->load('loglar');
        }

        $firma = $teblig->firma;
        $hekimMi = $aktor?->hekimMi() ?? false;
        $prof = $hekimMi ? $firma?->isyeriHekimi : $firma?->igu;
        $bildirenAd = $prof?->ad_soyad ?: ($aktor?->name ?: ($teblig->gonderen?->name ?: 'İSG Profesyoneli'));
        $bildirenUnvan = $prof?->unvan ?: ($hekimMi ? 'İşyeri Hekimi' : 'İş Güvenliği Uzmanı');
        $bildirenBelgeNo = $prof?->sertifika_no ?: ($aktor?->sertifika_no ?? null);

        $html = view('pdf.teblig-csgb-dilekcesi', [
            'teblig' => $teblig,
            'firma' => $firma,
            'butunlukGecerli' => $teblig->butunlukDogrula(),
            'bildirenAd' => $bildirenAd,
            'bildirenUnvan' => $bildirenUnvan,
            'bildirenBelgeNo' => $bildirenBelgeNo,
        ])->render();

        $icerik = Pdf::loadHTML($html)
            ->setOptions([
                'defaultFont' => 'DejaVu Sans',
                'isHtml5ParserEnabled' => true,
            ])
            ->setPaper('a4', 'portrait')
            ->output();

        $dosyaAdi = strtolower($teblig->teblig_no ?: 'teblig-'.$teblig->id).'-csgb-m8-2-bildirim-dilekcesi.pdf';

        return response()->streamDownload(static function () use ($icerik): void {
            echo $icerik;
        }, $dosyaAdi, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
