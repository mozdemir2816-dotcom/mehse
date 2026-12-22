<?php

namespace App\Filament\Resources\Firmas\Pages;

use App\Filament\Resources\Firmas\FirmaResource;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Enums\Width;

class CreateFirma extends CreateRecord
{
    use \App\Filament\Concerns\KaydetUstte;

    protected Width|string|null $maxContentWidth = Width::Full;

    protected function getHeaderActions(): array
    {
        return [$this->ustKaydet()];
    }

    protected static string $resource = FirmaResource::class;

    /**
     * Profilim > Pazarlama "Firmaya Dönüştür" kısayolundan gelen aday firma
     * bilgilerini forma ön-doldurur (diğer alan varsayılanları bozulmadan).
     */
    protected function fillForm(): void
    {
        parent::fillForm();

        if ($veri = session()->pull('aday_firma_donusum')) {
            $this->form->fillPartially($veri, array_keys($veri));
        }
    }

    /**
     * [UX6] Yeni firma oluşturulduğunda oturumdaki aktif firmayı otomatik seç;
     * uzman diğer tüm modüllere geçtiğinde firmayı yeniden aramak zorunda kalmaz.
     */
    protected function afterCreate(): void
    {
        if ($this->record?->getKey()) {
            \App\Support\KomutaFirma::sec((int) $this->record->getKey());
        }
    }
}
