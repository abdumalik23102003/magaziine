<?php

namespace App\Filament\Widgets;

use App\Enums\UserRole;
use App\Filament\Widgets\Concerns\ReadsDashboardFilters;
use Filament\Widgets\ChartWidget;

/** Kunlik sotuv chizig'i, o'tgan davr bilan. */
class SalesTrendChart extends ChartWidget
{
    use ReadsDashboardFilters;

    protected static ?int $sort = -2;

    protected ?string $heading = 'Kunlik sotuv';

    public function getHeading(): ?string
    {
        return __('Kunlik sotuv');
    }

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '300px';

    public static function canView(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->isAdmin() || $user?->hasRole(UserRole::Moderator));
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $data = $this->analytics()->dailySales($this->periodDays(), $this->apartmentFilter());

        return [
            'labels' => $data['labels'],
            'datasets' => [
                ['label' => __('Shu davr'), 'data' => $data['current'], 'borderColor' => '#f59e0b', 'backgroundColor' => 'rgba(245,158,11,.15)', 'fill' => true, 'tension' => .3],
                ['label' => __("O'tgan davr"), 'data' => $data['previous'], 'borderColor' => '#9ca3af', 'borderDash' => [5, 5], 'fill' => false, 'tension' => .3],
            ],
        ];
    }
}
