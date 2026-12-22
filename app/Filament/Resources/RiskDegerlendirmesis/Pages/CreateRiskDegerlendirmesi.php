<?php

namespace App\Filament\Resources\RiskDegerlendirmesis\Pages;

use App\Filament\Resources\RiskDegerlendirmesis\RiskDegerlendirmesiResource;
use Filament\Resources\Pages\CreateRecord;

class CreateRiskDegerlendirmesi extends CreateRecord
{
    use \App\Filament\Concerns\KaydetUstte;

    protected function getHeaderActions(): array
    {
        return [$this->ustKaydet()];
    }

    protected static string $resource = RiskDegerlendirmesiResource::class;

    public static function canAccess(array $parameters = []): bool
    {
        return parent::canAccess($parameters) && ! (\Filament\Facades\Filament::auth()->user()?->hekimMi() ?? false);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->record]);
    }
}
