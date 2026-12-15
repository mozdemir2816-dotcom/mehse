<?php

namespace App\Filament\Pages;

use App\Models\EgitimIsverenHatirlatmasi;
use App\Support\OnlineEgitimIsverenHatirlatma as IsverenHatirlatma;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/**
 * Online Eğitim Yönet > Takip (08.11.2026): atama ekranından ayrıldı. Tüm firmalar /
 * seçili firma takip listesi, Md.12/4 detay paneli, Excel takip listesi, İGU onayı ve
 * onaydan sonra sertifika. Mantık UzaktanEgitimAtama'dan devralınır; yalnız görünüm ayrı.
 */
class UzaktanEgitimTakip extends UzaktanEgitimAtama
{
    protected string $view = 'filament.pages.uzaktan-egitim-takip';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?string $slug = 'uzaktan-egitim-takip';

    protected static ?string $title = 'Uzaktan Eğitim Takibi';

    protected static ?string $navigationLabel = 'Uzaktan Eğitim Takibi';

    /** İşverene hatırlatılacak (eğitimi bitirmeyen aktif) personel — seçili firma (14.12.2026). */
    #[Computed]
    public function isverenBekleyenler(): Collection
    {
        return $this->firma ? IsverenHatirlatma::bekleyenler($this->firma) : collect();
    }

    /** @return array{eposta: ?string, telefon: ?string, ad: string}|null */
    #[Computed]
    public function isverenAlici(): ?array
    {
        return $this->firma ? IsverenHatirlatma::alici($this->firma) : null;
    }

    #[Computed]
    public function isverenSonHatirlatma(): ?EgitimIsverenHatirlatmasi
    {
        return $this->firma ? IsverenHatirlatma::sonHatirlatma($this->firma) : null;
    }

    public function isverenWhatsappLinki(): string
    {
        return $this->firma ? IsverenHatirlatma::whatsappLinki($this->firma, $this->isverenBekleyenler) : '#';
    }

    public function isverenOtomatikAcik(): bool
    {
        return $this->firma ? IsverenHatirlatma::otomatikAcikMi($this->firma) : false;
    }

    public function isverenHatirlat(): void
    {
        if (! $this->firma) {
            return;
        }

        $sonuc = IsverenHatirlatma::gonder($this->firma, Filament::auth()->id());
        unset($this->isverenSonHatirlatma);

        $sonuc['gonderildi']
            ? Notification::make()->title('İşverene hatırlatma gönderildi')->body("{$sonuc['kisi']} çalışanın listesi {$sonuc['eposta']} adresine gönderildi.")->success()->send()
            : Notification::make()->title('Gönderilemedi')->body($sonuc['neden'])->warning()->send();
    }
}
