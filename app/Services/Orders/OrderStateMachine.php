<?php

namespace App\Services\Orders;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use App\Support\OrderStatusContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Buyurtma holatini o'zgartirishning yagona to'g'ri yo'li: ruxsat etilgan o'tishlar, qatorga qulf va tarix.
 * Bekor qilishda ombor qoldig'i qaytariladi (yetkazilmagan buyurtma ham: tovar qaytib keladi).
 */
class OrderStateMachine
{
    /** @return list<OrderStatus> */
    public function allowed(OrderStatus $from): array
    {
        return match ($from) {
            OrderStatus::Pending => [OrderStatus::Confirmed, OrderStatus::Preparing, OrderStatus::Cancelled],
            OrderStatus::Confirmed => [OrderStatus::Preparing, OrderStatus::Cancelled],
            OrderStatus::Preparing => [OrderStatus::Ready, OrderStatus::Cancelled],
            OrderStatus::Ready => [OrderStatus::Assigned, OrderStatus::Cancelled],
            OrderStatus::Assigned => [OrderStatus::OnTheWay, OrderStatus::Ready, OrderStatus::Cancelled],
            OrderStatus::OnTheWay => [OrderStatus::Arrived, OrderStatus::Delivered, OrderStatus::Failed],
            OrderStatus::Arrived => [OrderStatus::OnTheWay, OrderStatus::Delivered, OrderStatus::Failed],
            OrderStatus::Delivered => [OrderStatus::Completed],
            OrderStatus::Failed => [OrderStatus::Ready, OrderStatus::Cancelled],
            OrderStatus::Completed, OrderStatus::Cancelled => [],
        };
    }

    /** $force (faqat xodim): ketma-ketlikni o'tkazib yuborish mumkin, lekin yakuniy holatdan chiqib bo'lmaydi. */
    public function can(OrderStatus $from, OrderStatus $to, bool $force = false): bool
    {
        if ($from === $to || $from->isFinal()) {
            return false;
        }

        // Topshirilgan buyurtmani bekor qilib bo'lmaydi: tovar mijozda.
        if ($to === OrderStatus::Cancelled && $from === OrderStatus::Delivered) {
            return false;
        }

        return $force || in_array($to, $this->allowed($from), true);
    }

    /**
     * @param  string|null  $actorType  customer | courier | staff | system (bo'sh bo'lsa aktordan taxmin qilinadi)
     *
     * @throws ValidationException
     */
    public function transition(Order $order, OrderStatus $to, ?User $actor = null, ?string $actorType = null, ?string $note = null, bool $force = false): Order
    {
        $type = $actorType ?? match (true) {
            $actor === null => 'system',
            $actor->isStaff() => 'staff',
            default => 'customer',
        };

        DB::transaction(function () use ($order, $to, $actor, $type, $note, $force): void {
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if ($from === $to) {
                return;
            }

            if (! $this->can($from, $to, $force)) {
                throw ValidationException::withMessages([
                    'status' => __('Order :number cannot change from ":from" to ":to".', ['number' => $locked->number, 'from' => $from->label(), 'to' => $to->label()]),
                ]);
            }

            OrderStatusContext::run($actor, $type, $note, function () use ($locked, $to): void {
                if ($to === OrderStatus::Cancelled) {
                    $locked->cancel();

                    return;
                }

                $locked->update(['status' => $to]);
            });
        });

        return $order->refresh();
    }
}
