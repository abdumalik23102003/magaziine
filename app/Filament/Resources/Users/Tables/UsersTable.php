<?php

namespace App\Filament\Resources\Users\Tables;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\MapLink;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('email')->searchable()->placeholder(__('No email')),
                TextColumn::make('sign_in_methods')
                    ->label(__('Sign-in'))
                    ->badge()
                    ->state(fn (User $record): array => self::signInMethods($record)),
                TextColumn::make('phone')->placeholder('-')->url(fn (?string $state): ?string => MapLink::tel($state)),
                TextColumn::make('role')->badge()->sortable(),
                IconColumn::make('is_active')->label(__('Active'))->boolean(),
                TextColumn::make('orders_count')->counts('orders')->label(__('Orders'))->sortable(),
                TextColumn::make('created_at')->label(__('Joined'))->dateTime()->sortable(),
            ])
            ->modifyQueryUsing(fn ($query) => $query->with('socialAccounts'))
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('role')->options(UserRole::class),
                TernaryFilter::make('is_active')->label(__('Active')),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    /** @return list<string> foydalanuvchi qaysi usullar bilan kira oladi */
    private static function signInMethods(User $user): array
    {
        $methods = [];

        if ($user->email !== null) {
            $methods[] = __('Password / email code');
        }

        if ($user->telegram_id !== null) {
            $methods[] = 'Telegram';
        }

        foreach ($user->socialAccounts as $account) {
            $methods[] = ucfirst($account->provider);
        }

        return $methods;
    }
}
