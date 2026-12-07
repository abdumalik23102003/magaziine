<?php

namespace App\Filament\Widgets;

use App\Enums\UserRole;
use App\Filament\Widgets\Concerns\ReadsDashboardFilters;
use Filament\Widgets\ChartWidget;

/** Soatlar bo'yicha buyurtma yuklamasi. */
class HourlyLoadChart extends ChartWidget
{
    use ReadsDashboardFilters;

    protected static ?int $sort = -1;

    protected ?string $heading = 'Soatlar bo\'yicha yuklama';

    public function getHeading(): ?string
    {
        return __('Soatlar bo\'yicha yuklama');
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
        return [
            'labels' => array_map(fn (int $h): string => sprintf('%02d', $h), range(0, 23)),
            'datasets' => [['label' => __('Buyurtmalar'), 'data' => $this->analytics()->hourlyLoad($this->periodDays(), $this->apartmentFilter()), 'backgroundColor' => '#38bdf8']],
        ];
    }

    protected function getOptions(): array
    {
        return ['plugins' => ['legend' => ['display' => false]]];
    }
}
