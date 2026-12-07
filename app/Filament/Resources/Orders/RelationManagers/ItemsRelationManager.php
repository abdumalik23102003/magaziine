<?php

namespace App\Filament\Resources\Orders\RelationManagers;

use App\Filament\Concerns\TranslatesRelationLabels;
use App\Support\Money;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ItemsRelationManager extends RelationManager
{
    use TranslatesRelationLabels;

    protected static string $relationship = 'items';

    protected static ?string $title = 'Items';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('product_name')
            ->columns([
                TextColumn::make('product_name')->label(__('Product')),
                TextColumn::make('variant_name')->label(__('Variant')),
                TextColumn::make('price')->formatStateUsing(fn ($state): string => Money::display($state)),
                TextColumn::make('quantity')->numeric(),
            ]);
    }
}
