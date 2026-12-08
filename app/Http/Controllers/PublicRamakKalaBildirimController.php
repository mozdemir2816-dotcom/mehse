<?php

namespace App\Http\Controllers;

use App\Models\QrBildirimNoktasi;
use App\Models\SahaBulgusu;
use App\Models\User;
use App\Support\QrBildirimKoduUretici;
use App\Support\RamakKalaBildirimServisi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Giriş gerektirmeyen (public) QR Kodlu Ramak Kala ve Tehlikeli Durum Bildirim Denetleyicisi.
 *
 * - GET  /bildir/{token}  → Mobil uyumlu bildirim formu
 * - POST /bildir/{token}  → Rate-limit + honeypot korumalı kayıt + eşzamanlı DB/Mail/WhatsApp bildirimi
 * - GET  /mehse/qr-bildirim/{nokta}/svg|png → Yetkili uzman için indirilebilir QR görseli
 */
class PublicRamakKalaBildirimController extends Controller
{
    public function goster(string $token): View
    {
        $nokta = $this->aktifNoktaBul($token);

        return view('public.ramak-kala-bildir', [
            'nokta' => $nokta,
            'firma' => $nokta->firma,
        ]);
    }

    public function kaydet(string $token, Request $request): RedirectResponse
    {
        $nokta = $this->aktifNoktaBul($token);
        $firma = $nokta->firma;

        // Bot / spam koruması (görünmez honeypot alanı doldurulduysa sessizce yut)
        if (filled($request->input('website_url'))) {
            return redirect()
                ->route('qr.bildir.goster', ['token' => $nokta->token])
                ->with('basarili', 'Bildiriminiz alındı. Teşekkür ederiz.');
        }

        $veri = $request->validate([
            'bildirim_turu' => ['required', 'in:ramak_kala,tehlikeli_durum'],
            'aciklama' => ['required', 'string', 'min:10', 'max:2000'],
            'aciliyet' => ['nullable', 'in:dusuk,orta,yuksek,kritik'],
            'foto' => ['nullable', 'image', 'max:8192'],
            'anonim' => ['nullable', 'boolean'],
            'bildiren_ad' => ['nullable', 'string', 'max:120'],
            'bildiren_telefon' => ['nullable', 'string', 'max:40'],
        ], [
            'bildirim_turu.required' => 'Lütfen bildirim türünü (Ramak Kala veya Tehlikeli Durum) seçin.',
            'bildirim_turu.in' => 'Geçersiz bildirim türü seçildi.',
            'aciklama.required' => 'Lütfen gözlemlediğiniz durumu veya olayı açıklayın.',
            'aciklama.min' => 'Açıklama en az 10 karakter olmalıdır.',
            'foto.image' => 'Yüklenen dosya geçerli bir fotoğraf olmalıdır.',
            'foto.max' => 'Fotoğraf boyutu en fazla 8 MB olabilir.',
        ]);

        $fotolar = [];
        if ($request->hasFile('foto')) {
            $fotolar[] = $request->file('foto')->store('saha-bulgulari/qr', 'public');
        }

        $bildirimTuru = (string) $veri['bildirim_turu'];
        $anonim = (bool) ($veri['anonim'] ?? false);
        $bildirenAd = $anonim ? null : (trim((string) ($veri['bildiren_ad'] ?? '')) ?: null);
        $bildirenTel = $anonim ? null : (trim((string) ($veri['bildiren_telefon'] ?? '')) ?: null);

        $aciliyet = $veri['aciliyet'] ?? ($bildirimTuru === 'tehlikeli_durum' ? 'yuksek' : 'orta');
        [$olasilik, $siddet] = match ($aciliyet) {
            'kritik' => [5, 5],
            'yuksek' => [4, 4],
            'dusuk' => [2, 2],
            default => [3, 3],
        };

        $turOnEk = $bildirimTuru === 'ramak_kala' ? '[QR Ramak Kala]' : '[QR Tehlikeli Durum]';
        $kimlikNot = $anonim
            ? ' (Anonim bildirim)'
            : ($bildirenAd ? ' (Bildiren: '.$bildirenAd.($bildirenTel ? ' · '.$bildirenTel : '').')' : ' (Kimlik belirtilmedi)');

        $bulgu = SahaBulgusu::create([
            'firma_id' => $firma->id,
            'bolum' => $nokta->bolum,
            'gozlem_konumu' => $nokta->aciklama,
            'kategori' => $bildirimTuru === 'ramak_kala' ? 'Ramak Kala' : 'Tehlikeli Durum',
            'uygunsuzluk' => $turOnEk.' '.trim((string) $veri['aciklama']).$kimlikNot,
            'olasilik' => $olasilik,
            'siddet' => $siddet,
            'oncelik' => $aciliyet,
            'durum' => 'acik',
            'kaynak' => 'qr',
            'fotograflar' => $fotolar,
            'kaydeden' => $anonim ? 'QR Anonim Çalışan' : ($bildirenAd ?: 'QR Çalışan'),
        ]);

        $nokta->forceFill([
            'bildirim_sayisi' => $nokta->bildirim_sayisi + 1,
            'son_bildirim_at' => now(),
        ])->save();

        RamakKalaBildirimServisi::bildir($bulgu, $nokta, $bildirimTuru, $anonim, $bildirenAd);

        return redirect()
            ->route('qr.bildir.goster', ['token' => $nokta->token])
            ->with('basarili', 'Bildiriminiz işveren ve İSG uzmanına anında iletildi. Takip No: '.$bulgu->bulgu_no)
            ->with('takip_no', $bulgu->bulgu_no);
    }

    public function svgIndir(QrBildirimNoktasi $nokta): Response
    {
        $this->yetkiKontrol($nokta);

        $svg = QrBildirimKoduUretici::svg($nokta->bildirimUrl());
        $dosya = 'qr-bildir-'.Str::slug(($nokta->firma?->unvan ?: 'firma').'-'.$nokta->bolum).'.svg';

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$dosya.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function pngIndir(QrBildirimNoktasi $nokta): Response
    {
        $this->yetkiKontrol($nokta);

        $png = QrBildirimKoduUretici::png($nokta->bildirimUrl());
        $dosya = 'qr-bildir-'.Str::slug(($nokta->firma?->unvan ?: 'firma').'-'.$nokta->bolum).'.png';

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'attachment; filename="'.$dosya.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function aktifNoktaBul(string $token): QrBildirimNoktasi
    {
        $nokta = QrBildirimNoktasi::query()
            ->where('token', $token)
            ->where('aktif', true)
            ->with(['firma' => fn ($q) => $q->withoutGlobalScopes()])
            ->first();

        abort_unless($nokta && $nokta->firma && $nokta->firma->aktif, 404);

        return $nokta;
    }

    private function yetkiKontrol(QrBildirimNoktasi $nokta): void
    {
        $user = auth('web')->user();
        abort_unless($user instanceof User && $user->aktif, 403);

        $yetkili = DB::table('firmalar')
            ->where('id', $nokta->firma_id)
            ->where('user_id', $user->id)
            ->exists()
            || DB::table('kullanici_firmalar')
                ->where('user_id', $user->id)
                ->where('firma_id', $nokta->firma_id)
                ->exists();

        abort_unless($yetkili, 403);
    }
}
