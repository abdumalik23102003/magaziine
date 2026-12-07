<?php

namespace App\Filament\Resources\Units\Pages;

use App\Filament\Concerns\TranslatesPageLabels;
use App\Filament\Resources\Units\UnitResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditUnit extends EditRecord
{
    use TranslatesPageLabels;

    protected static string $resource = UnitResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
