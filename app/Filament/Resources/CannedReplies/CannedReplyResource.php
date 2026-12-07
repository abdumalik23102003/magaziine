<?php

namespace App\Filament\Resources\CannedReplies;

use App\Filament\Concerns\TranslatesResourceLabels;
use App\Filament\Resources\CannedReplies\Pages\ManageCannedReplies;
use App\Models\CannedReply;
use App\Support\Staff;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class CannedReplyResource extends Resource
{
    use TranslatesResourceLabels;

    protected static ?string $model = CannedReply::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-bolt';

    protected static ?string $navigationLabel = 'Tayyor javoblar';

    protected static ?int $navigationSort = 6;

    public static function canViewAny(): bool
    {
        return Staff::isOperator(auth()->user());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('locale')->label(__('Til'))->options(array_combine(CannedReply::LOCALES, ['UZ', 'RU', 'EN']))->default('uz')->required(),
            TextInput::make('title')->label(__('Sarlavha'))->required()->maxLength(120),
            Textarea::make('body')->label(__('Matn'))->required()->maxLength((int) config('support.max_length'))->rows(4),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('locale')->label(__('Til'))->badge()->formatStateUsing(fn (string $state) => strtoupper($state)),
                TextColumn::make('title')->label(__('Sarlavha'))->searchable(),
                TextColumn::make('body')->label(__('Matn'))->limit(70),
            ])
            ->filters([
                SelectFilter::make('locale')->label(__('Til'))->options(array_combine(CannedReply::LOCALES, ['UZ', 'RU', 'EN'])),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCannedReplies::route('/')];
    }
}
