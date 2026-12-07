<?php

namespace App\Filament\Resources\Units\Pages;

use App\Filament\Concerns\TranslatesPageLabels;
use App\Filament\Resources\Units\UnitResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListUnits extends ListRecords
{
    use TranslatesPageLabels;

    protected static string $resource = UnitResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
