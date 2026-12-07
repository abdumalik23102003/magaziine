<?php

namespace App\Filament\Resources\Orders\Tables;

use App\Enums\OrderStatus;
use App\Filament\Resources\Orders\Actions\CourierAssignActions;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Support\MapLink;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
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
                    ->label('Buyurtma')
                    ->formatStateUsing(fn ($state): string => 'FM-'.str_pad((string) $state, 5, '0', STR_PAD_LEFT))
                    ->sortable(),
                TextColumn::make('customer_name')
                    ->label('Mijoz')
                    ->searchable(),
                TextColumn::make('user.email')
                    ->label('Email')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('phone')
                    ->label('Telefon')
                    ->url(fn (?string $state): ?string => MapLink::tel($state))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')
                    ->label('Holat')
                    ->badge()
                    ->sortable(),
                TextColumn::make('courier.user.name')
                    ->label('Kuryer')
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('items_count')
                    ->counts('items')
                    ->label('Mahsulotlar'),
                TextColumn::make('total_price')
                    ->label('Jami')
                    ->formatStateUsing(fn ($state): string => Money::display($state))
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Sana')
                    ->dateTime()
                    ->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->label('Holat')
                    ->options(OrderStatus::class),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([
                    Action::make('order360')
                        ->label('Order 360')
                        ->icon('heroicon-o-eye')
                        ->url(fn (Order $record): string => OrderResource::getUrl('360', ['record' => $record])),
                    CourierAssignActions::assign(),
                    CourierAssignActions::unassign(),
                ]),
            ]);
    }
}
