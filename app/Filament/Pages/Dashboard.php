<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\TranslatesPageLabels;
use App\Models\Apartment;
use App\Services\Reporting\SalesAnalytics;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Schema;

/** Boshqaruv paneli: davr (7/30/90 kun) va punkt filtri; widgetlar filtrlarni `pageFilters` orqali oladi. */
class Dashboard extends BaseDashboard
{
    use HasFiltersForm;
    use TranslatesPageLabels;

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('period')
                ->label(__('Davr'))
                ->options(collect(SalesAnalytics::PERIODS)->mapWithKeys(fn (int $d): array => [$d => __(':count kun', ['count' => $d])])->all())
                ->default(30)
                ->native(false)
                ->selectablePlaceholder(false),
            Select::make('apartment_id')
                ->label(__('Punkt'))
                ->options(fn (): array => Apartment::query()->orderBy('name')->pluck('name', 'id')->all())
                ->placeholder(__('Hamma punkt'))
                ->native(false)
                ->visible(fn (): bool => (bool) auth()->user()?->isAdmin()),
        ]);
    }
}
