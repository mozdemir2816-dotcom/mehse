<?php

namespace App\Filament\Resources\YasalEvraks\Pages;

use App\Filament\Resources\YasalEvraks\YasalEvrakResource;
use App\Models\YasalEvrak;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListYasalEvraks extends ListRecords
{
    protected static string $resource = YasalEvrakResource::class;

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        $bugun = now()->startOfDay();
        $aktifler = YasalEvrakResource::getEloquentQuery()
            ->where('durum', 'aktif')
            ->get(['id', 'bitis_tarihi', 'hatirlatma_gun']);

        $dolanIdler = $aktifler->filter(fn (YasalEvrak $e) => $e->takipDurumu($bugun) === 'suresi_doldu')->pluck('id')->all();
        $yaklasanIdler = $aktifler->filter(fn (YasalEvrak $e) => $e->takipDurumu($bugun) === 'yaklasiyor')->pluck('id')->all();
        $gecerliIdler = $aktifler->filter(fn (YasalEvrak $e) => $e->takipDurumu($bugun) === 'gecerli')->pluck('id')->all();

        return [
            'tumu' => Tab::make('Tümü')
                ->icon('heroicon-o-document-duplicate'),
            'suresi_doldu' => Tab::make('Süresi Doldu')
                ->icon('heroicon-o-exclamation-triangle')
                ->badge(count($dolanIdler) ?: null)
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('yasal_evraklar.id', $dolanIdler ?: [-1])),
            'yaklasiyor' => Tab::make('Yaklaşıyor')
                ->icon('heroicon-o-clock')
                ->badge(count($yaklasanIdler) ?: null)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('yasal_evraklar.id', $yaklasanIdler ?: [-1])),
            'gecerli' => Tab::make('Geçerli')
                ->icon('heroicon-o-check-circle')
                ->badge(count($gecerliIdler) ?: null)
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('yasal_evraklar.id', $gecerliIdler ?: [-1])),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Yeni Yasal Evrak')->icon('heroicon-o-plus'),
        ];
    }
}
