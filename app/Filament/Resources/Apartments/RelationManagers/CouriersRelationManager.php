<?php

namespace App\Filament\Resources\Apartments\RelationManagers;

use Filament\Actions\AssociateAction;
use Filament\Actions\DissociateAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Nuqtaga biriktirilgan kuryerlar (bitta kuryer = bitta nuqta; boshqasiga biriktirilsa ko'chadi). */
class CouriersRelationManager extends RelationManager
{
    protected static string $relationship = 'couriers';

    protected static ?string $title = 'Kuryerlar';

    protected static ?string $recordTitleAttribute = 'phone';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('phone')
            ->columns([
                TextColumn::make('user.name')->label('Ism'),
                TextColumn::make('phone')->label('Telefon')->searchable(),
                TextColumn::make('status')->label('Holat')->badge(),
            ])
            ->headerActions([
                AssociateAction::make()
                    ->preloadRecordSelect()
                    ->recordSelectSearchColumns(['phone']),
            ])
            ->recordActions([
                DissociateAction::make(),
            ]);
    }
}
