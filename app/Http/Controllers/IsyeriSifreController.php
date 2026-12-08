<?php

namespace App\Http\Controllers;

use App\Models\ErisimKaydi;
use App\Models\IsyeriHesabi;
use App\Support\DenetimKaydedici;
use App\Support\GercekIp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Throwable;

/**
 * İşveren / İşveren Vekili 48 saatlik tek kullanımlık Davet Linki ve "Şifremi Unuttum" akışı.
 *
 * - GET/POST /isyeri/sifremi-unuttum
 * - GET/POST /isyeri/sifre-belirle/{token}
 */
class IsyeriSifreController extends Controller
{
    public function unuttumForm(): View
    {
        return view('isyeri.sifremi-unuttum');
    }

    public function unuttumGonder(Request $request): RedirectResponse
    {
        $veri = $request->validate([
            'eposta' => ['required', 'string', 'max:190'],
        ], [
            'eposta.required' => 'Lütfen kayıtlı kullanıcı adı veya e-posta adresinizi girin.',
        ]);

        $giris = mb_strtolower(trim((string) $veri['eposta']));

        $hesap = IsyeriHesabi::query()
            ->with('firma')
            ->where('aktif', true)
            ->where(function ($q) use ($giris): void {
                $q->whereRaw('LOWER(eposta) = ?', [$giris])
                    ->orWhereHas('firma', fn ($fq) => $fq->whereRaw('LOWER(eposta) = ?', [$giris]));
            })
            ->orderByDesc('ana_hesap')
            ->first();

        if ($hesap && $hesap->firma?->aktif) {
            self::davetEpostasiGonder($hesap, 'sifre_sifirlama');
        }

        // Kullanıcı enumerasyonunu önlemek için her durumda aynı genel mesaj gösterilir.
        return back()->with(
            'basarili',
            'Girilen adres sistemde kayıtlıysa 48 saat geçerli şifre belirleme bağlantısı e-posta adresinize gönderildi.',
        );
    }

    public function belirleForm(string $token): View
    {
        $hesap = IsyeriHesabi::gecerliDavetTokeniBul($token);

        return view('isyeri.sifre-belirle', [
            'token' => $token,
            'hesap' => $hesap,
            'gecerli' => $hesap !== null && (bool) $hesap->firma?->aktif,
        ]);
    }

    public function belirleKaydet(Request $request, string $token): RedirectResponse
    {
        $hesap = IsyeriHesabi::gecerliDavetTokeniBul($token);

        if (! $hesap || ! $hesap->firma?->aktif) {
            return redirect()
                ->route('isyeri.sifre.unuttum')
                ->withErrors(['eposta' => 'Bu bağlantı geçersiz veya süresi dolmuş. Lütfen yeni şifre sıfırlama bağlantısı isteyin.']);
        }

        $veri = $request->validate([
            'sifre' => ['required', 'string', 'min:8', 'max:100', 'confirmed'],
        ], [
            'sifre.required' => 'Yeni şifre zorunludur.',
            'sifre.min' => 'Şifreniz en az 8 karakter olmalıdır.',
            'sifre.confirmed' => 'Şifre ve tekrarı birbiriyle eşleşmiyor.',
        ]);

        $ip = GercekIp::al($request);
        $hesap->kendiSifresiniBelirle((string) $veri['sifre'], $ip);

        DenetimKaydedici::kaydet(
            'İşveren Hesabı',
            'guncelledi',
            ($hesap->ad_soyad ?: $hesap->eposta).' davet/sıfırlama bağlantısıyla kişisel şifresini belirledi (IP: '.($ip ?: '—').')',
            $hesap->firma_id,
            IsyeriHesabi::class,
            $hesap->id,
        );

        ErisimKaydi::kaydet(
            'isveren_sifre_belirledi',
            $hesap->firma,
            'İşveren Şifre Aktivasyonu',
            'Yetkili: '.($hesap->ad_soyad ?: $hesap->eposta).' | IP: '.($ip ?: '—'),
        );

        return redirect('/isyeri/login')
            ->with('status', 'Kişisel şifreniz başarıyla belirlendi. Kullanıcı adınız ('.$hesap->eposta.') ve yeni şifrenizle giriş yapabilirsiniz.');
    }

    /**
     * 48 saat geçerli tek kullanımlık şifre belirleme linki üretir ve e-posta ile iletir.
     *
     * @return array{ok: bool, url: string, eposta: ?string}
     */
    public static function davetEpostasiGonder(IsyeriHesabi $hesap, string $tur = 'davet'): array
    {
        $hesap->loadMissing('firma');
        $hamToken = $hesap->davetTokeniUret(48);
        $link = route('isyeri.sifre.belirle', ['token' => $hamToken]);
        $hedefEposta = $hesap->routeNotificationForMail();

        if (! filled($hedefEposta) || ! filter_var($hedefEposta, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'url' => $link, 'eposta' => null];
        }

        $firmaAd = $hesap->firma?->unvan ?: 'İşyeriniz';
        $yetkiliAd = $hesap->ad_soyad ?: 'Sayın Yetkili';
        $konu = $tur === 'sifre_sifirlama'
            ? "MEHSE İSG — İşveren Paneli Şifre Sıfırlama ({$firmaAd})"
            : "MEHSE İSG — İşveren Paneli Giriş Davetiniz ({$firmaAd})";

        $govde = "Merhaba {$yetkiliAd},\n\n"
            ."{$firmaAd} için MEHSE İSG İşveren Paneli erişiminiz hazırlandı.\n\n"
            ."Giriş Adresi: ".url('/isyeri')."\n"
            ."Kullanıcı Adı: {$hesap->eposta}\n"
            .($hesap->gorev ? "Yetki / Görev: {$hesap->gorev}\n" : '')
            ."\nYalnızca sizin bileceğiniz kişisel şifrenizi belirlemek için aşağıdaki tek kullanımlık bağlantıya tıklayın (48 saat geçerlidir):\n"
            ."{$link}\n\n"
            ."Güvenlik gereği şifrenizi belirledikten sonra İSG uzmanınız dahil kimse şifrenizi göremez.\n"
            ."MEHSE İSG Takip Sistemi";

        try {
            Mail::raw($govde, static fn ($m) => $m->to($hedefEposta)->subject($konu));

            return ['ok' => true, 'url' => $link, 'eposta' => $hedefEposta];
        } catch (Throwable) {
            return ['ok' => false, 'url' => $link, 'eposta' => $hedefEposta];
        }
    }
}
