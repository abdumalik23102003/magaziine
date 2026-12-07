<?php

namespace App\Filament\Pages;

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

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('period')
                ->label('Davr')
                ->options(collect(SalesAnalytics::PERIODS)->mapWithKeys(fn (int $d): array => [$d => $d.' kun'])->all())
                ->default(30)
                ->native(false)
                ->selectablePlaceholder(false),
            Select::make('apartment_id')
                ->label('Punkt')
                ->options(fn (): array => Apartment::query()->orderBy('name')->pluck('name', 'id')->all())
                ->placeholder('Hamma punkt')
                ->native(false)
                ->visible(fn (): bool => (bool) auth()->user()?->isAdmin()),
        ]);
    }
}
