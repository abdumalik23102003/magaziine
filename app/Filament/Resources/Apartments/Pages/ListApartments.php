<?php

namespace App\Filament\Resources\Apartments\Pages;

use App\Filament\Concerns\TranslatesPageLabels;
use App\Filament\Resources\Apartments\ApartmentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListApartments extends ListRecords
{
    use TranslatesPageLabels;

    protected static string $resource = ApartmentResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
