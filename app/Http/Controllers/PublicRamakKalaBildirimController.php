<?php

namespace App\Http\Controllers;

use App\Filament\Pages\DofOlustur;
use App\Models\QrBildirimNoktasi;
use App\Models\RamakKalaBildirimi;
use App\Models\SahaBulgusu;
use App\Models\User;
use App\Support\GercekIp;
use App\Support\QrBildirimKoduUretici;
use App\Support\RamakKalaBildirimServisi;
use App\Support\RamakKalaDofDonusturucu;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;
use LogicException;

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
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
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
            // [O3] EXIF/GPS silinerek yeniden kodlanır (anonim bildirimin konumu ele vermesin).
            if ($yol = \App\Support\GuvenliFoto::konumsuzYukle($request->file('foto'), 'saha-bulgulari/qr')) {
                $fotolar[] = $yol;
            }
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

        // Ayrı Ramak Kala / Tehlikeli Durum arşiv kaydı (Resmi DÖF'e dönüştürme izlenebilirliği için)
        $rk = null;
        if (Schema::hasTable('ramak_kala_bildirimleri')) {
            $rk = RamakKalaBildirimi::create([
                'company_id' => $firma->id,
                'qr_noktasi_id' => $nokta->id,
                'bolum' => $nokta->bolum,
                'konum' => $nokta->aciklama,
                'bildirim_turu' => $bildirimTuru,
                'aciliyet' => $aciliyet,
                'aciklama' => trim((string) $veri['aciklama']),
                'foto_yolu' => $fotolar[0] ?? null,
                'anonim' => $anonim,
                'bildiren_ad' => $bildirenAd,
                'bildiren_telefon' => $bildirenTel,
                'ip_adresi' => $anonim ? null : GercekIp::al($request),
                'status' => RamakKalaBildirimi::STATUS_NEW,
                'saha_bulgusu_id' => $bulgu->id,
            ]);

            if (Schema::hasColumn('saha_bulgulari', 'source_near_miss_id')) {
                $bulgu->forceFill(['source_near_miss_id' => $rk->id])->saveQuietly();
            }
        }

        $nokta->forceFill([
            'bildirim_sayisi' => $nokta->bildirim_sayisi + 1,
            'son_bildirim_at' => now(),
        ])->save();

        RamakKalaBildirimServisi::bildir($bulgu, $nokta, $bildirimTuru, $anonim, $bildirenAd);

        $takipNo = $rk?->takip_no ?: $bulgu->bulgu_no;

        return redirect()
            ->route('qr.bildir.goster', ['token' => $nokta->token])
            ->with('basarili', 'Bildiriminiz işveren ve İSG uzmanına anında iletildi. Takip No: '.$takipNo)
            ->with('takip_no', $takipNo)
            ->with('takip_url', route('qr.bildir.takip', ['takipNo' => $takipNo]));
    }

    /** Çalışan için giriş gerektirmeyen salt okunur bildirim durum takip ekranı (kimlik/IP gizli). */
    public function takip(string $takipNo): View
    {
        $kod = strtoupper(trim($takipNo));
        $rk = Schema::hasTable('ramak_kala_bildirimleri')
            ? RamakKalaBildirimi::query()
                ->with([
                    'firma' => fn ($q) => $q->withoutGlobalScope('gorunurluk'),
                    'dof',
                    'sahaBulgusu',
                ])
                ->where('takip_no', $kod)
                ->first()
            : null;

        if ($rk) {
            $dof = $rk->dof;
            $bulgu = $rk->sahaBulgusu;
            $hamDurum = $bulgu?->durum;
            $dofDurum = ($dof || $bulgu) ? match ($hamDurum) {
                'kapandi', 'CLOSED', 'tamamlandi' => 'Kapatıldı',
                'PENDING_APPROVAL', 'onay_bekliyor' => 'Uzman Onayı Bekliyor',
                'REJECTED', 'reddedildi' => 'Tekrar Düzeltme İstendi',
                default => 'Açık / İşlemde',
            } : null;

            return view('public.ramak-kala-takip', [
                'takipNo' => $rk->takip_no,
                'firmaUnvan' => $rk->firma?->unvan ?: 'İşyeri',
                'bolum' => $rk->bolum ?: 'Genel',
                'turEtiketi' => $rk->bildirim_turu === 'ramak_kala' || $rk->bildirim_turu === 'RAMAK_KALA' ? 'Ramak Kala' : 'Tehlikeli Durum',
                'tarih' => $rk->created_at?->timezone('Europe/Istanbul')->format('d.m.Y H:i') ?: '—',
                'durumKodu' => (string) $rk->status,
                'durumEtiketi' => RamakKalaBildirimi::DURUMLAR[$rk->status] ?? 'İnceleniyor',
                'dofNo' => $dof?->belge_no ?: $bulgu?->bulgu_no,
                'dofDurum' => $dofDurum,
            ]);
        }

        $bulgu = SahaBulgusu::query()->with('firma')->where('bulgu_no', $kod)->where('kaynak', 'qr')->first();
        abort_if(! $bulgu, 404);

        return view('public.ramak-kala-takip', [
            'takipNo' => $bulgu->bulgu_no,
            'firmaUnvan' => $bulgu->firma?->unvan ?: 'İşyeri',
            'bolum' => $bulgu->bolum ?: 'Genel',
            'turEtiketi' => $bulgu->kategori ?: 'QR Bildirimi',
            'tarih' => $bulgu->created_at?->timezone('Europe/Istanbul')->format('d.m.Y H:i') ?: '—',
            'durumKodu' => $bulgu->durum === 'kapandi' ? 'CLOSED' : 'IN_REVIEW',
            'durumEtiketi' => $bulgu->durum === 'kapandi' ? 'Kapatıldı' : 'İSG İncelemesinde',
            'dofNo' => $bulgu->bulgu_no,
            'dofDurum' => $bulgu->durum === 'kapandi' ? 'Kapatıldı' : 'Açık',
        ]);
    }

    /**
     * Yalnızca ilgili firmanın yetkili İSG uzmanının erişebileceği Resmi DÖF'e Dönüştürme uç noktası.
     * İşveren (IsyeriHesabi) veya atanmamış uzman erişiminde HTTP 403 Forbidden döner.
     */
    public function convertToDof(Request $request, RamakKalaBildirimi $bildirim): JsonResponse
    {
        // İşveren guard'ı (isyeri) açıkça 403 ile reddedilir; yalnızca yetkili İSG uzmanı (web User) geçer.
        $uzman = auth('web')->user();
        if (! $uzman instanceof User || ! RamakKalaDofDonusturucu::uzmanYetkiliMi($uzman, (int) $bildirim->company_id)) {
            abort(403, 'Bu bildirimi resmi DÖF kaydına yalnızca ilgili firmanın yetkili İSG uzmanı dönüştürebilir.');
        }

        $veri = $request->validate([
            'termin' => ['required', 'date'],
            'oncelik' => ['required', 'in:dusuk,orta,yuksek,kritik'],
            'sorumlu' => ['required', 'string', 'min:2', 'max:160'],
            'teblig_olustur' => ['nullable', 'boolean'],
        ], [
            'termin.required' => 'Termin tarihi zorunludur.',
            'oncelik.required' => 'Öncelik / risk seviyesi zorunludur.',
            'sorumlu.required' => 'Sorumlu kişi bilgisi zorunludur.',
        ]);

        $veri['teblig_olustur'] = $request->has('teblig_olustur')
            ? $request->boolean('teblig_olustur')
            : true;

        try {
            $dof = RamakKalaDofDonusturucu::donustur($bildirim, $uzman, $veri, $request);
        } catch (AuthorizationException) {
            abort(403);
        } catch (LogicException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'dof_id' => $bildirim->fresh()?->dof_id,
            ], 409);
        }

        $teblig = $dof->teblig;

        return response()->json([
            'dof_id' => $dof->id,
            'belge_no' => $dof->belge_no,
            'status' => $dof->status,
            'source_near_miss_id' => $dof->source_near_miss_id,
            'teblig_id' => $teblig?->id,
            'teblig_no' => $teblig?->teblig_no,
            'teblig_status' => $teblig?->status,
            'redirect_url' => DofOlustur::getUrl(['firma' => $dof->firma_id, 'kayit' => $dof->id]),
        ], 201);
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

    public function afisPdf(QrBildirimNoktasi $nokta): Response
    {
        $this->yetkiKontrol($nokta);
        $nokta->loadMissing(['firma' => fn ($q) => $q->withoutGlobalScope('gorunurluk')]);

        $url = $nokta->bildirimUrl();
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.qr-ramak-kala-afisi', [
            'nokta' => $nokta,
            'firma' => $nokta->firma,
            'url' => $url,
            'qrUri' => QrBildirimKoduUretici::svgDataUri($url),
        ])->setPaper('a4', 'portrait');

        $dosya = 'qr-afis-'.Str::slug(($nokta->firma?->unvan ?: 'firma').'-'.$nokta->bolum).'.pdf';

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$dosya.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function aktifNoktaBul(string $token): QrBildirimNoktasi
    {
        $nokta = QrBildirimNoktasi::query()
            ->where('token', $token)
            ->where('aktif', true)
            ->with(['firma' => fn ($q) => $q->withoutGlobalScope('gorunurluk')])
            ->first();

        abort_unless($nokta && $nokta->firma && $nokta->firma->aktif, 404);

        return $nokta;
    }

    private function yetkiKontrol(QrBildirimNoktasi $nokta): void
    {
        $user = auth('web')->user();
        abort_unless($user instanceof User && $user->aktif, 403);

        if ($user->sahipMi()) {
            return;
        }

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
