<?php

namespace App\Filament\Pages\Concerns;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Builder;

/** Ro'yxat saralashi (filtr va qidiruv T6.4 da qo'shiladi). */
trait FiltersCashierOrders
{
    protected function applyFilters(Builder $query): void
    {
        $query->whereNotIn('status', [OrderStatus::Completed->value, OrderStatus::Cancelled->value])->latest('id');
    }
}
