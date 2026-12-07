<?php

namespace App\Observers;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\Live\OrderCourierChanged;
use App\Events\Live\OrderPlaced;
use App\Events\Live\OrderStatusChanged;
use App\Events\Live\PaymentCollected;
use App\Models\Order;
use App\Support\Live;
use BackedEnum;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Buyurtma qayerdan o'zgarsa ham jonli hodisa yuboradi. Xato buyurtma jarayonini to'xtatmaydi; jonli rejim o'chiq bo'lsa hech narsa qilmaydi. */
class OrderLiveObserver
{
    public function created(Order $order): void
    {
        $this->emit(fn () => OrderPlaced::snapshot($order));
    }

    public function updated(Order $order): void
    {
        if ($order->wasChanged('status')) {
            $from = $this->value($order->getOriginal('status'));
            $to = $this->value($order->status);
            $ready = OrderStatus::Ready->value;
            $pool = $order->courier_id === null && ($from === $ready || $to === $ready);

            $this->emit(fn () => OrderStatusChanged::snapshot($order, ['from' => $from], null, $pool));
        }

        if ($order->wasChanged('payment_status') && $order->payment_status === PaymentStatus::Collected) {
            $this->emit(fn () => PaymentCollected::snapshot($order, ['collected_amount' => (int) round((float) $order->collected_amount)]));
        }

        if ($order->wasChanged('courier_id')) {
            $previous = $order->getOriginal('courier_id');
            $previous = $previous === null ? null : (int) $previous;
            $pool = $previous === null || $order->courier_id === null;

            $this->emit(fn () => OrderCourierChanged::snapshot($order, [], $previous, $pool));
        }
    }

    private function emit(callable $make): void
    {
        if (! Live::enabled()) {
            return;
        }

        try {
            event($make());
        } catch (Throwable $e) {
            Log::warning('Live order event skipped: '.$e::class);
        }
    }

    private function value(mixed $status): ?string
    {
        return $status instanceof BackedEnum ? (string) $status->value : ($status === null ? null : (string) $status);
    }
}
