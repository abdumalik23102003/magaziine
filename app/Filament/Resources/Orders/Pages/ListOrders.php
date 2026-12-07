<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Concerns\TranslatesPageLabels;
use App\Filament\Resources\Orders\OrderResource;
use Filament\Resources\Pages\ListRecords;

class ListOrders extends ListRecords
{
    use TranslatesPageLabels;

    protected static string $resource = OrderResource::class;
}
