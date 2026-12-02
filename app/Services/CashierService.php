<?php

namespace App\Services;

use App\Enums\CourierTransactionType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Courier;
use App\Models\CourierShift;
use App\Models\Order;
use App\Models\User;
use App\Support\Money;
use App\Support\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Kassir tasdig'i: kuryer olgan pul kassada tasdiqlanadi, buyurtma "completed" bo'ladi,
 * kassa kitobiga collect (qarz) va earning (kuryer haqi) yoziladi. Faqat admin va moderator.
 */
class CashierService
{
    public function __construct(
        private OrderStateMachine $machine,
        private CourierLedger $ledger,
        private AuditLogger $audit,
    ) {}

    public function canConfirm(Order $order): bool
    {
        return $order->status === OrderStatus::Delivered && $order->payment_status === PaymentStatus::Collected;
    }

    public function confirm(Order $order, User $actor): Order
    {
        if (! Staff::isModerator($actor) || ! $actor->is_active) {
            $this->fail('forbidden');
        }

        return DB::transaction(function () use ($order, $actor): Order {
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if (! $this->canConfirm($locked)) {
                $this->fail('not_confirmable');
            }

            $this->machine->transition($locked, OrderStatus::Completed, $actor, 'staff', 'Kassir summani tasdiqladi');

            $locked->refresh();
            $locked->forceFill([
                'payment_status' => PaymentStatus::Confirmed->value,
                'confirmed_by' => $actor->getKey(),
                'confirmed_at' => now(),
            ])->save();

            $courier = $locked->courier_id !== null ? Courier::withTrashed()->find($locked->courier_id) : null;

            if ($courier !== null) {
                $shift = $this->shiftAt($courier, $locked->collected_at ?? now());

                if (Money::cents($locked->collected_amount) > 0) {
                    $this->ledger->record($courier, CourierTransactionType::Collect, (string) $locked->collected_amount, null, $actor, $locked, $shift);
                }

                if (Money::cents($courier->delivery_rate) > 0) {
                    $this->ledger->record($courier, CourierTransactionType::Earning, (string) $courier->delivery_rate, null, $actor, $locked, $shift);
                }
            }

            $this->audit->record('cashier.confirm', $locked, null, [
                'collected_amount' => (string) $locked->collected_amount,
                'courier_id' => $locked->courier_id,
            ], $actor);

            return $locked->refresh();
        });
    }

    /** Pul olingan paytda kuryerning smenasi (bo'lmasa null). */
    private function shiftAt(Courier $courier, \DateTimeInterface $at): ?CourierShift
    {
        return CourierShift::query()
            ->where('courier_id', $courier->getKey())
            ->where('started_at', '<=', $at)
            ->where(fn ($query) => $query->whereNull('ended_at')->orWhere('ended_at', '>=', $at))
            ->latest('started_at')
            ->first();
    }

    private function fail(string $key): never
    {
        throw ValidationException::withMessages(['payment' => (string) __('courier_account.error.'.$key)]);
    }
}
