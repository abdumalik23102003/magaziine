<?php

namespace App\Filament\Resources\Apartments\Pages;

use App\Filament\Concerns\TranslatesPageLabels;
use App\Filament\Resources\Apartments\ApartmentResource;
use Filament\Resources\Pages\CreateRecord;

class CreateApartment extends CreateRecord
{
    use TranslatesPageLabels;

    protected static string $resource = ApartmentResource::class;
}
