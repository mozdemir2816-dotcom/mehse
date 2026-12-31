<?php

namespace App\Http\Controllers;

use App\Models\IsEkipmani;
use App\Models\IsyeriHesabi;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ekipman Mobil Hızlı QR Kartı (/ekipman-qr/{token}) & A7 Etiket Yazdırma.
 *
 * Güvenlik & KVKK: Herkese açık token sayfasında kesinlikle kişisel veri, T.C.,
 * telefon, e-posta veya fiyat bilgisi gösterilmez — yalnızca ekipman adı, seri no,
 * firma adı, konum, periyodik kontrol sonucu/tarihi ve son bakım özeti yer alır.
 */
class EkipmanQrKartController extends Controller
{
    public function goster(string $token): Response
    {
        $ekipman = IsEkipmani::query()
            ->where('qr_anahtar', $token)
            ->where('aktif', true)
            ->with([
                'firma' => fn ($q) => $q->withoutGlobalScope('gorunurluk')->select(['id', 'unvan', 'aktif']),
                'bakimlar' => fn ($q) => $q->select(['id', 'is_ekipmani_id', 'tur', 'durum', 'baslik', 'aciklama', 'kapanis_notu', 'acilis_zamani', 'kapanis_zamani'])->limit(1),
            ])
            ->first();

        if (! $ekipman || ! $ekipman->firma || ! $ekipman->firma->aktif) {
            abort(404);
        }

        $kalanGun = $ekipman->sonraki_vize_tarihi
            ? (int) Carbon::today()->diffInDays($ekipman->sonraki_vize_tarihi->copy()->startOfDay(), false)
            : null;

        $sonucKodu = match ($ekipman->sonuc) {
            'uygun' => 'uygun',
            'uygun_degil' => 'uygun_degil',
            default => 'bekliyor',
        };

        $sonBakim = $ekipman->bakimlar->first();
        $sonBakimNotu = $sonBakim
            ? trim((string) ($sonBakim->kapanis_notu ?: $sonBakim->aciklama ?: $sonBakim->baslik))
            : null;

        return response()->view('ekipman-qr.kart', [
            'ekipmanAdi' => (string) $ekipman->ekipman_adi,
            'seriNo' => $ekipman->seri_no ? (string) $ekipman->seri_no : null,
            'kategoriAdi' => $ekipman->kategoriAdi(),
            'firmaAdi' => (string) $ekipman->firma->unvan,
            'konum' => $ekipman->konum ? (string) $ekipman->konum : null,
            'sonucKodu' => $sonucKodu,
            'sonucEtiketi' => match ($sonucKodu) {
                'uygun' => 'Uygun',
                'uygun_degil' => 'Uygun Değil — Kullanım Dışı',
                default => 'Kontrol Bekliyor',
            },
            'sonKontrolTarihi' => $ekipman->son_muayene_tarihi,
            'sonrakiKontrolTarihi' => $ekipman->sonraki_vize_tarihi,
            'kalanGun' => $kalanGun,
            'sonBakimNotu' => $sonBakimNotu ?: null,
            'sonBakimTarihi' => $sonBakim?->kapanis_zamani ?? $sonBakim?->acilis_zamani,
        ]);
    }

    public function etiket(Request $request, int $ekipman): Response
    {
        $kayit = IsEkipmani::query()
            ->with(['firma' => fn ($q) => $q->withoutGlobalScope('gorunurluk')->select(['id', 'unvan', 'user_id', 'aktif'])])
            ->findOrFail($ekipman);

        $web = auth('web')->user();
        $isyeri = auth('isyeri')->user();

        $yetkili = ($web instanceof User && $web->aktif && ! $web->hekimMi()
                && ($web->sahipMi() || in_array((int) $kayit->firma_id, $web->calismaFirmaIdleri(), true)))
            || ($isyeri instanceof IsyeriHesabi && $isyeri->aktif && (int) $isyeri->firma_id === (int) $kayit->firma_id);

        abort_unless($yetkili, 403);

        return response()->view('ekipman-qr.etiket', [
            'ekipman' => $kayit,
            'qrDataUri' => $kayit->qrKartDataUri(),
            'qrUrl' => $kayit->qrKartAdresi(),
        ]);
    }
}
