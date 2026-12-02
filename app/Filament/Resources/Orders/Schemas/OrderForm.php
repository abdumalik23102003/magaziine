<?php

namespace App\Filament\Resources\Orders\Schemas;

use App\Enums\OrderStatus;
use App\Models\Order;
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
                    ->helperText('Bekor qilinsa, mahsulotlar ombor qoldig\'iga qaytadi. Bekor qilingan yoki yakunlangan buyurtmani qayta ochib bo\'lmaydi.'),
                TextInput::make('customer_name')->disabled(),
                TextInput::make('phone')->disabled(),
                TextInput::make('delivery_method')->disabled(),
                TextInput::make('payment_method')->disabled(),
                TextInput::make('address')->disabled()->columnSpanFull(),
                TextInput::make('delivery_lat')->label('Latitude')->disabled(),
                TextInput::make('delivery_lng')->label('Longitude')->disabled(),
                TextInput::make('delivery_entrance')->label('Entrance')->disabled(),
                TextInput::make('delivery_floor')->label('Floor')->disabled(),
                Textarea::make('note')->disabled()->columnSpanFull(),
                TextInput::make('subtotal')->suffix(\App\Support\Money::suffix())->disabled(),
                TextInput::make('tax')->suffix(\App\Support\Money::suffix())->disabled(),
                TextInput::make('delivery_fee')->suffix(\App\Support\Money::suffix())->disabled(),
                TextInput::make('total_price')->suffix(\App\Support\Money::suffix())->disabled(),
            ]);
    }
}
