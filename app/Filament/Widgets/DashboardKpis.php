<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\ReadsDashboardFilters;
use App\Support\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Asosiy 4 raqam: bugun, kechaga solishtirib. */
class DashboardKpis extends StatsOverviewWidget
{
    use ReadsDashboardFilters;

    protected static ?int $sort = -3;

    protected ?string $pollingInterval = '60s';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->isStaff();
    }

    protected function getStats(): array
    {
        $k = $this->analytics()->kpis($this->apartmentFilter());

        return [
            $this->stat('Bugungi sotuv', Money::display($k['sales']), $k['sales'], $k['previous_sales']),
            $this->stat('Bugungi buyurtmalar', (string) $k['orders'], $k['orders'], $k['previous_orders']),
            $this->stat("O'rtacha chek", Money::display($k['average_check']), $k['average_check'], $k['previous_average_check']),
            Stat::make('Faol kuryerlar', $k['couriers_on_shift'].' / '.$k['couriers_total'])->description('Smenada / jami'),
        ];
    }

    private function stat(string $label, string $value, int $now, int $before): Stat
    {
        $stat = Stat::make($label, $value);

        if ($before === 0) {
            return $stat->description('Kecha: 0');
        }

        $change = (int) round(($now - $before) / $before * 100);

        return $stat
            ->description(($change >= 0 ? '+' : '').$change.'% kechaga nisbatan')
            ->descriptionIcon($change >= 0 ? 'heroicon-m-arrow-trending-up' : 'heroicon-m-arrow-trending-down')
            ->color($change >= 0 ? 'success' : 'danger');
    }
}
