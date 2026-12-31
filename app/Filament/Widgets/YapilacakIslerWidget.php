<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\YapilacakIsler;
use App\Models\User;
use App\Support\YapilacakIslerServisi;
use Filament\Facades\Filament;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/**
 * Dashboard "Yapılacak İşler" Merkezi Aksiyon Kuyruğu Widget'ı.
 * Paneli açtığınızda bugünün kritik/yaklaşan tüm işlerini en acilden başlayarak gösterir.
 */
class YapilacakIslerWidget extends Widget
{
    protected static ?int $sort = -7;

    protected string $view = 'filament.widgets.yapilacak-isler-widget';

    protected int|string|array $columnSpan = 'full';

    public string $kategori = 'tumu';

    public static function canView(): bool
    {
        $u = Filament::auth()->user();

        return $u instanceof User && $u->aktif;
    }

    private function kullanici(): User
    {
        /** @var User */
        return Filament::auth()->user();
    }

    /** @return Collection<int, array<string, mixed>> */
    #[Computed]
    public function tumKalemler(): Collection
    {
        return YapilacakIslerServisi::kuyruk($this->kullanici());
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function ozet(): array
    {
        return YapilacakIslerServisi::ozet($this->tumKalemler);
    }

    /** @return Collection<int, array<string, mixed>> */
    #[Computed]
    public function gorunenKalemler(): Collection
    {
        $liste = $this->kategori === 'tumu'
            ? $this->tumKalemler
            : $this->tumKalemler->where('kategori', $this->kategori)->values();

        return $liste->take(12);
    }

    /** @return array<string, string> */
    #[Computed]
    public function kategoriler(): array
    {
        $izinliler = YapilacakIslerServisi::izinliKategoriler($this->kullanici());

        return array_intersect_key(YapilacakIslerServisi::KATEGORILER, array_flip($izinliler));
    }

    public function kategoriSec(string $kategori): void
    {
        $this->kategori = $kategori;
        unset($this->gorunenKalemler);
    }

    public function tumunuGorUrl(): ?string
    {
        $u = $this->kullanici();
        if ($u->hekimMi()) {
            return null;
        }

        return YapilacakIsler::getUrl();
    }
}
