<?php

namespace App\Filament\Partner\Widgets;

use App\Services\Catalog\PartnerService;
use App\Support\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class PartnerStats extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        $user = auth()->user();
        $partners = app(PartnerService::class);
        $threshold = (int) config('partner.low_stock_threshold');

        return [
            Stat::make(__('Products'), $partners->products($user)->count()),
            Stat::make(__('Awaiting moderation'), $partners->pendingCount($user)),
            Stat::make(__('Sales, last 30 days'), Money::display($partners->salesLast30Days($user)))
                ->description(__('Without cancelled orders')),
            Stat::make(__('Low stock variants'), $partners->lowStock($user, $threshold)->count())
                ->description(__('Below :threshold in stock', ['threshold' => $threshold])),
        ];
    }
}
