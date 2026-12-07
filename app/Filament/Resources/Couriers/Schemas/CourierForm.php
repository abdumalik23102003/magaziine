<?php

namespace App\Filament\Resources\Couriers\Schemas;

use App\Enums\CourierVehicle;
use App\Models\Courier;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class CourierForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            // Faqat ko'rsatish uchun: hisob o'zgarmaydi.
            TextInput::make('owner_name')
                ->label(__('Hisob'))
                ->disabled()
                ->dehydrated(false)
                ->formatStateUsing(fn (?Courier $record): string => (string) ($record?->user?->name ?? '')),
            TextInput::make('phone')
                ->label(__('Telefon'))
                ->required()
                ->minLength(7)
                ->maxLength(32)
                ->regex('/^[0-9+()\-\s]+$/'),
            Select::make('vehicle')
                ->label(__('Transport'))
                ->options(CourierVehicle::class)
                ->required(),
            TextInput::make('delivery_rate')
                ->label(__('Har yetkazish uchun haq (so\'m)'))
                ->numeric()
                ->minValue(0)
                ->required(),
        ]);
    }
}
