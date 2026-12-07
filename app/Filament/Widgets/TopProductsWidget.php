<?php

namespace App\Filament\Widgets;

use App\Enums\UserRole;
use App\Filament\Widgets\Concerns\ReadsDashboardFilters;
use App\Support\Money;
use Filament\Widgets\Widget;

/** Davrdagi eng ko'p sotilgan 5 tovar. */
class TopProductsWidget extends Widget
{
    use ReadsDashboardFilters;

    protected static ?int $sort = 0;

    protected string $view = 'filament.widgets.top-products';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->hasRole(UserRole::Admin, UserRole::Moderator);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'products' => array_map(
                fn (array $p): array => [...$p, 'revenue_label' => Money::display($p['revenue'])],
                $this->analytics()->topProducts($this->periodDays(), $this->apartmentFilter()),
            ),
        ];
    }
}
