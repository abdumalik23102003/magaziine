<?php

namespace App\Filament\Partner\Resources\Products\Pages;

use App\Filament\Concerns\TranslatesPageLabels;
use App\Filament\Partner\Resources\Products\ProductResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProducts extends ListRecords
{
    use TranslatesPageLabels;

    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
