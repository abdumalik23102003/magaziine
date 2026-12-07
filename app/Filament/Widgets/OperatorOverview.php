<?php

namespace App\Filament\Widgets;

use App\Enums\UserRole;
use App\Services\Reporting\DashboardStatsService;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class OperatorOverview extends StatsOverviewWidget
{
    public static function canView(): bool
    {
        return (bool) auth()->user()?->hasRole(UserRole::Operator);
    }

    protected function getStats(): array
    {
        $s = app(DashboardStatsService::class)->operator();
        $avg = $s['avg_first_response_minutes'];

        return [
            Stat::make(__('Ochiq murojaatlar'), $s['open_conversations']),
            Stat::make(__('Biriktirilmagan'), $s['unassigned']),
            Stat::make(__("O'rtacha birinchi javob"), $avg === null ? '-' : __(':count daq', ['count' => $avg])),
        ];
    }
}
