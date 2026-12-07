<?php

namespace App\Filament\Resources\Apartments\RelationManagers;

use App\Filament\Concerns\TranslatesRelationLabels;
use App\Support\Help;
use App\Support\MapLink;
use Filament\Actions\AssociateAction;
use Filament\Actions\DissociateAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Nuqtaga biriktirilgan kuryerlar (bitta kuryer = bitta nuqta; boshqasiga biriktirilsa ko'chadi). */
class CouriersRelationManager extends RelationManager
{
    use TranslatesRelationLabels;

    protected static string $relationship = 'couriers';

    protected static ?string $title = 'Kuryerlar';

    protected static ?string $recordTitleAttribute = 'phone';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('phone')
            ->columns([
                TextColumn::make('user.name')->label(__('Ism')),
                TextColumn::make('phone')->label(__('Telefon'))->searchable()->url(fn (?string $state): ?string => MapLink::tel($state)),
                TextColumn::make('status')->label(__('Holat'))->badge(),
            ])
            ->headerActions([
                Help::action(AssociateAction::make()
                    ->label(__('Kuryer biriktirish'))
                    ->multiple()
                    ->preloadRecordSelect()
                    ->recordSelectSearchColumns(['phone']), 'couriers.attach'),
            ])
            ->recordActions([
                Help::action(DissociateAction::make(), 'couriers.detach'),
            ]);
    }
}
