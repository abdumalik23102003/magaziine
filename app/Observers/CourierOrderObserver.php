<?php

namespace App\Observers;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\Telegram\CourierOrderNotifier;
use App\Support\AfterResponse;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/**
 * Kuryerga bot xabarlari: yangi tayyor buyurtma (smenadagi barcha kuryerlarga)
 * va kuryer qo'lidagi buyurtma bekor qilindi. Xabarlar javobdan keyin yuboriladi.
 */
class CourierOrderObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(private CourierOrderNotifier $notifier) {}

    public function updated(Order $order): void
    {
        if (! $order->wasChanged('status')) {
            return;
        }

        $snapshot = clone $order;

        if ($snapshot->status === OrderStatus::Ready && $snapshot->courier_id === null) {
            AfterResponse::run(fn () => $this->notifier->orderAvailable($snapshot), 'Courier order notification');
        }

        if ($snapshot->status === OrderStatus::Cancelled && $snapshot->courier_id !== null) {
            AfterResponse::run(fn () => $this->notifier->orderCancelled($snapshot), 'Courier order notification');
        }
    }
}
