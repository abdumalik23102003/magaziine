<?php

namespace App\Filament\Resources\Units\Pages;

use App\Filament\Concerns\TranslatesPageLabels;
use App\Filament\Resources\Units\UnitResource;
use Filament\Resources\Pages\CreateRecord;

class CreateUnit extends CreateRecord
{
    use TranslatesPageLabels;

    protected static string $resource = UnitResource::class;
}
