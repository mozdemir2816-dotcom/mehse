<?php

namespace App\Filament\Resources\RiskDegerlendirmesis\Pages;

use App\Filament\Pages\RiskSihirbazi;
use App\Filament\Resources\RiskDegerlendirmesis\RiskDegerlendirmesiResource;
use App\Models\RiskDegerlendirmesi;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ListRiskDegerlendirmesis extends ListRecords
{
    protected static string $resource = RiskDegerlendirmesiResource::class;

    public function getTabs(): array
    {
        $temel = fn () => RiskDegerlendirmesiResource::getEloquentQuery();

        return [
            'tumu' => Tab::make('Tümü')
                ->badge(fn () => $temel()->count()),
            'yayinlandi' => Tab::make(RiskDegerlendirmesi::DURUMLAR['yayinlandi'] ?? 'Yürürlükte')
                ->icon('heroicon-m-check-badge')
                ->badge(fn () => $temel()->where('durum', 'yayinlandi')->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('durum', 'yayinlandi')),
            'taslak' => Tab::make(RiskDegerlendirmesi::DURUMLAR['taslak'] ?? 'Taslak')
                ->icon('heroicon-m-pencil-square')
                ->badge(fn () => $temel()->where('durum', 'taslak')->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('durum', 'taslak')),
            'arsiv' => Tab::make(RiskDegerlendirmesi::DURUMLAR['arsiv'] ?? 'Arşiv')
                ->icon('heroicon-m-archive-box')
                ->badge(fn () => $temel()->where('durum', 'arsiv')->count())
                ->badgeColor('gray')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('durum', 'arsiv')),
        ];
    }

    protected function getHeaderActions(): array
    {
        if (\Filament\Facades\Filament::auth()->user()?->hekimMi()) {
            return [];
        }

        return [
            Action::make('sihirbaz')
                ->label('Yeni (Sihirbaz)')
                ->icon('heroicon-o-sparkles')
                ->url(RiskSihirbazi::getUrl()),
            // Hazır risk analizi Excel'leri: sütun eşlemesi önizlenip düzeltilerek yüklenir (hastane formu olduğu gibi).
            Action::make('excelYukle')
                ->label('Excel Yükle')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('gray')
                ->url(ExcelYukle::getUrl()),
            CreateAction::make()->label('Boş kayıt')->icon('heroicon-o-plus')->color('gray')
                ->modal()->modalWidth(Width::FourExtraLarge)->modalHeading('Yeni Risk Değerlendirmesi')
                // CreateRiskDegerlendirmesi::getRedirectUrl ile aynı: maddeler düzenleme sayfasında eklenir.
                ->createAnother(false)
                ->successRedirectUrl(fn (Model $record): string => RiskDegerlendirmesiResource::getUrl('edit', ['record' => $record])),
        ];
    }
}
