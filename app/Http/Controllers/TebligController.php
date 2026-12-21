<?php

namespace App\Http\Controllers;

use App\Models\IsyeriHesabi;
use App\Models\Teblig;
use App\Models\TebligEki;
use App\Models\User;
use App\Policies\TebligPolicy;
use App\Support\TebligBelgesiUretici;
use App\Support\TebligServisi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * İşveren Tebliğ & Tebellüğ HTTP Denetleyicisi (IDOR Korumalı).
 *
 * Tüm uç noktalarda TebligPolicy üzerinden çok kiracılı sahiplik/atama doğrulaması yapar;
 * yetkisiz işveren veya atanmamış İSG uzmanına HTTP 403 döner.
 */
class TebligController extends Controller
{
    public function __construct(private readonly TebligPolicy $policy) {}

    public function goruntule(Request $request, Teblig $teblig): JsonResponse
    {
        $aktor = $this->aktifAktor($teblig, 'view', $request);
        abort_unless($aktor && $this->policy->view($aktor, $teblig), 403);

        if ($aktor instanceof IsyeriHesabi) {
            $teblig = TebligServisi::goruntule($teblig, $aktor, $request);
        }

        $teblig->load(['ekler', 'loglar']);

        return response()->json([
            'id' => $teblig->id,
            'teblig_no' => $teblig->teblig_no,
            'company_id' => $teblig->company_id,
            'category' => $teblig->category,
            'title' => $teblig->title,
            'content' => $teblig->content,
            'content_hash' => $teblig->content_hash,
            'status' => $teblig->status,
            'sent_at_utc' => $teblig->sent_at?->copy()->utc()->toIso8601String(),
            'sent_at_trt' => Teblig::trTarihSaat($teblig->sent_at),
            'acknowledged_at_utc' => $teblig->acknowledged_at?->copy()->utc()->toIso8601String(),
            'acknowledged_at_trt' => Teblig::trTarihSaat($teblig->acknowledged_at),
            'integrity_ok' => $teblig->butunlukDogrula(),
        ]);
    }

    public function gonder(Request $request, Teblig $teblig): JsonResponse
    {
        $aktor = auth('web')->user();
        abort_unless($aktor instanceof User && $this->policy->send($aktor, $teblig), 403);

        try {
            $teblig = TebligServisi::gonder($teblig, $aktor, $request);
        } catch (LogicException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'id' => $teblig->id,
            'teblig_no' => $teblig->teblig_no,
            'status' => $teblig->status,
            'content_hash' => $teblig->content_hash,
            'sent_at_utc' => $teblig->sent_at?->copy()->utc()->toIso8601String(),
        ]);
    }

    public function tebellugEt(Request $request, Teblig $teblig): JsonResponse
    {
        $aktor = auth('isyeri')->user();
        abort_unless($aktor instanceof IsyeriHesabi && $this->policy->acknowledge($aktor, $teblig), 403);

        $veri = $request->validate([
            'onaylayan_ad' => ['required', 'string', 'min:3', 'max:190'],
            'onay_kutusu' => ['required', 'accepted'],
            'otp_kodu' => ['nullable', 'string', 'max:10'],
        ]);

        try {
            $teblig = TebligServisi::tebellugEt(
                $teblig,
                $aktor,
                (string) $veri['onaylayan_ad'],
                (bool) $veri['onay_kutusu'],
                $veri['otp_kodu'] ?? null,
                $request,
            );
        } catch (LogicException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'id' => $teblig->id,
            'teblig_no' => $teblig->teblig_no,
            'status' => $teblig->status,
            'acknowledged_at_utc' => $teblig->acknowledged_at?->copy()->utc()->toIso8601String(),
            'acknowledged_at_trt' => Teblig::trTarihSaat($teblig->acknowledged_at),
            'content_hash' => $teblig->content_hash,
        ]);
    }

    public function pdf(Request $request, Teblig $teblig): Response
    {
        $aktor = $this->aktifAktor($teblig, 'downloadPdf', $request);
        abort_unless($aktor && $this->policy->downloadPdf($aktor, $teblig), 403);

        return TebligBelgesiUretici::pdf($teblig, $aktor, $request);
    }

    public function ekIndir(TebligEki $ek): Response
    {
        $teblig = $ek->teblig;
        abort_unless($teblig, 404);

        $aktor = $this->aktifAktor($teblig, 'downloadAttachment', request());
        abort_unless($aktor && $this->policy->downloadAttachment($aktor, $teblig), 403);
        abort_unless(Storage::disk('local')->exists($ek->file_path), 404);

        return Storage::disk('local')->download(
            $ek->file_path,
            $ek->file_name,
            ['X-Content-Type-Options' => 'nosniff'],
        );
    }

    private function aktifAktor(?Teblig $teblig = null, string $eylem = 'view', ?Request $request = null): User|IsyeriHesabi|null
    {
        $isyeri = auth('isyeri')->user();
        $web = auth('web')->user();

        $isyeriUygun = $isyeri instanceof IsyeriHesabi && (! $teblig || $this->policy->{$eylem}($isyeri, $teblig));
        $webUygun = $web instanceof User && (! $teblig || $this->policy->{$eylem}($web, $teblig));

        if ($isyeriUygun && $webUygun) {
            $refererYol = (string) parse_url((string) $request?->headers->get('referer', ''), PHP_URL_PATH);

            return str_starts_with($refererYol, '/isyeri') ? $isyeri : $web;
        }

        if ($webUygun) {
            return $web;
        }

        if ($isyeriUygun) {
            return $isyeri;
        }

        if ($isyeri instanceof IsyeriHesabi) {
            return $isyeri;
        }

        return $web instanceof User ? $web : null;
    }
}
