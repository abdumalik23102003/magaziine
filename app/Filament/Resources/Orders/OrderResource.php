<?php

namespace App\Filament\Resources\Orders;

use App\Filament\Concerns\TranslatesResourceLabels;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\Order360;
use App\Filament\Resources\Orders\RelationManagers\ItemsRelationManager;
use App\Filament\Resources\Orders\Schemas\OrderForm;
use App\Filament\Resources\Orders\Tables\OrdersTable;
use App\Models\Order;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class OrderResource extends Resource
{
    use TranslatesResourceLabels;

    protected static ?string $model = Order::class;

    protected static ?string $navigationLabel = 'Buyurtmalar';

    protected static ?string $modelLabel = 'buyurtma';

    protected static ?string $pluralModelLabel = 'Buyurtmalar';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    public static function form(Schema $schema): Schema
    {
        return OrderForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return OrdersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            ItemsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'edit' => EditOrder::route('/{record}/edit'),
            '360' => Order360::route('/{record}/360'),
        ];
    }

    /** Buyurtmalar mijozlardan keladi, admin qo'lda yaratmaydi. */
    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = Order::query()->where('status', 'pending')->count();

        return $pending > 0 ? (string) $pending : null;
    }
}
