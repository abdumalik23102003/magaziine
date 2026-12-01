<?php

namespace App\Filament\Resources\Couriers\Pages;

use App\Filament\Resources\Couriers\Actions\CourierActions;
use App\Filament\Resources\Couriers\CourierResource;
use Filament\Resources\Pages\ListRecords;

class ListCouriers extends ListRecords
{
    protected static string $resource = CourierResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CourierActions::invite(),
            CourierActions::addByPhone(),
        ];
    }
}
