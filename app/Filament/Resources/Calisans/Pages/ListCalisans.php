<?php

namespace App\Filament\Resources\Calisans\Pages;

use App\Filament\Resources\Calisans\CalisanAksiyonlari;
use App\Filament\Resources\Calisans\CalisanResource;
use App\Support\IsIzinUygunlukKontrol;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Builder;

class ListCalisans extends ListRecords
{
    protected static string $resource = CalisanResource::class;

    /** @var array{egitim: int, muayene: int, kkd: int}|null */
    protected ?array $eksikSayimlari = null;

    /** Portföy toplamı: aktif / pasif / toplam. Tablo sayacı filtreye göre değişir; fark burada görünür. */
    public function getSubheading(): ?string
    {
        $sayim = CalisanResource::getEloquentQuery()->toBase()->selectRaw('count(*) as toplam, sum(case when calisanlar.aktif = 1 then 1 else 0 end) as aktif')->first();
        $toplam = (int) ($sayim->toplam ?? 0);
        $aktif = (int) ($sayim->aktif ?? 0);

        return $aktif.' aktif · '.($toplam - $aktif).' pasif · portföyde toplam '.$toplam.' çalışan';
    }

    /**
     * "Kimin neyi eksik?" hızlı özet sekmeleri — tehlike sınıfına göre geçerlilik kontrolüyle.
     *
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $sayim = $this->eksikSayimlari ??= [
            'egitim' => IsIzinUygunlukKontrol::egitimEksikVeyaGecmisSorgusu(
                CalisanResource::getEloquentQuery()->where('calisanlar.aktif', true)
            )->count(),
            'muayene' => IsIzinUygunlukKontrol::muayeneEksikVeyaGecmisSorgusu(
                CalisanResource::getEloquentQuery()->where('calisanlar.aktif', true)
            )->count(),
            'kkd' => IsIzinUygunlukKontrol::kkdYenilemesiGelenSorgusu(
                CalisanResource::getEloquentQuery()->where('calisanlar.aktif', true)
            )->count(),
        ];

        return [
            'tumu' => Tab::make('Tümü')
                ->icon('heroicon-o-users'),
            'egitim_eksik' => Tab::make('Eğitimi Eksik / Geçmiş')
                ->icon('heroicon-o-academic-cap')
                ->badge($sayim['egitim'] ?: null)
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => IsIzinUygunlukKontrol::egitimEksikVeyaGecmisSorgusu($query)),
            'muayene_eksik' => Tab::make('Muayenesi Eksik / Geçmiş')
                ->icon('heroicon-o-heart')
                ->badge($sayim['muayene'] ?: null)
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => IsIzinUygunlukKontrol::muayeneEksikVeyaGecmisSorgusu($query)),
            'kkd_yenileme' => Tab::make('KKD Yenilemesi Gelenler')
                ->icon('heroicon-o-shield-exclamation')
                ->badge($sayim['kkd'] ?: null)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => IsIzinUygunlukKontrol::kkdYenilemesiGelenSorgusu($query)),
        ];
    }

    protected function getHeaderActions(): array
    {
        if (auth()->user()?->hekimMi()) {
            return [];
        }

        return [
            ...CalisanAksiyonlari::hepsi(varsayilanFirmaId: fn () => $this->tableFilters['firma_id']['value'] ?? null),
            CreateAction::make()->label('Çalışan Ekle')->icon('heroicon-o-plus')
                ->modal()->modalWidth(Width::FiveExtraLarge)->modalHeading('Yeni Çalışan'),
        ];
    }
}
