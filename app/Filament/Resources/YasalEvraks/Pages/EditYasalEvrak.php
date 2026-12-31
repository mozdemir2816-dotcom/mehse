<?php

namespace App\Filament\Resources\YasalEvraks\Pages;

use App\Filament\Resources\YasalEvraks\YasalEvrakResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditYasalEvrak extends EditRecord
{
    protected static string $resource = YasalEvrakResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
