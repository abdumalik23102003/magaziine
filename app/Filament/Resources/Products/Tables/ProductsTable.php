<?php

namespace App\Filament\Resources\Products\Tables;

use App\Enums\ApprovalStatus;
use App\Filament\Resources\Products\Actions\ProductActions;
use App\Models\Product;
use App\Support\Money;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class ProductsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('mainImage.url')
                    ->label('Rasm')
                    ->square(),
                TextColumn::make('name')
                    ->label('Nomi')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('category.name')
                    ->label('Kategoriya')
                    ->sortable(),
                TextColumn::make('brand.name')
                    ->label('Brend')
                    ->sortable(),
                TextColumn::make('variants_count')
                    ->counts('variants')
                    ->label('Variantlar'),
                TextColumn::make('variants_min_price')
                    ->label('Narx (dan)')
                    ->min('variants', 'price')
                    ->formatStateUsing(fn ($state): string => Money::display($state))
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('variants_sum_stock')
                    ->label('Qoldiq')
                    ->sum('variants', 'stock')
                    ->numeric(decimalPlaces: 0)
                    ->badge()
                    ->color(fn ($state): string => match (true) {
                        (float) $state < 1 => 'danger',
                        (float) $state < 5 => 'warning',
                        default => 'success',
                    })
                    ->sortable(),
                IconColumn::make('is_active')
                    ->label('Faol')
                    ->boolean(),
                TextColumn::make('approval_status')
                    ->label('Moderatsiya')
                    ->badge()
                    ->tooltip(fn (Product $record): ?string => $record->rejection_reason),
            ])
            ->defaultSort('id', 'desc')

            ->filters([
                SelectFilter::make('category')
                    ->label('Kategoriya')
                    ->relationship('category', 'name'),
                SelectFilter::make('brand')
                    ->label('Brend')
                    ->relationship('brand', 'name'),
                SelectFilter::make('approval_status')
                    ->label('Moderatsiya')
                    ->options(ApprovalStatus::class),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ProductActions::approve(),
                ProductActions::reject(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                ]),
            ]);
    }
}
