<?php

namespace App\Livewire;

use App\Http\Controllers\IsyeriSifreController;
use App\Models\Firma;
use App\Models\IsyeriHesabi;
use App\Models\User;
use App\Support\RamakKalaDofDonusturucu;
use App\Support\WhatsAppCloudServisi;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Firma Bazlı Çoklu İşveren / İşveren Vekili Hesap Yönetimi (Seçenek B).
 *
 * Her firma için birden fazla yetkili (İşveren, Fabrika Müdürü, İK Müdürü vb.)
 * tanımlama, özel kullanıcı adı/e-posta & geçici şifre atama, 48 saatlik tek
 * kullanımlık aktivasyon linki gönderme (E-posta / WhatsApp) ve erişimi açma/kapatma.
 */
class FirmaIsyeriYetkilileri extends Component
{
    #[Locked]
    public int $firmaId;

    // Yeni yetkili ekleme formu
    public string $adSoyad = '';

    public string $gorev = 'İşveren';

    public string $eposta = '';

    public string $telefon = '';

    public string $geciciSifre = '';

    public bool $sifreDegistirmeli = true;

    public bool $davetEpostasiGonder = true;

    public bool $anaHesap = false;

    // Düzenleme modu
    public ?int $duzenlenenId = null;

    public string $duzAdSoyad = '';

    public string $duzGorev = '';

    public string $duzEposta = '';

    public string $duzTelefon = '';

    public bool $duzAnaHesap = false;

    // Son üretilen davet linki / WhatsApp önizleme
    public ?string $sonDavetLinki = null;

    public ?string $sonDavetWhatsappUrl = null;

    public ?string $sonDavetBilgi = null;

    public function mount(int $firmaId): void
    {
        $this->firmaId = $firmaId;
        $this->yetkiDogrula();

        $firma = $this->firma;
        if ($firma && $this->hesaplar->isEmpty()) {
            $this->adSoyad = (string) ($firma->isveren_ad ?: ($firma->isveren_vekili ?: ''));
            $this->eposta = (string) ($firma->eposta ?: '');
            $this->telefon = (string) ($firma->telefon ?: '');
            $this->anaHesap = true;
        } else {
            $this->gorev = 'İşveren Vekili';
        }
    }

    #[Computed]
    public function firma(): ?Firma
    {
        return Firma::query()->find($this->firmaId);
    }

    /** @return Collection<int, IsyeriHesabi> */
    #[Computed]
    public function hesaplar(): Collection
    {
        $this->yetkiDogrula();

        return IsyeriHesabi::query()
            ->where('firma_id', $this->firmaId)
            ->orderByDesc('ana_hesap')
            ->orderBy('id')
            ->get();
    }

    public function yetkiliEkle(): void
    {
        $this->yetkiDogrula();
        $firma = $this->firma;
        if (! $firma) {
            return;
        }

        $this->eposta = mb_strtolower(trim($this->eposta));

        $this->validate([
            'adSoyad' => ['required', 'string', 'min:2', 'max:140'],
            'gorev' => ['nullable', 'string', 'max:120'],
            'eposta' => ['required', 'string', 'min:4', 'max:190', 'unique:isyeri_hesaplari,eposta'],
            'telefon' => ['nullable', 'string', 'max:40'],
            'geciciSifre' => ['nullable', 'string', 'min:8', 'max:100'],
        ], [
            'adSoyad.required' => 'Yetkili adı soyadı zorunludur.',
            'eposta.required' => 'Kullanıcı adı veya e-posta zorunludur.',
            'eposta.unique' => 'Bu kullanıcı adı / e-posta başka bir işveren hesabında zaten tanımlı.',
            'geciciSifre.min' => 'Özel şifre en az 8 karakter olmalıdır.',
        ]);

        $hesap = IsyeriHesabi::yetkiliOlustur($firma, [
            'ad_soyad' => $this->adSoyad,
            'gorev' => $this->gorev ?: 'İşveren Vekili',
            'eposta' => $this->eposta,
            'telefon' => $this->telefon,
            'sifre' => $this->geciciSifre ?: null,
            'ana_hesap' => $this->anaHesap || $this->hesaplar->isEmpty(),
            'sifre_degistirmeli' => $this->sifreDegistirmeli,
        ]);

        if ($this->davetEpostasiGonder) {
            $sonuc = IsyeriSifreController::davetEpostasiGonder($hesap, 'davet');
            $this->davetSonucunuHazirla($hesap, $sonuc['url'], $sonuc['ok'], $sonuc['eposta']);
        }

        $this->reset(['adSoyad', 'eposta', 'telefon', 'geciciSifre', 'anaHesap']);
        $this->gorev = 'İşveren Vekili';
        $this->sifreDegistirmeli = true;
        unset($this->hesaplar);

        Notification::make()
            ->title($hesap->ad_soyad.' için işveren hesabı oluşturuldu')
            ->body('Kullanıcı adı: '.$hesap->eposta)
            ->success()
            ->send();
    }

    public function duzenleBaslat(int $id): void
    {
        $this->yetkiDogrula();
        $h = $this->firmaHesabi($id);
        if (! $h) {
            return;
        }

        $this->duzenlenenId = $h->id;
        $this->duzAdSoyad = (string) ($h->ad_soyad ?? '');
        $this->duzGorev = (string) ($h->gorev ?? 'İşveren');
        $this->duzEposta = (string) $h->eposta;
        $this->duzTelefon = (string) ($h->telefon ?? '');
        $this->duzAnaHesap = (bool) $h->ana_hesap;
    }

    public function duzenleIptal(): void
    {
        $this->reset(['duzenlenenId', 'duzAdSoyad', 'duzGorev', 'duzEposta', 'duzTelefon', 'duzAnaHesap']);
    }

    public function duzenleKaydet(): void
    {
        $this->yetkiDogrula();
        if (! $this->duzenlenenId) {
            return;
        }
        $h = $this->firmaHesabi($this->duzenlenenId);
        if (! $h) {
            return;
        }

        $this->duzEposta = mb_strtolower(trim($this->duzEposta));

        $this->validate([
            'duzAdSoyad' => ['required', 'string', 'min:2', 'max:140'],
            'duzGorev' => ['nullable', 'string', 'max:120'],
            'duzEposta' => ['required', 'string', 'min:4', 'max:190', Rule::unique('isyeri_hesaplari', 'eposta')->ignore($h->id)],
            'duzTelefon' => ['nullable', 'string', 'max:40'],
        ], [
            'duzAdSoyad.required' => 'Ad soyad zorunludur.',
            'duzEposta.unique' => 'Bu kullanıcı adı / e-posta başka bir hesapta kullanılıyor.',
        ]);

        if ($this->duzAnaHesap) {
            IsyeriHesabi::query()->where('firma_id', $this->firmaId)->update(['ana_hesap' => false]);
        }

        $h->update([
            'ad_soyad' => trim($this->duzAdSoyad),
            'gorev' => trim($this->duzGorev) ?: 'İşveren',
            'eposta' => $this->duzEposta,
            'telefon' => trim($this->duzTelefon) ?: null,
            'ana_hesap' => $this->duzAnaHesap,
        ]);

        $this->duzenleIptal();
        unset($this->hesaplar);

        Notification::make()->title('Yetkili bilgileri güncellendi')->success()->send();
    }

    public function davetGonder(int $id): void
    {
        $this->yetkiDogrula();
        $h = $this->firmaHesabi($id);
        if (! $h) {
            return;
        }

        $sonuc = IsyeriSifreController::davetEpostasiGonder($h, 'davet');
        $this->davetSonucunuHazirla($h, $sonuc['url'], $sonuc['ok'], $sonuc['eposta']);
        unset($this->hesaplar);

        if ($sonuc['ok']) {
            Notification::make()
                ->title('48 saatlik aktivasyon bağlantısı e-posta ile gönderildi')
                ->body('Alıcı: '.$sonuc['eposta'])
                ->success()
                ->send();
        } else {
            Notification::make()
                ->title('48 saatlik aktivasyon bağlantısı oluşturuldu')
                ->body('E-posta gönderilemedi (veya geçerli e-posta yok); aşağıdaki bağlantıyı kopyalayıp WhatsApp ile paylaşabilirsiniz.')
                ->warning()
                ->send();
        }
    }

    public function geciciSifreSifirla(int $id): void
    {
        $this->yetkiDogrula();
        $h = $this->firmaHesabi($id);
        if (! $h) {
            return;
        }

        $h->sifreyiSifirla(null, ilkGiristeDegistir: true);
        unset($this->hesaplar);

        Notification::make()
            ->title('Yeni geçici şifre oluşturuldu')
            ->body('İşveren ilk girişinde kendi kişisel şifresini belirleyecektir.')
            ->success()
            ->send();
    }

    public function durumDegistir(int $id): void
    {
        $this->yetkiDogrula();
        $h = $this->firmaHesabi($id);
        if (! $h) {
            return;
        }

        $h->update(['aktif' => ! $h->aktif]);
        unset($this->hesaplar);

        Notification::make()
            ->title($h->aktif ? 'Yetkili girişi açıldı' : 'Yetkili girişi kapatıldı')
            ->success()
            ->send();
    }

    public function sil(int $id): void
    {
        $this->yetkiDogrula();
        $h = $this->firmaHesabi($id);
        if (! $h) {
            return;
        }

        if ($this->hesaplar->count() <= 1) {
            Notification::make()
                ->title('Son işveren hesabı silinemez')
                ->body('Erişimi kesmek için "Girişi Kapat" düğmesini kullanın (geçmiş tebliğ kayıtları korunur).')
                ->warning()
                ->send();

            return;
        }

        $h->delete();
        unset($this->hesaplar);

        Notification::make()->title('İşveren vekili hesabı kaldırıldı')->success()->send();
    }

    private function davetSonucunuHazirla(IsyeriHesabi $h, string $url, bool $epostaGitti, ?string $eposta): void
    {
        $firmaAd = $this->firma?->unvan ?: 'İşyeriniz';
        $mesaj = "MEHSE İSG — İşveren Paneli Giriş Davetiniz\n"
            ."Firma: {$firmaAd}\n"
            .'Yetkili: '.($h->ad_soyad ?: 'İşveren')."\n"
            ."Giriş Adresi: ".url('/isyeri')."\n"
            ."Kullanıcı Adı: {$h->eposta}\n"
            ."Kişisel Şifre Belirleme Linki (48 saat geçerli): {$url}";

        $tel = WhatsAppCloudServisi::telefonNormalize($h->telefon ?: $this->firma?->telefon);
        $this->sonDavetLinki = $url;
        $this->sonDavetWhatsappUrl = $tel
            ? 'https://wa.me/'.$tel.'?text='.rawurlencode($mesaj)
            : 'https://wa.me/?text='.rawurlencode($mesaj);
        $this->sonDavetBilgi = ($h->ad_soyad ?: $h->eposta).' için 48 saatlik aktivasyon bağlantısı hazır'
            .($epostaGitti && $eposta ? " ({$eposta} adresine e-posta gönderildi)" : '');
    }

    private function firmaHesabi(int $id): ?IsyeriHesabi
    {
        return IsyeriHesabi::query()
            ->where('firma_id', $this->firmaId)
            ->find($id);
    }

    private function yetkiDogrula(): void
    {
        $user = auth('web')->user();
        abort_unless(
            $user instanceof User
            && $user->aktif
            && ($user->sahipMi() || RamakKalaDofDonusturucu::uzmanYetkiliMi($user, $this->firmaId)),
            403,
        );
    }

    public function render()
    {
        $this->yetkiDogrula();

        return view('livewire.firma-isyeri-yetkilileri');
    }
}
