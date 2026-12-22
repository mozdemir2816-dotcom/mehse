<?php

namespace App\Http\Controllers;

use App\Models\IsyeriHesabi;
use App\Models\SahaBulgusu;
use App\Models\User;
use App\Support\DofOnayServisi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Çift Taraflı DÖF Kapatma Onay Akışı HTTP Uç Noktaları.
 *
 * - GET  /mehse/dof-kanit/{bulgu}          → Gizli depolamadaki kanıt fotoğrafını yetki denetimiyle sunar.
 * - POST /mehse/dof/{bulgu}/kanit-gonder   → SADECE İşveren (role:isveren).
 * - POST /mehse/dof/{bulgu}/kapat          → SADECE İSG Uzmanı / Admin (role:admin,uzman → İşveren 403).
 * - POST /mehse/dof/{bulgu}/reddet         → SADECE İSG Uzmanı / Admin (role:admin,uzman → İşveren 403).
 */
class DofOnayController extends Controller
{
    public function kanitGoster(SahaBulgusu $bulgu): BinaryFileResponse
    {
        $web = auth('web')->user();
        $isyeri = auth('isyeri')->user();

        $yetkili = ($web instanceof User && DofOnayServisi::uzmanYetkiliMi($web, (int) $bulgu->firma_id))
            || ($isyeri instanceof IsyeriHesabi && $isyeri->aktif && (int) $isyeri->firma_id === (int) $bulgu->firma_id);

        abort_unless($yetkili, 403, 'Bu düzeltme kanıtı fotoğrafını görüntüleme yetkiniz yok.');

        $yol = $bulgu->employer_proof_photo_path ?: $bulgu->kapanis_kaniti_dosya ?: $bulgu->isveren_kapanis_dosya;
        abort_if(blank($yol), 404, 'Kanıt fotoğrafı bulunamadı.');

        if (Storage::disk(DofOnayServisi::OZEL_DISK)->exists($yol)) {
            $tamYol = Storage::disk(DofOnayServisi::OZEL_DISK)->path($yol);

            return response()->file($tamYol, [
                'Cache-Control' => 'private, no-store, max-age=0',
            ]);
        }

        if (Storage::disk('public')->exists($yol)) {
            $tamYol = Storage::disk('public')->path($yol);

            return response()->file($tamYol, [
                'Cache-Control' => 'private, no-store, max-age=0',
            ]);
        }

        abort(404, 'Kanıt dosyası sunucuda bulunamadı.');
    }

    public function kanitGonder(SahaBulgusu $bulgu, Request $request): JsonResponse
    {
        $hesap = auth('isyeri')->user();
        abort_unless($hesap instanceof IsyeriHesabi && $hesap->aktif, 403);

        $veri = $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'employer_note' => ['required', 'string', 'min:5', 'max:2000'],
        ], [
            'photo.required' => 'Düzeltme kanıtı fotoğrafı zorunludur.',
            'photo.mimes' => 'Yalnızca JPG, PNG veya WEBP formatında fotoğraf yüklenebilir.',
            'photo.max' => 'Fotoğraf boyutu en fazla 5 MB olabilir.',
            'employer_note.required' => 'Yapılan düzeltme açıklaması zorunludur.',
            'employer_note.min' => 'Açıklama en az 5 karakter olmalıdır.',
        ]);

        $guncel = DofOnayServisi::isverenKanitGonder(
            $bulgu,
            $hesap,
            $request->file('photo'),
            (string) $veri['employer_note'],
        );

        return response()->json([
            'ok' => true,
            'id' => $guncel->id,
            'status' => $guncel->durum,
            'submitted_for_approval_at' => $guncel->submitted_for_approval_at?->toIso8601String(),
        ]);
    }

    public function onaylaVeKapat(SahaBulgusu $bulgu, Request $request): JsonResponse
    {
        $uzman = auth('web')->user();
        abort_unless($uzman instanceof User && $uzman->aktif, 403);
        // Yetki kontrolü durum (status) kontrolünden önce yapılır (başka firmanın DÖF durumunu sızdırmamak için).
        abort_unless(DofOnayServisi::uzmanYetkiliMi($uzman, (int) $bulgu->firma_id), 403, 'Bu firmanın DÖF kaydını onaylama yetkiniz bulunmamaktadır.');

        $veri = $request->validate([
            'kapanis_notu' => ['nullable', 'string', 'max:2000'],
            'kontrol_hiyerarsisi' => ['nullable', 'string', 'in:eliminasyon,ikame,muhendislik,idari,kkd'],
            'hedef_olasilik' => ['nullable', 'integer', 'between:1,5'],
            'hedef_siddet' => ['nullable', 'integer', 'between:1,5'],
            'etkinlik_puani' => ['nullable', 'integer', 'between:1,5'],
        ]);

        // [O2 · 10.12.2026] Bu uç işverenin gönderdiği kanıtı onaylar; yalnız Onay Bekliyor kayıtlarda çalışır.
        // (Uzmanın kendi fotoğrafıyla doğrudan kapatması Hızlı Saha ekranından yapılır.)
        abort_unless($bulgu->onayBekliyorMu(), 422, 'Yalnızca İSG Uzmanı onayı bekleyen (Onay Bekliyor) DÖF kayıtları bu uçtan onaylanabilir.');

        $guncel = DofOnayServisi::uzmanOnaylaVeKapat($bulgu, $uzman, $veri);

        return response()->json([
            'ok' => true,
            'id' => $guncel->id,
            'status' => $guncel->durum,
            'closed_at' => $guncel->closed_at?->toIso8601String(),
            'closed_by' => $guncel->closed_by,
        ]);
    }

    public function reddet(SahaBulgusu $bulgu, Request $request): JsonResponse
    {
        $uzman = auth('web')->user();
        abort_unless($uzman instanceof User && $uzman->aktif, 403);
        // Yetki kontrolü durum (status) kontrolünden önce yapılır (başka firmanın DÖF durumunu sızdırmamak için).
        abort_unless(DofOnayServisi::uzmanYetkiliMi($uzman, (int) $bulgu->firma_id), 403, 'Bu firmanın DÖF kaydını reddetme yetkiniz bulunmamaktadır.');

        $veri = $request->validate([
            'rejection_reason' => ['required', 'string', 'min:3', 'max:2000'],
        ], [
            'rejection_reason.required' => 'Ret gerekçesi zorunludur.',
            'rejection_reason.min' => 'Ret gerekçesi en az 3 karakter olmalıdır.',
        ]);

        abort_unless($bulgu->onayBekliyorMu(), 422, 'Yalnızca İSG Uzmanı onayı bekleyen (Onay Bekliyor) DÖF kayıtları reddedilebilir.');

        $guncel = DofOnayServisi::uzmanReddet($bulgu, $uzman, (string) $veri['rejection_reason']);

        return response()->json([
            'ok' => true,
            'id' => $guncel->id,
            'status' => $guncel->durum,
            'rejection_reason' => $guncel->rejection_reason,
        ]);
    }
}
