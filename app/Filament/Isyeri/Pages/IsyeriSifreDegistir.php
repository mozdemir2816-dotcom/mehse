<?php

namespace App\Filament\Isyeri\Pages;

use App\Models\ErisimKaydi;
use App\Models\IsyeriHesabi;
use App\Support\DenetimKaydedici;
use App\Support\GercekIp;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Hash;

/**
 * İşveren (/isyeri) Kendi Şifresini Belirleme / Güncelleme Ekranı.
 *
 * İlk girişte (`sifre_degistirmeli = true`) otomatik açılır; işveren şifresini
 * belirlediği anda `sifre_acik` kalıcı olarak silinir (uzman artık göremez) ve
 * zaman damgası + gerçek IP adresi hukuki ispat olarak kaydedilir.
 */
class IsyeriSifreDegistir extends Page
{
    protected string $view = 'filament.isyeri.pages.isyeri-sifre-degistir';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-lock-closed';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'sifre-degistir';

    protected static ?string $title = 'Şifre Belirle / Değiştir';

    public string $mevcutSifre = '';

    public string $yeniSifre = '';

    public string $yeniSifreTekrar = '';

    public function zorunluMu(): bool
    {
        $hesap = Filament::auth()->user();

        return $hesap instanceof IsyeriHesabi && (bool) $hesap->sifre_degistirmeli;
    }

    public function kaydet()
    {
        /** @var IsyeriHesabi $hesap */
        $hesap = Filament::auth()->user();
        $zorunlu = (bool) $hesap->sifre_degistirmeli;

        $kurallar = [
            'yeniSifre' => ['required', 'string', 'min:8', 'max:100', 'same:yeniSifreTekrar'],
            'yeniSifreTekrar' => ['required', 'string'],
        ];

        if (! $zorunlu) {
            $kurallar['mevcutSifre'] = ['required', 'string'];
        }

        $this->validate($kurallar, [
            'mevcutSifre.required' => 'Mevcut şifrenizi girin.',
            'yeniSifre.required' => 'Yeni şifre zorunludur.',
            'yeniSifre.min' => 'Yeni şifre en az 8 karakter olmalıdır.',
            'yeniSifre.same' => 'Yeni şifre ve tekrarı birbiriyle eşleşmiyor.',
        ]);

        if (! $zorunlu && ! Hash::check($this->mevcutSifre, (string) $hesap->sifre)) {
            $this->addError('mevcutSifre', 'Mevcut şifreniz hatalı.');

            return null;
        }

        $ip = GercekIp::al(request());
        $hesap->kendiSifresiniBelirle($this->yeniSifre, $ip);

        // AuthenticateSession yeni şifre hash'ini geçerli oturumla eşlesin (oturum düşmesin).
        $tazeHesap = $hesap->fresh();
        if ($tazeHesap instanceof IsyeriHesabi) {
            Filament::auth()->login($tazeHesap);
            if (request()->hasSession()) {
                request()->session()->put('password_hash_isyeri', $tazeHesap->getAuthPassword());
            }
        }

        DenetimKaydedici::kaydet(
            'İşveren Hesabı',
            'guncelledi',
            ($hesap->ad_soyad ?: $hesap->eposta).' kendi özel şifresini belirledi (IP: '.($ip ?: '—').')',
            $hesap->firma_id,
            IsyeriHesabi::class,
            $hesap->id,
        );

        if ($hesap->firma) {
            ErisimKaydi::kaydet(
                'isveren_sifre_belirledi',
                $hesap->firma,
                'İşveren Kendi Şifresini Belirledi',
                'Yetkili: '.($hesap->ad_soyad ?: $hesap->eposta).' | IP: '.($ip ?: '—'),
            );
        }

        $this->reset(['mevcutSifre', 'yeniSifre', 'yeniSifreTekrar']);

        Notification::make()
            ->title('Kişisel şifreniz kaydedildi')
            ->body('Geçici şifre temizlendi; artık yalnızca sizin bildiğiniz şifre geçerlidir.')
            ->success()
            ->send();

        return $this->redirect(IsyeriEvraklari::getUrl());
    }
}
