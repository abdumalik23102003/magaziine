<?php

namespace App\Filament\Resources\Couriers\Tables;

use App\Enums\CourierStatus;
use App\Filament\Resources\Couriers\Actions\CourierActions;
use App\Support\MapLink;
use App\Support\Money;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class CouriersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('user.name')->label(__('Kuryer'))->searchable()->sortable(),
                TextColumn::make('phone')->label(__('Telefon'))->searchable()->url(fn (?string $state): ?string => MapLink::tel($state)),
                TextColumn::make('vehicle')->label(__('Transport'))->badge(),
                TextColumn::make('status')->label(__('Holat'))->badge()->sortable(),
                IconColumn::make('on_shift')->label(__('Smenada'))->boolean(),
                TextColumn::make('delivery_rate')->label(__('Yetkazish haqi'))->formatStateUsing(fn ($state): string => Money::display($state))->sortable(),
                TextColumn::make('orders_count')->counts('orders')->label(__('Buyurtmalar'))->sortable(),
                TextColumn::make('created_at')->label(__("Qo'shilgan"))->dateTime()->sortable(),
            ])
            ->modifyQueryUsing(fn ($query) => $query->with('user'))
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('status')->label(__('Holat'))->options(CourierStatus::class),
                TernaryFilter::make('on_shift')->label(__('Smenada')),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([
                    CourierActions::block(),
                    CourierActions::unblock(),
                    CourierActions::remove(),
                ]),
            ]);
    }
}
