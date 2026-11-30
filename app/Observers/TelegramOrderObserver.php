<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\Telegram\TelegramNotifier;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Buyurtma qayerdan yaratilsa yoki o'zgarsa ham (sayt, bot, Mini App, admin) mijozga xabar boradi. */
class TelegramOrderObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(private TelegramNotifier $notifier) {}

    public function created(Order $order): void
    {
        $this->quietly(fn () => $this->notifier->orderPlaced($order->load(['items', 'user'])));
    }

    public function updated(Order $order): void
    {
        if ($order->wasChanged('status')) {
            $this->quietly(fn () => $this->notifier->orderStatusChanged($order->load('user')));
        }
    }

    /** Xabar yuborilmasa ham buyurtma jarayoni to'xtamaydi. */
    private function quietly(callable $send): void
    {
        try {
            $send();
        } catch (Throwable $e) {
            Log::warning('Telegram order notification failed: '.$e::class);
        }
    }
}
