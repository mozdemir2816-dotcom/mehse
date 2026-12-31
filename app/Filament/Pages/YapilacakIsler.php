<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\SinirliErisim;
use App\Filament\Resources\YasalEvraks\YasalEvrakResource;
use App\Models\Firma;
use App\Models\User;
use App\Support\YapilacakIslerServisi;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use UnitEnum;

class YapilacakIsler extends Page
{
    use SinirliErisim;

    protected string $view = 'filament.pages.yapilacak-isler';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-queue-list';

    protected static string|UnitEnum|null $navigationGroup = '3. Saha Denetim ve DÖF';

    protected static ?int $navigationSort = 0;

    protected static ?string $slug = 'yapilacak-isler';

    protected static ?string $title = 'Yapılacak İşler — Merkezi Aksiyon Kuyruğu';

    protected static ?string $navigationLabel = 'Yapılacak İşler';

    #[Url(as: 'kategori')]
    public string $kategori = 'tumu';

    #[Url(as: 'oncelik')]
    public string $oncelik = 'tumu';

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    public string $arama = '';

    private function kullanici(): User
    {
        /** @var User */
        return Filament::auth()->user();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('yasalEvraklar')
                ->label('Yasal Evrak & Sözleşmeler')
                ->icon('heroicon-o-document-check')
                ->color('primary')
                ->url(YasalEvrakResource::getUrl('index')),
        ];
    }

    /** @return Collection<int, Firma> */
    #[Computed]
    public function firmalar(): Collection
    {
        return Firma::query()
            ->calismaPortfoyu($this->kullanici())
            ->where('aktif', true)
            ->orderBy('unvan')
            ->get(['id', 'unvan']);
    }

    /** @return Collection<int, array<string, mixed>> */
    #[Computed]
    public function tumKalemler(): Collection
    {
        return YapilacakIslerServisi::kuyruk($this->kullanici(), null, null, $this->firmaId);
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function ozet(): array
    {
        return YapilacakIslerServisi::ozet($this->tumKalemler);
    }

    /** @return Collection<int, array<string, mixed>> */
    #[Computed]
    public function filtrelenmisKalemler(): Collection
    {
        $liste = $this->tumKalemler;

        if ($this->kategori !== 'tumu') {
            $liste = $liste->where('kategori', $this->kategori);
        }

        if ($this->oncelik !== 'tumu') {
            $liste = $liste->where('oncelik', $this->oncelik);
        }

        $aranan = mb_strtolower(trim($this->arama), 'UTF-8');
        if ($aranan !== '') {
            $liste = $liste->filter(function (array $k) use ($aranan): bool {
                $metin = mb_strtolower($k['firma'].' '.$k['baslik'].' '.$k['alt_bilgi'].' '.$k['kategori_etiket'], 'UTF-8');

                return str_contains($metin, $aranan);
            });
        }

        return $liste->values();
    }

    /** @return array<string, string> */
    #[Computed]
    public function kategoriler(): array
    {
        $izinliler = YapilacakIslerServisi::izinliKategoriler($this->kullanici());

        return array_intersect_key(YapilacakIslerServisi::KATEGORILER, array_flip($izinliler));
    }
}
