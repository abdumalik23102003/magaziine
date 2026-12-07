<?php

namespace App\Filament\Resources\Orders\Schemas;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Support\MapLink;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class OrderForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('status')
                    ->options(OrderStatus::class)
                    ->required()
                    ->disabled(fn (?Order $record): bool => $record?->status?->isFinal() === true)
                    ->helperText(__('Bekor qilinsa, mahsulotlar ombor qoldig\'iga qaytadi. Bekor qilingan yoki yakunlangan buyurtmani qayta ochib bo\'lmaydi.')),
                TextInput::make('customer_name')->disabled(),
                TextInput::make('phone')->disabled()
                    ->suffixAction(Action::make('call')->label(__('Qo\'ng\'iroq qilish'))->icon('heroicon-o-phone')
                        ->url(fn (?Order $record): ?string => MapLink::tel($record?->phone))
                        ->visible(fn (?Order $record): bool => MapLink::tel($record?->phone) !== null)),
                TextInput::make('delivery_method')->disabled(),
                TextInput::make('payment_method')->disabled(),
                TextInput::make('address')->disabled()->columnSpanFull()
                    ->suffixAction(Action::make('map')->label(__('Yandex Xaritada ochish'))->icon('heroicon-o-map-pin')
                        ->url(fn (?Order $record): ?string => $record?->map_url ?? MapLink::search($record?->address), shouldOpenInNewTab: true)
                        ->visible(fn (?Order $record): bool => ($record?->map_url ?? MapLink::search($record?->address)) !== null)),
                TextInput::make('delivery_lat')->label(__('Latitude'))->disabled(),
                TextInput::make('delivery_lng')->label(__('Longitude'))->disabled(),
                TextInput::make('delivery_entrance')->label(__('Entrance'))->disabled(),
                TextInput::make('delivery_floor')->label(__('Floor'))->disabled(),
                Textarea::make('note')->disabled()->columnSpanFull(),
                TextInput::make('subtotal')->suffix(Money::suffix())->disabled(),
                TextInput::make('tax')->suffix(Money::suffix())->disabled(),
                TextInput::make('delivery_fee')->suffix(Money::suffix())->disabled(),
                TextInput::make('total_price')->suffix(Money::suffix())->disabled(),
            ]);
    }
}
