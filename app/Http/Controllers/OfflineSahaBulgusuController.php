<?php

namespace App\Http\Controllers;

use App\Filament\Pages\HizliSahaBulgusu;
use App\Models\Firma;
use App\Models\SahaBulgusu;
use App\Models\User;
use App\Support\GuvenliFoto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Çevrimdışı (IndexedDB — mehse_offline_dof) kuyruğunda bekleyen Hızlı Saha Bulgusu
 * taslaklarını güvenli şekilde kaydeder. Yalnızca admin / İSG uzmanı ve kendi çalışma
 * portföyündeki firmalar için erişilebilir (KVKK + çoklu-kiracı izolasyonu).
 */
class OfflineSahaBulgusuController extends Controller
{
    public function kaydet(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && HizliSahaBulgusu::canAccess(), 403);

        $maxFoto = (int) config('isg.saha_bulgu.max_foto', 5);

        $veri = $request->validate([
            'firma_id' => ['required', 'integer'],
            'uygunsuzluk' => ['required', 'string', 'min:5', 'max:5000'],
            'bolum' => ['nullable', 'string', 'max:255'],
            'gozlem_konumu' => ['nullable', 'string', 'max:255'],
            'enlem' => ['nullable', 'numeric', 'between:-90,90'],
            'boylam' => ['nullable', 'numeric', 'between:-180,180'],
            'olasilik' => ['nullable', 'integer', 'between:1,5'],
            'siddet' => ['nullable', 'integer', 'between:1,5'],
            'oncelik' => ['nullable', Rule::in(array_keys(SahaBulgusu::ONCELIKLER))],
            'aksiyon' => ['nullable', 'string', 'max:5000'],
            'sorumlu' => ['nullable', 'string', 'max:255'],
            'termin' => ['nullable', 'date'],
            'olusturma_zamani' => ['nullable', 'string', 'max:64'],
            'fotograflar' => ['nullable', 'array', 'max:'.$maxFoto],
            'fotograflar.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], [], [
            'firma_id' => 'işyeri',
            'uygunsuzluk' => 'uygunsuzluk tanımı',
            'fotograflar.*' => 'bulgu fotoğrafı',
        ]);

        $firmaId = (int) $veri['firma_id'];
        $yetkiliFirmalar = Firma::calismaPortfoyu($user)->secenekler()->all();
        abort_unless(array_key_exists($firmaId, $yetkiliFirmalar), 403, 'Bu işyeri için bulgu kaydetme yetkiniz yok.');

        $fotoYollari = [];
        foreach ($request->file('fotograflar', []) as $dosya) {
            $yol = GuvenliFoto::yukle($dosya, 'saha-bulgu-foto', 'public');
            if ($yol !== null) {
                $fotoYollari[] = $yol;
            }
        }

        $bulgu = SahaBulgusu::create([
            'firma_id' => $firmaId,
            'kaynak' => 'cevrimdisi',
            'bolum' => filled($veri['bolum'] ?? null) ? trim((string) $veri['bolum']) : null,
            'gozlem_konumu' => filled($veri['gozlem_konumu'] ?? null) ? trim((string) $veri['gozlem_konumu']) : null,
            'enlem' => isset($veri['enlem']) ? round((float) $veri['enlem'], 7) : null,
            'boylam' => isset($veri['boylam']) ? round((float) $veri['boylam'], 7) : null,
            'uygunsuzluk' => trim((string) $veri['uygunsuzluk']),
            'olasilik' => (int) ($veri['olasilik'] ?? 3),
            'siddet' => (int) ($veri['siddet'] ?? 3),
            'oncelik' => filled($veri['oncelik'] ?? null) ? $veri['oncelik'] : null,
            'aksiyon' => filled($veri['aksiyon'] ?? null) ? trim((string) $veri['aksiyon']) : null,
            'sorumlu' => filled($veri['sorumlu'] ?? null) ? trim((string) $veri['sorumlu']) : null,
            'termin' => filled($veri['termin'] ?? null) ? $veri['termin'] : null,
            'fotograflar' => $fotoYollari,
            'kaydeden' => $user->name,
        ]);

        return response()->json([
            'ok' => true,
            'id' => $bulgu->id,
            'bulgu_no' => $bulgu->bulgu_no,
            'skor' => $bulgu->skor(),
            'oncelik' => $bulgu->oncelikEtiketi(),
            'foto_sayisi' => count($fotoYollari),
        ], 201);
    }
}
