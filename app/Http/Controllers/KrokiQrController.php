<?php

namespace App\Http\Controllers;

use App\Models\AcilDurumKrokisi;
use App\Support\AcilDurumBelgeVerisi;
use App\Support\AcilEkipDurumu;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/**
 * Canlı Mobil Tahliye Planı QR Görüntüleyici (TS ISO 23601 + ADHY m.12/3).
 *
 * Duvara asılan kroki üzerindeki QR kod okutulduğunda giriş gerektirmeden açılır;
 * firmanın güncel Acil Durum Ekiplerini, toplanma alanını, tıklanabilir acil telefonları,
 * tahliye adımlarını ve kroki görselini canlı veritabanından gösterir.
 */
class KrokiQrController extends Controller
{
    public function goster(int $kroki, string $imza): Response
    {
        $kayit = AcilDurumKrokisi::query()
            ->with(['firma' => fn ($q) => $q->withoutGlobalScopes()->with(['acilDurumPlani', 'igu'])])
            ->find($kroki);

        if (! $kayit || ! $kayit->qrImzaGecerliMi($imza) || ! $kayit->firma || ! $kayit->firma->aktif) {
            abort(404);
        }

        $firma = $kayit->firma;
        $plan = $firma->acilDurumPlani;
        $planVeri = $plan ? AcilDurumBelgeVerisi::hazirla($plan) : [];

        $ekipler = AcilEkipDurumu::ekipler($firma)
            ->filter(fn ($e) => $e->uyeler->isNotEmpty())
            ->map(function ($e) {
                $asil = $e->uyeler->where('uyelik', '!=', 'yedek');
                $lider = $e->uyeler->firstWhere('lider', true) ?? $asil->first() ?? $e->uyeler->first();

                return [
                    'ad' => $e->ad ?: ($e->turBilgisi()['ad'] ?? 'Ekip'),
                    'tur' => (string) $e->tur,
                    'lider' => (string) ($lider->ad_soyad ?? ''),
                    'uyeler' => $asil->reject(fn ($u) => $u->is($lider))->pluck('ad_soyad')->values()->all(),
                    'telefon' => trim((string) ($lider->telefon ?? '')),
                ];
            })->values()->all();

        $telefonlar = [
            ['ad' => 'Tek Acil Çağrı Merkezi (İtfaiye / Ambulans / Polis / AFAD)', 'tel' => '112', 'oncelikli' => true],
        ];
        if (filled($planVeri['koordinator']['ad'] ?? null) && filled($planVeri['koordinator']['tel'] ?? null)) {
            $telefonlar[] = [
                'ad' => 'Acil Durum Koordinatörü ('.$planVeri['koordinator']['ad'].')',
                'tel' => trim((string) $planVeri['koordinator']['tel']),
                'oncelikli' => true,
            ];
        }
        foreach ($planVeri['dis_iletisim'] ?? [] as $s) {
            $tel = trim((string) ($s['tel'] ?? ''));
            if ($tel !== '' && $tel !== '112') {
                $telefonlar[] = ['ad' => (string) ($s['birim'] ?? 'Acil İletişim'), 'tel' => $tel, 'oncelikli' => false];
            }
        }
        if (count($telefonlar) === 1) {
            $telefonlar[] = ['ad' => 'Doğalgaz Acil', 'tel' => '187', 'oncelikli' => false];
            $telefonlar[] = ['ad' => 'Elektrik Arıza', 'tel' => '186', 'oncelikli' => false];
            $telefonlar[] = ['ad' => 'Ulusal Zehir Danışma (UZEM)', 'tel' => '114', 'oncelikli' => false];
        }

        $gorselUrl = $kayit->gorsel_yolu && Storage::disk('public')->exists($kayit->gorsel_yolu)
            ? Storage::disk('public')->url($kayit->gorsel_yolu)
            : null;

        return response()->view('kroki-qr', [
            'kroki' => $kayit,
            'firma' => $firma,
            'plan' => $plan,
            'toplanmaYeri' => $plan?->toplanma_yeri ?: ($kayit->antet['notlar'] ?? null),
            'kat' => $kayit->antet['kat'] ?? ($plan?->uygulama['kroki_kat'] ?? null),
            'ekipler' => $ekipler,
            'telefonlar' => $telefonlar,
            'lejant' => $kayit->lejant(),
            'gorselUrl' => $gorselUrl,
        ]);
    }
}
