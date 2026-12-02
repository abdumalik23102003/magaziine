<?php

namespace App\Support;

use App\Enums\OrderStatus;
use App\Models\Order;

/** Brauzerga ketadigan buyurtma ma'lumoti: faqat kerakli minimum (telefon, manzil va summa yo'q). */
final class OrderLivePayload
{
    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    public static function of(Order $order, array $extra = []): array
    {
        $status = $order->status instanceof OrderStatus ? $order->status : OrderStatus::tryFrom((string) $order->status);

        return [
            'id' => (int) $order->getKey(),
            'number' => $order->number,
            'status' => $status?->value,
            'status_label' => $status?->label(),
            'step' => $status?->step(),
            'has_courier' => $order->courier_id !== null,
            'eta_at' => $order->eta_at?->toIso8601String(),
            'at' => now()->toIso8601String(),
        ] + $extra;
    }
}
