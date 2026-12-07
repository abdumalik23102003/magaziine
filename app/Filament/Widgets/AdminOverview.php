<?php

namespace App\Filament\Widgets;

use App\Enums\UserRole;
use App\Services\Reporting\DashboardStatsService;
use App\Support\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Admin dashboardi: bitta qator ko'rsatkich (avval ShopStats bilan takrorlanardi). */
class AdminOverview extends StatsOverviewWidget
{
    /** Umumiy raqamlar tez o'zgarmaydi: har 5 soniyada (Filament odatiy) so'rov yubormaslik uchun. */
    protected ?string $pollingInterval = '60s';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->hasRole(UserRole::Admin);
    }

    protected function getStats(): array
    {
        $s = app(DashboardStatsService::class)->admin();

        return [
            Stat::make(__('Buyurtmalar'), $s['orders'])->description(__('Kutilayotgan: :count', ['count' => $s['pending_orders'] ?? 0])),
            Stat::make(__('Tushum'), Money::display($s['sales']))->description(__('Bekor qilinganlarsiz')),
            Stat::make(__('Tugagan variantlar'), $s['out_of_stock'] ?? 0)->color(($s['out_of_stock'] ?? 0) > 0 ? 'danger' : 'gray'),
            Stat::make(__('Foydalanuvchilar'), $s['users']),
            Stat::make(__('Moderatsiya navbati'), $s['queue']),
            Stat::make(__('Ochiq murojaatlar'), $s['open_conversations']),
        ];
    }
}
