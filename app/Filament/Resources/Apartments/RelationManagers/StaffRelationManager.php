<?php

namespace App\Filament\Resources\Apartments\RelationManagers;

use App\Support\Help;
use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Nuqtaga biriktirilgan xodimlar (admin/moderator/operator). */
class StaffRelationManager extends RelationManager
{
    protected static string $relationship = 'staff';

    protected static ?string $title = 'Xodimlar';

    protected static ?string $recordTitleAttribute = 'name';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')->label('Ism')->searchable(),
                TextColumn::make('email')->label('Email')->searchable(),
                TextColumn::make('role')->label('Rol')->badge(),
            ])
            ->headerActions([
                Help::action(AttachAction::make()
                    ->label('Xodim biriktirish')
                    ->multiple()
                    ->preloadRecordSelect()
                    ->recordSelectSearchColumns(['name', 'email'])
                    ->recordSelectOptionsQuery(fn (Builder $query) => $query->whereIn('role', ['admin', 'moderator', 'operator'])->where('is_active', true)), 'staff.attach'),
            ])
            ->recordActions([
                Help::action(DetachAction::make(), 'staff.detach'),
            ]);
    }
}
