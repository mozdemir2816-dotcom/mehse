<?php

namespace App\Http\Controllers;

use App\Models\AcilDurumPlani;
use App\Models\DofRaporu;
use App\Models\RiskDegerlendirmesi;
use App\Models\SahaDenetimi;
use App\Models\TabelaTasarimi;
use App\Models\TespitOneriDefteri;
use App\Support\AcilDurumPlaniUretici;
use App\Support\DofRaporuUretici;
use App\Support\HastaneRiskPdfUretici;
use App\Support\RiskDegerlendirmesiUretici;
use App\Support\IsverenWhatsApp;
use App\Support\SahaDenetimiUretici;
use App\Support\TespitOneriDefteriUretici;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * İşverene WhatsApp ile gönderilen rapor PDF'i (02.11.2026). Oturum gerektirmez; yalnız
 * IsverenWhatsApp::pdfBaglantisi() ile üretilmiş, süresi dolmamış imzalı bağlantıyla açılır
 * ("signed" ara katmanı). Bağlantı tek bir raporu gösterir.
 */
class PaylasimPdfController extends Controller
{
    public function __invoke(string $tur, int $id): Response
    {
        abort_unless(isset(IsverenWhatsApp::TURLER[$tur]), 404);

        [$firma, $yanit] = match ($tur) {
            'dof' => (function () use ($id): array {
                $r = DofRaporu::with('firma')->findOrFail($id);

                return [$r->firma, DofRaporuUretici::pdf($r)];
            })(),
            'saha-denetimi' => (function () use ($id): array {
                $r = SahaDenetimi::with('firma')->where('durum', 'tamamlandi')->findOrFail($id);

                return [$r->firma, SahaDenetimiUretici::pdf($r)];
            })(),
            'tespit-defteri' => (function () use ($id): array {
                $r = TespitOneriDefteri::with('firma')->findOrFail($id);

                return [$r->firma, TespitOneriDefteriUretici::pdf($r)];
            })(),
            'risk' => (function () use ($id): array {
                $r = RiskDegerlendirmesi::with('firma')->findOrFail($id);

                return [$r->firma, $this->risk($r)];
            })(),
            'adep' => (function () use ($id): array {
                $r = AcilDurumPlani::with('firma')->findOrFail($id);

                return [$r->firma, AcilDurumPlaniUretici::pdf($r)];
            })(),
            'tabela' => (function () use ($id): array {
                $r = TabelaTasarimi::with('firma')->findOrFail($id);

                return [$r->firma, \App\Support\TabelaPdfUretici::pdf($r)];
            })(),
            'uzman-raporu' => (function () use ($id): array {
                $f = \App\Models\Firma::withoutGlobalScope('gorunurluk')->findOrFail($id);

                return [$f, \App\Support\UzmanRaporu::pdf($f)];
            })(),
            'firma-karnesi' => (function () use ($id): array {
                $f = \App\Models\Firma::withoutGlobalScope('gorunurluk')->findOrFail($id);

                return [$f, \App\Support\IsverenFirmaKarnesiUretici::pdf($f)];
            })(),
        };

        // [H3] İmzalı bağlantıdan her PDF indirmesini KVKK Erişim Defterine gerçek IP & User-Agent ile kaydet.
        \App\Models\ErisimKaydi::kaydet(
            'paylasim_pdf',
            $firma,
            strtoupper($tur).' #'.$id,
            'UA: '.mb_substr((string) request()?->userAgent(), 0, 200),
        );

        return $yanit;
    }

    /** Büyük raporda arka planda hazırlanmış (önbellekteki) imzalı PDF varsa o verilir, yoksa anında üretilir. */
    private function risk(RiskDegerlendirmesi $rd): Response
    {
        if ($rd->hastaneMi()) {
            return HastaneRiskPdfUretici::pdf($rd);
        }

        if ($rd->pdfHazirMi(true)) {
            return response()->download(Storage::disk('local')->path($rd->pdfDosyasi(true)),
                'risk-degerlendirmesi-'.Str::slug($rd->firma_unvan ?: 'firma').'.pdf');
        }

        @set_time_limit(app()->runningInConsole() ? 0 : 180);

        return RiskDegerlendirmesiUretici::pdf($rd);
    }
}
