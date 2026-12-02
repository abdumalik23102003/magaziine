<?php

namespace App\Services\Telegram;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Support\CourierText;
use Illuminate\Support\Facades\Cache;

/** Kuryerga botdan xabar: biriktirilgan buyurtma o'zgardi. (Kuryer Mini App si 4-fazada, hozircha oddiy matn.) */
class CourierOrderNotifier
{
    /** Kuryer qo'lida bo'lgan holatlar. */
    private const ACTIVE = [OrderStatus::Assigned, OrderStatus::OnTheWay, OrderStatus::Arrived];

    public function __construct(private BotApi $api, private TelegramNotifier $notifier) {}

    public function assigned(Order $order, Courier $courier): void
    {
        $this->tell($courier, 'notify.courier_assigned', $order);
    }

    public function removed(Order $order, Courier $courier): void
    {
        $this->tell($courier, 'notify.courier_unassigned', $order);
    }

    private function tell(Courier $courier, string $key, Order $order): void
    {
        $user = $courier->user()->first();

        if ($user === null || $user->telegram_id === null) {
            return;
        }

        $this->api->sendMessage((int) $user->telegram_id, (string) __($key, [
            'number' => $order->number,
            'address' => e((string) $order->address),
            'total' => CourierText::money($order->cash_due),
        ], $this->notifier->locale($user)));
    }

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
            'total' => \App\Support\CourierText::money($order->cash_due),
        ], $this->notifier->locale($user)));
    }

    /** Yangi tayyor buyurtma: smenadagi (pauzada emas) barcha faol kuryerlarga xabar. */
    public function orderAvailable(Order $order): void
    {
        if ($order->status !== OrderStatus::Ready || $order->courier_id !== null) {
            return;
        }

        $couriers = Courier::query()
            ->where('status', \App\Enums\CourierStatus::Active->value)
            ->where('on_shift', true)
            ->where('on_pause', false)
            ->with('user')
            ->get();

        foreach ($couriers as $courier) {
            $user = $courier->user;
            if ($user === null || $user->telegram_id === null) {
                continue;
            }

            $this->api->sendMessage((int) $user->telegram_id, (string) __('notify.courier_order_available', [
                'number' => $order->number,
                'total' => CourierText::money($order->cash_due),
                'address' => e((string) $order->address),
            ], $this->notifier->locale($user)));
        }
    }

    /** Kuryer qo'lidagi buyurtma bekor qilindi. */
    public function orderCancelled(Order $order): void
    {
        if ($order->courier_id === null) {
            return;
        }

        $user = $order->courier()->with('user')->first()?->user;
        if ($user === null || $user->telegram_id === null) {
            return;
        }

        $this->api->sendMessage((int) $user->telegram_id, (string) __('notify.courier_order_cancelled', [
            'number' => $order->number,
        ], $this->notifier->locale($user)));
    }
}
