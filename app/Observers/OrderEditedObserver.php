<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\Telegram\CourierOrderNotifier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Tahrir jurnaliga yozuv tushganda kuryerga xabar. Xabar xatosi tahrirni to'xtatmaydi. */
class OrderEditedObserver
{
    public function __construct(private CourierOrderNotifier $notifier) {}

    public function created(Model $log): void
    {
        try {
            $order = Order::query()->find($log->getAttribute('order_id'));

            if ($order !== null) {
                $this->notifier->orderChanged($order);
            }
        } catch (Throwable $e) {
            Log::warning('Courier order-changed notice failed: '.$e->getMessage());
        }
    }
}
