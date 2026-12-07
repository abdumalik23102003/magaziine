<?php

namespace App\Filament\Widgets;

use App\Enums\UserRole;
use App\Services\Reporting\DashboardStatsService;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class ModeratorOverview extends StatsOverviewWidget
{
    public static function canView(): bool
    {
        return (bool) auth()->user()?->hasRole(UserRole::Moderator);
    }

    protected function getStats(): array
    {
        $s = app(DashboardStatsService::class)->moderator();

        return [
            Stat::make(__('Tekshiruvdagi mahsulotlar'), $s['pending_products']),
            Stat::make(__('Tekshiruvdagi postlar'), $s['pending_posts']),
            Stat::make(__('Tasdiqlangan, 7 kun'), $s['approved_7d']),
            Stat::make(__('Rad etilgan, 7 kun'), $s['rejected_7d']),
        ];
    }
}
