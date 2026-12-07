<?php

namespace App\Filament\Resources\Categories\Pages;

use App\Filament\Concerns\TranslatesPageLabels;
use App\Filament\Resources\Categories\CategoryResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCategory extends CreateRecord
{
    use TranslatesPageLabels;

    protected static string $resource = CategoryResource::class;
}
