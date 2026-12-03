<?php

namespace App\Filament\Resources\Apartments\RelationManagers;

use App\Support\Money;
use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Nuqtadagi mahsulotlar: qoldiq (bo'sh = umumiy) va ixtiyoriy narx (bo'sh = umumiy narx). */
class ProductsRelationManager extends RelationManager
{
    protected static string $relationship = 'products';

    protected static ?string $title = 'Mahsulotlar';

    protected static ?string $recordTitleAttribute = 'name';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')->label('Nomi')->searchable(),
                TextColumn::make('pivot.stock')->label('Qoldiq')->placeholder('umumiy'),
                TextColumn::make('pivot.price')->label('Narx')
                    ->formatStateUsing(fn ($state): string => $state === null ? 'umumiy' : Money::display($state)),
            ])
            ->headerActions([
                AttachAction::make()
                    ->preloadRecordSelect()
                    ->recordSelectSearchColumns(['name'])
                    ->schema(fn (AttachAction $action): array => [
                        $action->getRecordSelect(),
                        TextInput::make('stock')->label('Qoldiq')->numeric()->integer()->minValue(0),
                        TextInput::make('price')->label('Narx')->numeric()->minValue(0)->suffix(Money::suffix()),
                    ]),
            ])
            ->recordActions([
                DetachAction::make(),
            ]);
    }
}
