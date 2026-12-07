<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\Telegram\CourierOrderNotifier;
use App\Support\AfterResponse;
use Illuminate\Database\Eloquent\Model;

/** Tahrir jurnaliga yozuv tushganda kuryerga xabar. Xabar javobdan keyin yuboriladi, xatosi tahrirni to'xtatmaydi. */
class OrderEditedObserver
{
    public function __construct(private CourierOrderNotifier $notifier) {}

    public function created(Model $log): void
    {
        $orderId = $log->getAttribute('order_id');

        AfterResponse::run(function () use ($orderId): void {
            $order = Order::query()->find($orderId);

            if ($order !== null) {
                $this->notifier->orderChanged($order);
            }
        }, 'Courier order-changed notice');
    }
}
