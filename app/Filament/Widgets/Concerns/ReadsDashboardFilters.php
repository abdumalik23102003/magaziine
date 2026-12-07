<?php

namespace App\Filament\Widgets\Concerns;

use App\Services\Reporting\SalesAnalytics;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

/** Dashboard sahifasidagi "davr" va "punkt" filtrlarini widgetlarga yetkazadi. */
trait ReadsDashboardFilters
{
    use InteractsWithPageFilters;

    protected function periodDays(): int
    {
        $days = (int) ($this->pageFilters['period'] ?? 30);

        return in_array($days, SalesAnalytics::PERIODS, true) ? $days : 30;
    }

    protected function apartmentFilter(): ?int
    {
        $id = $this->pageFilters['apartment_id'] ?? null;

        return $id ? (int) $id : null;
    }

    protected function analytics(): SalesAnalytics
    {
        return app(SalesAnalytics::class);
    }
}
