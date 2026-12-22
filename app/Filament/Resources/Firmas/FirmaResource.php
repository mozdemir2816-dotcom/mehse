<?php

namespace App\Filament\Resources\Firmas;

use App\Filament\Resources\Firmas\Pages\CreateFirma;
use App\Filament\Resources\Firmas\Pages\EditFirma;
use App\Filament\Resources\Firmas\Pages\ListFirmas;
use App\Filament\Resources\Firmas\RelationManagers\CalisanlarRelationManager;
use App\Filament\Resources\Firmas\RelationManagers\RiskSekmesi;
use App\Filament\Resources\Firmas\RelationManagers\EgitimKayitlariSekmesi;
use App\Filament\Resources\Firmas\RelationManagers\SertifikalarSekmesi;
use App\Filament\Resources\Firmas\RelationManagers\IsbasiEgitimleriSekmesi;
use App\Filament\Resources\Firmas\RelationManagers\SahaDenetimleriSekmesi;
use App\Filament\Resources\Firmas\RelationManagers\DofRaporlariSekmesi;
use App\Filament\Resources\Firmas\RelationManagers\KkdZimmetleriSekmesi;
use App\Filament\Resources\Firmas\RelationManagers\KurulToplantilariSekmesi;
use App\Filament\Resources\Firmas\RelationManagers\OlaylarSekmesi;
use App\Filament\Resources\Firmas\RelationManagers\IsKazalariSekmesi;
use App\Filament\Resources\Firmas\RelationManagers\AtamaYazilariSekmesi;
use App\Filament\Resources\Firmas\RelationManagers\TatbikatlarRelationManager;
use App\Filament\Resources\Firmas\Schemas\FirmaForm;
use App\Filament\Resources\Firmas\Tables\FirmasTable;
use App\Models\Firma;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

use App\Filament\Concerns\SinirliErisim;
class FirmaResource extends Resource
{
    use \App\Filament\Concerns\SinirliErisim;

    protected static ?string $model = Firma::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|UnitEnum|null $navigationGroup = '1. Firma ve Yasal Kimlik';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Firma Bilgileri';

    protected static ?string $modelLabel = 'Firma';

    protected static ?string $pluralModelLabel = 'Firmalar';

    protected static ?string $recordTitleAttribute = 'unvan';

    protected static ?string $slug = 'firmalar';

    public static function form(Schema $schema): Schema
    {
        return FirmaForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return FirmasTable::configure($table);
    }

    /** Uzman yalnızca kendi portföyündeki firmaları görür. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->calismaPortfoyu();
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) static::getEloquentQuery()->where('aktif', true)->count();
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

    public static function canRestore(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return ! (bool) auth()->user()?->hekimMi() && parent::canRestore($record);
    }

    public static function canForceDelete(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return ! (bool) auth()->user()?->hekimMi() && parent::canForceDelete($record);
    }

    public static function getRelations(): array
    {
        return [
            CalisanlarRelationManager::class,
            RiskSekmesi::class,
            EgitimKayitlariSekmesi::class,
            SertifikalarSekmesi::class,
            IsbasiEgitimleriSekmesi::class,
            TatbikatlarRelationManager::class,
            SahaDenetimleriSekmesi::class,
            DofRaporlariSekmesi::class,
            KkdZimmetleriSekmesi::class,
            KurulToplantilariSekmesi::class,
            OlaylarSekmesi::class,
            IsKazalariSekmesi::class,
            AtamaYazilariSekmesi::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFirmas::route('/'),
            'create' => CreateFirma::route('/create'),
            'edit' => EditFirma::route('/{record}/edit'),
        ];
    }
}
