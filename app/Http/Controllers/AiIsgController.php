<?php

namespace App\Http\Controllers;

use App\Filament\Pages\HizliSahaBulgusu;
use App\Filament\Pages\KurulToplantisi;
use App\Models\Firma;
use App\Models\User;
use App\Services\AiDofAnalizServisi;
use App\Services\AiKurulOzetiServisi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Gelişmiş AI İSG Otomasyon uçları — yalnızca yetkili Admin / İSG Uzmanı erişebilir.
 * İşveren (isyeri guard) ve İşyeri Hekimi için 403 Forbidden döner.
 */
class AiIsgController extends Controller
{
    public function dofAnaliz(Request $request, AiDofAnalizServisi $servis): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && ! $user->hekimMi() && HizliSahaBulgusu::canAccess(), 403);

        $veri = $request->validate([
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'saha_notu' => ['nullable', 'string', 'max:2000'],
            'baglam' => ['nullable', 'string', 'max:500'],
        ]);

        if (! $request->hasFile('foto') && blank($veri['saha_notu'] ?? null)) {
            return response()->json([
                'ok' => false,
                'message' => 'Analiz için en az bir fotoğraf veya kısa saha notu gereklidir.',
            ], 422);
        }

        $fotoTamYol = $request->hasFile('foto') ? $request->file('foto')->getRealPath() : null;

        return response()->json(
            $servis->analizEt($fotoTamYol ?: null, $veri['saha_notu'] ?? null, $veri['baglam'] ?? null),
        );
    }

    public function kurulOzeti(Request $request, AiKurulOzetiServisi $servis): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && ! $user->hekimMi() && KurulToplantisi::canAccess(), 403);

        $veri = $request->validate([
            'firma_id' => ['required', 'integer'],
            'yil' => ['nullable', 'integer', 'between:2020,2100'],
        ]);

        $firma = Firma::calismaPortfoyu($user)->find((int) $veri['firma_id']);
        abort_unless($firma instanceof Firma, 403, 'Bu işyeri için kurul özeti üretme yetkiniz yok.');

        $yil = (int) ($veri['yil'] ?? now()->year);

        return response()->json($servis->ozetUret($firma, $yil));
    }
}
