<?php

namespace App\Filament\Resources\Couriers;

use App\Filament\Concerns\TranslatesResourceLabels;
use App\Filament\Resources\Couriers\Pages\EditCourier;
use App\Filament\Resources\Couriers\Pages\ListCouriers;
use App\Filament\Resources\Couriers\Schemas\CourierForm;
use App\Filament\Resources\Couriers\Tables\CouriersTable;
use App\Models\Courier;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/** Kuryerlar (admin va moderator; CourierPolicy). Yangi kuryer: telefon bo'yicha yoki taklif havolasi orqali. */
class CourierResource extends Resource
{
    use TranslatesResourceLabels;

    protected static ?string $model = Courier::class;

    protected static ?string $recordTitleAttribute = 'phone';

    protected static ?string $navigationLabel = 'Kuryerlar';

    protected static ?string $modelLabel = 'kuryer';

    protected static ?string $pluralModelLabel = 'Kuryerlar';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static ?int $navigationSort = 8;

    public static function form(Schema $schema): Schema
    {
        return CourierForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CouriersTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCouriers::route('/'),
            'edit' => EditCourier::route('/{record}/edit'),
        ];
    }
}
