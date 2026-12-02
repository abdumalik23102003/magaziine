<?php

namespace App\Observers;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\Telegram\CourierOrderNotifier;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Kuryerga bot xabarlari: yangi tayyor buyurtma (smenadagi barcha kuryerlarga)
 * va kuryer qo'lidagi buyurtma bekor qilindi.
 */
class CourierOrderObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(private CourierOrderNotifier $notifier) {}

    public function updated(Order $order): void
    {
        if (! $order->wasChanged('status')) {
            return;
        }

        try {
            if ($order->status === OrderStatus::Ready && $order->courier_id === null) {
                $this->notifier->orderAvailable($order);
            }

            if ($order->status === OrderStatus::Cancelled && $order->courier_id !== null) {
                $this->notifier->orderCancelled($order);
            }
        } catch (Throwable $e) {
            Log::warning('Courier order notification failed: '.$e::class);
        }
    }
}
