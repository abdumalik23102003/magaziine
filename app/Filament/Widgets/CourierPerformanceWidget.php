<?php

namespace App\Filament\Widgets;

use App\Enums\UserRole;
use App\Filament\Widgets\Concerns\ReadsDashboardFilters;
use Filament\Widgets\Widget;

/** Kuryerlar samaradorligi: yetkazish soni va o'rtacha vaqt. */
class CourierPerformanceWidget extends Widget
{
    use ReadsDashboardFilters;

    protected static ?int $sort = 0;

    protected string $view = 'filament.widgets.courier-performance';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->hasRole(UserRole::Admin, UserRole::Operator);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return ['couriers' => $this->analytics()->courierPerformance($this->periodDays(), $this->apartmentFilter())];
    }
}
