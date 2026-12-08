<?php

namespace App\Filament\Isyeri\Pages;

use App\Models\Firma;
use App\Models\IsyeriHesabi;
use App\Models\Teblig;
use App\Support\TebligBelgesiUretici;
use App\Support\TebligServisi;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use LogicException;
use UnitEnum;

/**
 * İşveren (/isyeri) Resmî Tebliğ & Tebellüğ Ekranı.
 * Yalnızca oturumdaki firmanın gönderilmiş tebliğlerini gösterir (multi-tenant izolasyonu).
 * Açıldığında VIEWED loglar; onayda ACKNOWLEDGED (+ HAYATI_TEHLIKE için OTP) kaydeder.
 */
class IsyeriTebligleri extends Page
{
    protected string $view = 'filament.isyeri.pages.isyeri-tebligleri';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    protected static string|UnitEnum|null $navigationGroup = '5. Tebliğ ve Raporlama';

    protected static ?string $navigationLabel = 'İşveren Tebliğ Kutusu';

    protected static ?string $title = 'Resmî İSG Tebliğleri & Tebellüğ';

    protected static ?string $slug = 'tebligler';

    protected static ?int $navigationSort = 2;

    #[Url(as: 'teblig')]
    public ?int $acikTebligId = null;

    public string $onaylayanAd = '';

    public bool $onayKutusu = false;

    public string $otpKodu = '';

    public bool $otpGonderildi = false;

    public bool $itirazFormuAcik = false;

    public string $itirazGerekce = '';

    public static function getNavigationBadge(): ?string
    {
        if (! Schema::hasTable('tebligler')) {
            return null;
        }

        $hesap = Filament::auth()->user();
        if (! $hesap instanceof IsyeriHesabi) {
            return null;
        }

        $bekleyen = Teblig::query()
            ->where('company_id', $hesap->firma_id)
            ->whereIn('status', ['SENT', 'VIEWED'])
            ->count();

        return $bekleyen > 0 ? (string) $bekleyen : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public function mount(): void
    {
        $this->onaylayanAd = (string) ($this->firma?->isveren_ad ?: ($this->firma?->isveren_vekili ?: ''));

        if ($this->acikTebligId) {
            $this->goruntule($this->acikTebligId);
        }
    }

    #[Computed]
    public function hesap(): ?IsyeriHesabi
    {
        $u = Filament::auth()->user();

        return $u instanceof IsyeriHesabi ? $u : null;
    }

    #[Computed]
    public function firma(): ?Firma
    {
        return $this->hesap?->firma;
    }

    /** @return Collection<int, Teblig> */
    #[Computed]
    public function tebligler(): Collection
    {
        if (! Schema::hasTable('tebligler') || ! $this->firma) {
            return collect();
        }

        return Teblig::query()
            ->where('company_id', $this->firma->id)
            ->where('status', '!=', 'DRAFT')
            ->with(['gonderen', 'ekler', 'loglar'])
            ->latest('sent_at')
            ->get();
    }

    #[Computed]
    public function acikTeblig(): ?Teblig
    {
        if (! $this->acikTebligId || ! $this->firma) {
            return null;
        }

        return Teblig::query()
            ->where('company_id', $this->firma->id)
            ->where('status', '!=', 'DRAFT')
            ->with(['gonderen', 'ekler', 'loglar'])
            ->find($this->acikTebligId);
    }

    public function goruntule(int $id): void
    {
        $teblig = $this->firmaTebligi($id);
        if (! $teblig || ! $this->hesap) {
            return;
        }

        $this->acikTebligId = $teblig->id;
        $this->reset(['onayKutusu', 'otpKodu', 'otpGonderildi', 'itirazFormuAcik', 'itirazGerekce']);

        TebligServisi::goruntule($teblig, $this->hesap);
        unset($this->tebligler, $this->acikTeblig);
    }

    public function otpIste(int $id): void
    {
        $teblig = $this->firmaTebligi($id);
        if (! $teblig || ! $this->hesap) {
            return;
        }

        try {
            TebligServisi::otpGonder($teblig, $this->hesap);
            $this->otpGonderildi = true;
            unset($this->acikTeblig);

            Notification::make()
                ->title('6 haneli tek kullanımlık doğrulama kodu (OTP) gönderildi')
                ->body('Kayıtlı e-posta / SMS hattınızı kontrol edip kodu 15 dakika içinde giriniz.')
                ->success()
                ->send();
        } catch (LogicException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public function tebellugEt(int $id): void
    {
        $teblig = $this->firmaTebligi($id);
        if (! $teblig || ! $this->hesap) {
            return;
        }

        try {
            $teblig = TebligServisi::tebellugEt(
                $teblig,
                $this->hesap,
                $this->onaylayanAd,
                $this->onayKutusu,
                $this->otpKodu,
            );
            $this->reset(['onayKutusu', 'otpKodu', 'otpGonderildi']);
            unset($this->tebligler, $this->acikTeblig);

            Notification::make()
                ->title($teblig->teblig_no.' tebellüğ edildi')
                ->body('Onayınız zaman damgası, IP ve SHA-256 kanıt zinciriyle kayıt altına alındı.')
                ->success()
                ->send();
        } catch (LogicException $e) {
            Notification::make()->title('Onay tamamlanamadı')->body($e->getMessage())->danger()->send();
        }
    }

    public function itirazGonder(int $id): void
    {
        $teblig = $this->firmaTebligi($id);
        if (! $teblig || ! $this->hesap) {
            return;
        }

        try {
            $teblig = TebligServisi::itirazEt($teblig, $this->hesap, $this->onaylayanAd, $this->itirazGerekce);
            $this->reset(['itirazFormuAcik', 'itirazGerekce']);
            unset($this->tebligler, $this->acikTeblig);

            Notification::make()
                ->title($teblig->teblig_no.' için itiraz / şerh kaydedildi')
                ->warning()
                ->send();
        } catch (LogicException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public function ispatPdfIndir(int $id)
    {
        $teblig = $this->firmaTebligi($id);
        if (! $teblig || ! $this->hesap) {
            return null;
        }

        return TebligBelgesiUretici::pdf($teblig, $this->hesap);
    }

    private function firmaTebligi(int $id): ?Teblig
    {
        if (! $this->firma) {
            return null;
        }

        return Teblig::query()
            ->where('company_id', $this->firma->id)
            ->where('status', '!=', 'DRAFT')
            ->find($id);
    }
}
