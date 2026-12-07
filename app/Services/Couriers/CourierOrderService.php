<?php

namespace App\Services\Couriers;

use App\Services\Orders\OrderStateMachine;
use App\Services\Reporting\AuditLogger;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Support\CourierState;
use App\Support\Qa;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CourierOrderService
{
    public function __construct(
        private OrderStateMachine $machine,
        private AuditLogger $audit,
    ) {}

    public function openOrders(Courier $courier): Collection
    {
        return Order::query()
            ->with(['items'])
            ->where('status', OrderStatus::Ready->value)
            ->whereNull('courier_id')
            ->when($courier->apartment_id !== null, fn ($query) => $query->where(
                fn ($q) => $q->where('apartment_id', $courier->apartment_id)->orWhereNull('apartment_id'),
            ))
            ->orderBy('created_at')
            ->limit((int) config('courier.open_orders_limit', 30))
            ->get();
    }

    public function mineOrders(Courier $courier): Collection
    {
        return Order::query()
            ->with(['items'])
            ->where('courier_id', $courier->id)
            ->whereIn('status', CourierState::activeOrderValues())
            ->orderBy('assigned_at')
            ->get();
    }

    public function doneOrders(Courier $courier): Collection
    {
        return Order::query()
            ->with(['items'])
            ->where('courier_id', $courier->id)
            ->whereIn('status', [
                OrderStatus::Delivered->value,
                OrderStatus::Completed->value,
                OrderStatus::Failed->value,
                OrderStatus::Cancelled->value,
            ])
            ->orderByDesc('updated_at')
            ->limit((int) config('courier.done_limit', 40))
            ->get();
    }

    public function findForCourier(Courier $courier, int $id): Order
    {
        return Order::query()
            ->with(['items'])
            ->where('courier_id', $courier->id)
            ->whereKey($id)
            ->firstOrFail();
    }

    public function findOpen(int $id): Order
    {
        return Order::query()
            ->where('status', OrderStatus::Ready->value)
            ->whereNull('courier_id')
            ->whereKey($id)
            ->firstOrFail();
    }

    public function take(Courier $courier, int $orderId): Order
    {
        return DB::transaction(function () use ($courier, $orderId): Order {
            $locked = Courier::query()->whereKey($courier->getKey())->lockForUpdate()->firstOrFail();

            if (! CourierState::isActive($locked)) {
                $this->throwError('blocked');
            }
            if (! $locked->on_shift) {
                $this->throwError('not_on_shift');
            }
            if ($locked->on_pause) {
                $this->throwError('paused');
            }

            $max = (int) config('courier.max_active_orders', 3);
            $active = Order::query()
                ->where('courier_id', $locked->id)
                ->whereIn('status', CourierState::activeOrderValues())
                ->count();
            if ($active >= $max) {
                $this->throwError('too_many_orders', ['max' => $max]);
            }

            $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();

            if ($order->courier_id !== null) {
                $this->throwError('already_taken');
            }
            if ($order->status !== OrderStatus::Ready) {
                $this->throwError('not_available');
            }
            if (! $locked->servesApartment($order->apartment_id)) {
                $this->throwError('not_available');
            }
            if ((int) $order->user_id === (int) $locked->user_id && ! Qa::allowsOwnOrders()) {
                $this->throwError('own_order');
            }

            $order->forceFill([
                'courier_id' => $locked->id,
                'assigned_at' => now(),
            ])->save();

            $actor = User::query()->find($locked->user_id);
            $this->machine->transition($order, OrderStatus::Assigned, $actor, 'courier');

            $this->audit->record('courier.order_taken', $order, null, [
                'courier_id' => $locked->id,
            ], $actor);

            return $order->refresh();
        });
    }

    public function advance(Courier $courier, int $orderId): Order
    {
        return DB::transaction(function () use ($courier, $orderId): Order {
            $order = Order::query()
                ->where('courier_id', $courier->id)
                ->whereIn('status', CourierState::activeOrderValues())
                ->whereKey($orderId)
                ->lockForUpdate()
                ->firstOrFail();

            $next = match ($order->status) {
                OrderStatus::Assigned => OrderStatus::OnTheWay,
                OrderStatus::OnTheWay => OrderStatus::Arrived,
                OrderStatus::Arrived => OrderStatus::Delivered,
                default => null,
            };
            if ($next === null) {
                $this->throwError('bad_step');
            }

            $actor = User::query()->find($courier->user_id);

            if ($next === OrderStatus::Delivered) {
                $this->machine->transition($order, OrderStatus::Delivered, $actor, 'courier');
                $order->forceFill([
                    'collected_amount' => $order->cash_due,
                    'collected_at' => now(),
                    'payment_status' => PaymentStatus::Collected->value,
                ])->save();
            } else {
                $this->machine->transition($order, $next, $actor, 'courier');
            }

            $this->audit->record('courier.order_'.$next->value, $order, null, [
                'courier_id' => $courier->id,
            ], $actor);

            return $order->refresh();
        });
    }

    public function collect(Courier $courier, int $orderId, ?string $collectedAmount = null, ?string $deliveryCode = null): Order
    {
        return DB::transaction(function () use ($courier, $orderId, $collectedAmount, $deliveryCode): Order {
            $order = Order::query()
                ->where('courier_id', $courier->id)
                ->whereKey($orderId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($order->status !== OrderStatus::Arrived) {
                $this->throwError('bad_step');
            }

            $code = $order->getAttribute('delivery_code');
            if ($code !== null && $code !== '') {
                if ($deliveryCode === null || (string) $deliveryCode !== (string) $code) {
                    $this->throwError('code_mismatch');
                }
            }

            $due = $collectedAmount !== null && $collectedAmount !== '' ? $collectedAmount : (string) $order->cash_due;
            $actor = User::query()->find($courier->user_id);

            $this->machine->transition($order, OrderStatus::Delivered, $actor, 'courier');
            $order->forceFill([
                'collected_amount' => $due,
                'collected_at' => now(),
                'payment_status' => PaymentStatus::Collected->value,
            ])->save();

            $this->audit->record('courier.order_delivered', $order, null, [
                'courier_id' => $courier->id,
                'collected_amount' => $due,
            ], $actor);

            return $order->refresh();
        });
    }

    public function fail(Courier $courier, int $orderId, string $reason, ?string $note = null): Order
    {
        return DB::transaction(function () use ($courier, $orderId, $reason, $note): Order {
            $allowed = (array) config('courier.failed_reasons', []);
            if (! in_array($reason, $allowed, true)) {
                $this->throwError('bad_reason');
            }

            $order = Order::query()
                ->where('courier_id', $courier->id)
                ->whereKey($orderId)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($order->status, [OrderStatus::OnTheWay, OrderStatus::Arrived], true)) {
                $this->throwError('bad_step');
            }

            $actor = User::query()->find($courier->user_id);

            $order->forceFill([
                'failed_reason' => $reason,
                'courier_note' => $note,
            ])->save();

            $this->machine->transition($order, OrderStatus::Failed, $actor, 'courier', $reason);

            $this->audit->record('courier.order_failed', $order, null, [
                'courier_id' => $courier->id,
                'reason' => $reason,
                'note' => $note,
            ], $actor);

            return $order->refresh();
        });
    }

    /** "Tovar yo'q" belgisi. Jami summani kuryer o'zgartirmaydi (kassir/mijoz keyin tasdiqlaydi). */
    public function markUnavailable(Courier $courier, int $orderId, int $itemId, string $reason): Order
    {
        return DB::transaction(function () use ($courier, $orderId, $itemId, $reason): Order {
            $allowed = (array) config('courier.unavailable_reasons', []);
            if (! in_array($reason, $allowed, true)) {
                $this->throwError('bad_reason');
            }

            $order = Order::query()
                ->where('courier_id', $courier->id)
                ->whereIn('status', CourierState::activeOrderValues())
                ->whereKey($orderId)
                ->lockForUpdate()
                ->firstOrFail();

            $item = $order->items()->whereKey($itemId)->firstOrFail();
            $item->forceFill([
                'is_unavailable' => true,
                'unavailable_reason' => $reason,
            ])->save();

            $actor = User::query()->find($courier->user_id);

            $this->audit->record('courier.item_unavailable', $order, null, [
                'courier_id' => $courier->id,
                'item_id' => $item->id,
                'reason' => $reason,
            ], $actor);

            return $order->refresh();
        });
    }

    public function clearUnavailable(Courier $courier, int $orderId, int $itemId): Order
    {
        return DB::transaction(function () use ($courier, $orderId, $itemId): Order {
            $order = Order::query()
                ->where('courier_id', $courier->id)
                ->whereIn('status', CourierState::activeOrderValues())
                ->whereKey($orderId)
                ->lockForUpdate()
                ->firstOrFail();

            $item = $order->items()->whereKey($itemId)->firstOrFail();
            $item->forceFill(['is_unavailable' => false, 'unavailable_reason' => null])->save();

            $actor = User::query()->find($courier->user_id);

            $this->audit->record('courier.item_available', $order, null, [
                'courier_id' => $courier->id,
                'item_id' => $item->id,
            ], $actor);

            return $order->refresh();
        });
    }

    private function throwError(string $key, array $params = []): never
    {
        throw ValidationException::withMessages(['order' => (string) __('courier.error.'.$key, $params)]);
    }
}
