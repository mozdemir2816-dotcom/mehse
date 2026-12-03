<?php

namespace App\Filament\Resources\Firmas\RelationManagers;

use App\Filament\Pages\SertifikaOlustur as Sayfa;
use App\Filament\Support\ImzaSecenegi;
use App\Filament\Support\PdfIndirmeSecenegi;
use App\Models\Sertifika;
use App\Support\SertifikaUretici;
use Filament\Actions\Action;
use Illuminate\Database\Eloquent\Model;

/** Firma sayfasında "Sertifikalar" sekmesi — firmaya ait tüm kayıtlar, PDF ve modül kısayolu. */
class SertifikalarSekmesi extends KayitSekmesiRelationManager
{
    protected static string $relationship = 'sertifikalar';

    protected static ?string $title = 'Sertifikalar';

    protected static function kayitModeli(): string
    {
        return Sertifika::class;
    }

    protected function modulUrl(Model $kayit): ?string
    {
        return Sayfa::getUrl(['firma' => $kayit->firma_id]);
    }

    protected function yeniUrl(): ?string
    {
        return Sayfa::getUrl(['firma' => $this->getOwnerRecord()->getKey()]);
    }

    /** @param  array<string, mixed>  $kaynak */
    protected function pdfAction(array $kaynak): Action
    {
        return Action::make('pdf')
            ->label('PDF')
            ->icon('heroicon-o-document-arrow-down')
            ->color('gray')
            ->modalHeading('Sertifika İndir (PDF)')
            ->modalSubmitActionLabel('İndir')
            ->schema([PdfIndirmeSecenegi::alan(), ImzaSecenegi::alan()])
            ->action(function (Model $r, array $data) {
                /** @var Sertifika $r */
                $r->loadMissing('firma');

                return SertifikaUretici::indir($r, ImzaSecenegi::secili($data), false, false, PdfIndirmeSecenegi::tekTekMi($data));
            });
    }
}
