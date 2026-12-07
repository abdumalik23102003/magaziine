<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\Telegram\TelegramNotifier;
use App\Support\AfterResponse;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/**
 * Buyurtma qayerdan yaratilsa yoki o'zgarsa ham (sayt, bot, Mini App, admin) mijozga xabar boradi.
 * Xabar javobdan keyin yuboriladi; holat nusxasi olinadi, chunki bir so'rovda buyurtma yana o'zgarishi mumkin.
 */
class TelegramOrderObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(private TelegramNotifier $notifier) {}

    public function created(Order $order): void
    {
        $snapshot = clone $order->load(['items', 'user']);

        AfterResponse::run(fn () => $this->notifier->orderPlaced($snapshot), 'Telegram order notification');
    }

    public function updated(Order $order): void
    {
        if ($order->wasChanged('status')) {
            $snapshot = clone $order->load('user');

            AfterResponse::run(fn () => $this->notifier->orderStatusChanged($snapshot), 'Telegram order notification');
        }
    }
}
