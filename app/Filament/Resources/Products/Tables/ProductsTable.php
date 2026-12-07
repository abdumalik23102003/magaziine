<?php

namespace App\Filament\Resources\Products\Tables;

use App\Enums\ApprovalStatus;
use App\Filament\Resources\Products\Actions\ProductActions;
use App\Models\Product;
use App\Support\MediaPaths;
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
                    ->state(fn (Product $record): ?string => MediaPaths::absoluteUrl($record->mainImage?->url))
                    ->label(__('Rasm'))
                    ->square(),
                TextColumn::make('name')
                    ->label(__('Nomi'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('category.name')
                    ->label(__('Kategoriya'))
                    ->sortable(),
                TextColumn::make('brand.name')
                    ->label(__('Brend'))
                    ->sortable(),
                TextColumn::make('variants_count')
                    ->counts('variants')
                    ->label(__('Variantlar')),
                TextColumn::make('variants_min_price')
                    ->label(__('Narx (dan)'))
                    ->min('variants', 'price')
                    ->formatStateUsing(fn ($state): string => Money::display($state))
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('variants_sum_stock')
                    ->label(__('Qoldiq'))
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
                    ->label(__('Faol'))
                    ->boolean(),
                TextColumn::make('approval_status')
                    ->label(__('Moderatsiya'))
                    ->badge()
                    ->tooltip(fn (Product $record): ?string => $record->rejection_reason),
            ])
            ->defaultSort('id', 'desc')

            ->filters([
                SelectFilter::make('category')
                    ->label(__('Kategoriya'))
                    ->relationship('category', 'name'),
                SelectFilter::make('brand')
                    ->label(__('Brend'))
                    ->relationship('brand', 'name'),
                SelectFilter::make('approval_status')
                    ->label(__('Moderatsiya'))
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
