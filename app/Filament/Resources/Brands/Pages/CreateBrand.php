<?php

namespace App\Filament\Resources\Brands\Pages;

use App\Filament\Concerns\TranslatesPageLabels;
use App\Filament\Resources\Brands\BrandResource;
use Filament\Resources\Pages\CreateRecord;

class CreateBrand extends CreateRecord
{
    use TranslatesPageLabels;

    protected static string $resource = BrandResource::class;
}
