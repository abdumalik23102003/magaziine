<?php

namespace App\Services\Telegram;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Support\Facades\Cache;

/** Kuryerga botdan xabar: biriktirilgan buyurtma o'zgardi. (Kuryer Mini App si 4-fazada, hozircha oddiy matn.) */
class CourierOrderNotifier
{
    /** Kuryer qo'lida bo'lgan holatlar. */
    private const ACTIVE = [OrderStatus::Assigned, OrderStatus::OnTheWay, OrderStatus::Arrived];

    public function __construct(private BotApi $api, private TelegramNotifier $notifier) {}

    public function orderChanged(Order $order): void
    {
        if ($order->courier_id === null || ! in_array($order->status, self::ACTIVE, true)) {
            return;
        }

        $user = $order->courier()->with('user')->first()?->user;

        // Operatsion xabar: mijozning "xabarnomalar" sozlamasiga bog'liq emas.
        if ($user === null || $user->telegram_id === null) {
            return;
        }

        // Bitta tahrir bir nechta jurnal qatori yozishi mumkin: xabar bitta ketsin.
        if (! Cache::add('courier-order-changed:'.$order->id, true, now()->addSeconds(5))) {
            return;
        }

        $order->refresh();

        $this->api->sendMessage((int) $user->telegram_id, (string) __('notify.courier_order_changed', [
            'number' => $order->number,
            'total' => $order->cash_due,
        ], $this->notifier->locale($user)));
    }
}
