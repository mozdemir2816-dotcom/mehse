<?php

namespace App\Http\Controllers;

use App\Models\Firma;
use App\Support\FirmaRiskBildirimQrUretici;
use Illuminate\Http\RedirectResponse;

/**
 * Eski basılı QR posterleri için geriye uyumlu yönlendirici (/risk-bildir/{firma}/{imza} → /bildir/{token}).
 *
 * 15.12.2026: Paralel eski risk bildirim formu kaldırıldı; geçerli imzalı eski QR kodlar
 * otomatik olarak tek standart QR Ramak Kala bildirim formuna (/bildir/{token}) 301 yönlenir.
 */
class QrRiskBildirimController extends Controller
{
    public function goster(int $firmaId, string $imza): RedirectResponse
    {
        $firma = Firma::withoutGlobalScope('gorunurluk')->where('aktif', true)->findOrFail($firmaId);
        abort_unless(FirmaRiskBildirimQrUretici::imzaGecerliMi($firma, $imza), 403);

        $nokta = FirmaRiskBildirimQrUretici::varsayilanNokta($firma);

        return redirect()->route('qr.bildir.goster', ['token' => $nokta->token], 301);
    }
}
