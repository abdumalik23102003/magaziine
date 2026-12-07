<?php

namespace App\Filament\Widgets;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Services\Couriers\CourierBalances;
use App\Support\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Admin dashboardi: hozirgi holat (yo'ldagi buyurtmalar, kuryerlar, kassaga qarz). Umumiy statistika AdminOverview da. */
class OperationsOverview extends StatsOverviewWidget
{
    protected static ?int $sort = -1;

    protected ?string $heading = 'Hozir';

    protected function getHeading(): ?string
    {
        return __('Hozir');
    }

    protected ?string $pollingInterval = '30s';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->hasRole(UserRole::Admin);
    }

    protected function getStats(): array
    {
        $byStatus = Order::query()
            ->whereIn('status', [OrderStatus::Ready->value, OrderStatus::Assigned->value, OrderStatus::OnTheWay->value, OrderStatus::Arrived->value])
            ->selectRaw('status, COUNT(*) as n')
            ->groupBy('status')
            ->pluck('n', 'status');
        $cash = app(CourierBalances::class)->cashierStats();

        return [
            Stat::make(__('Kuryer kutayotgan'), (int) ($byStatus[OrderStatus::Ready->value] ?? 0))
                ->description(__('Tayyor, kuryer olmagan'))
                ->color(($byStatus[OrderStatus::Ready->value] ?? 0) > 0 ? 'warning' : 'gray'),
            Stat::make(__("Yo'lda"), (int) ($byStatus[OrderStatus::Assigned->value] ?? 0) + (int) ($byStatus[OrderStatus::OnTheWay->value] ?? 0) + (int) ($byStatus[OrderStatus::Arrived->value] ?? 0))
                ->description(__('Kuryer qo\'lidagi buyurtmalar')),
            Stat::make(__('Smenadagi kuryerlar'), $cash['on_shift'].' / '.$cash['couriers']),
            Stat::make(__('Kuryerlarning kassaga qarzi'), Money::display($cash['debt']))
                ->description(__('Qabul qilinmagan smenalar: :count', ['count' => $cash['to_settle']]))
                ->color((float) $cash['debt'] > 0 ? 'danger' : 'gray'),
        ];
    }
}
