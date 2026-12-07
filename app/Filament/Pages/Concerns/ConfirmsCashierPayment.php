<?php

namespace App\Filament\Pages\Concerns;

use App\Models\Order;
use App\Services\Orders\CashierService;
use App\Support\Help;
use Filament\Actions\Action;

/** "Summani tasdiqlash": kuryer "pul olindi" bosgandan keyin kassir tasdiqlaydi. */
trait ConfirmsCashierPayment
{
    public function confirmAction(): Action
    {
        return Action::make('confirm')
            ->tooltip(Help::tip('cashier.confirm'))
            ->label(__('Tasdiqlash'))
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading(__('Pul olinganini tasdiqlaysizmi?'))
            ->modalDescription(__('Buyurtma yakunlanadi, summa kuryer qarziga, yetkazish haqi kuryer hisobiga yoziladi.'))
            ->action(function (array $arguments): void {
                abort_unless($this->canHandle(), 403);

                $order = Order::query()->findOrFail((int) ($arguments['order'] ?? 0));
                $this->runMoney(fn () => app(CashierService::class)->confirm($order, auth()->user()), 'Tasdiqlandi');
            });
    }
}
