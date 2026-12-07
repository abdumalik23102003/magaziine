<?php

namespace App\Filament\Widgets;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Filament\Widgets\Concerns\ReadsDashboardFilters;
use Filament\Widgets\ChartWidget;

/** Buyurtmalar holatlar bo'yicha (ustun diagramma). */
class OrderStatusChart extends ChartWidget
{
    use ReadsDashboardFilters;

    protected static ?int $sort = -1;

    protected ?string $heading = 'Buyurtmalar holati';

    public function getHeading(): ?string
    {
        return __('Buyurtmalar holati');
    }

    protected ?string $maxHeight = '260px';

    public static function canView(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->isAdmin() || $user?->hasRole(UserRole::Operator));
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $counts = $this->analytics()->ordersByStatus($this->periodDays(), $this->apartmentFilter());

        return [
            'labels' => array_map(fn (string $value): string => OrderStatus::from($value)->label(), array_keys($counts)),
            'datasets' => [['label' => __('Buyurtmalar'), 'data' => array_values($counts), 'backgroundColor' => '#f59e0b']],
        ];
    }

    protected function getOptions(): array
    {
        return ['plugins' => ['legend' => ['display' => false]]];
    }
}
