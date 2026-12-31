<?php

namespace App\Filament\Resources\Calisans;

use App\Filament\Resources\Calisans\Pages\CreateCalisan;
use App\Filament\Resources\Calisans\Pages\EditCalisan;
use App\Filament\Resources\Calisans\Pages\ListCalisans;
use App\Filament\Resources\Calisans\Pages\ViewCalisan;
use App\Filament\Resources\Calisans\Schemas\CalisanForm;
use App\Filament\Resources\Calisans\Tables\CalisansTable;
use App\Models\Calisan;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

use App\Filament\Concerns\SinirliErisim;
class CalisanResource extends Resource
{
    use \App\Filament\Concerns\SinirliErisim;

    protected static ?string $model = Calisan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = '1. Firma ve Yasal Kimlik';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Çalışan Listesi';

    protected static ?string $modelLabel = 'Çalışan';

    protected static ?string $pluralModelLabel = 'Çalışanlar';

    protected static ?string $recordTitleAttribute = 'ad_soyad';

    protected static ?string $slug = 'calisanlar';

    public static function form(Schema $schema): Schema
    {
        return CalisanForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CalisansTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        // Firma modelinin gorunurluk global scope'u sahip, uzman ve isyeri_hekimi icin
        // yalnizca yetkili/atanan firmalari otomatik filtreler.
        return parent::getEloquentQuery()
            ->whereHas('firma', fn (Builder $q) => $q->where('aktif', true));
    }

    public static function canCreate(): bool
    {
        return ! (bool) auth()->user()?->hekimMi() && parent::canCreate();
    }

    public static function canEdit(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return ! (bool) auth()->user()?->hekimMi() && parent::canEdit($record);
    }

    public static function canDelete(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return ! (bool) auth()->user()?->hekimMi() && parent::canDelete($record);
    }

    public static function canDeleteAny(): bool
    {
        return ! (bool) auth()->user()?->hekimMi() && parent::canDeleteAny();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCalisans::route('/'),
            'create' => CreateCalisan::route('/create'),
            'view' => ViewCalisan::route('/{record}'),
            'edit' => EditCalisan::route('/{record}/edit'),
        ];
    }
}
