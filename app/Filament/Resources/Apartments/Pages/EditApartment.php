<?php

namespace App\Filament\Resources\Apartments\Pages;

use App\Filament\Concerns\TranslatesPageLabels;
use App\Filament\Resources\Apartments\ApartmentResource;
use Filament\Resources\Pages\EditRecord;

class EditApartment extends EditRecord
{
    use TranslatesPageLabels;

    protected static string $resource = ApartmentResource::class;
}
