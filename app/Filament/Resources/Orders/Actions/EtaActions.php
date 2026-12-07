<?php

namespace App\Filament\Resources\Orders\Actions;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\Orders\EtaService;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

class EtaActions
{
    public static function change(): Action
    {
        return Action::make('changeEta')
            ->label(__('Yetib borish vaqti'))
            ->icon('heroicon-o-clock')
            ->color('gray')
            ->schema([
                TextInput::make('minutes')->label(__('Hozirdan necha daqiqada'))->integer()->minValue(1)->maxValue(1440)->default(30)->required(),
                TextInput::make('reason')->label(__('Sabab'))->required()->maxLength(200),
            ])
            ->visible(fn (?Order $record): bool => $record !== null
                && ! $record->status->isFinal()
                && $record->status !== OrderStatus::Delivered
                && (bool) auth()->user()?->can('assignCourier', Order::class))
            ->action(function (Order $record, array $data): void {
                abort_unless((bool) auth()->user()?->can('assignCourier', Order::class), 403);

                try {
                    app(EtaService::class)->set($record, (int) $data['minutes'], auth()->user(), $data['reason'] ?? null);
                } catch (ValidationException $e) {
                    Notification::make()->title(__((string) collect($e->errors())->flatten()->first()))->danger()->send();

                    return;
                }

                Notification::make()->title(__('Vaqt yangilandi'))->success()->send();
            });
    }
}
