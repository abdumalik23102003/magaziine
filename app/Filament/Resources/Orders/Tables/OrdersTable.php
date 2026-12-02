<?php

namespace App\Filament\Resources\Orders\Tables;

use App\Enums\OrderStatus;
use App\Filament\Resources\Orders\Actions\CourierAssignActions;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class OrdersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('Order')
                    ->formatStateUsing(fn ($state): string => 'FM-'.str_pad((string) $state, 5, '0', STR_PAD_LEFT))
                    ->sortable(),
                TextColumn::make('customer_name')
                    ->label('Customer')
                    ->searchable(),
                TextColumn::make('user.email')
                    ->label('Email')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('phone')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')
                    ->badge()
                    ->sortable(),
                TextColumn::make('courier.user.name')
                    ->label('Courier')
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('items_count')
                    ->counts('items')
                    ->label('Items'),
                TextColumn::make('total_price')
                    ->formatStateUsing(fn ($state): string => \App\Support\Money::display($state))
                    ->sortable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->options(OrderStatus::class),
            ])
            ->recordActions([
                EditAction::make(),
                \Filament\Actions\Action::make('order360')
                    ->label('Order 360')
                    ->icon('heroicon-o-eye')
                    ->url(fn (\App\Models\Order $record): string => \App\Filament\Resources\Orders\OrderResource::getUrl('360', ['record' => $record])),
                CourierAssignActions::assign(),
                CourierAssignActions::unassign(),
            ]);
    }
}
