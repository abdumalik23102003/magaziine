<?php

namespace App\Services\Couriers;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Services\Orders\OrderStateMachine;
use App\Services\Reporting\AuditLogger;
use App\Services\Telegram\CourierOrderNotifier;
use App\Services\Telegram\TelegramNotifier;
use App\Support\AfterResponse;
use App\Support\CourierState;
use App\Support\Qa;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Xodim tomonidan kuryer biriktirish, almashtirish va olib tashlash (panel, kassa va Order 360 shu orqali).
 * Qulf tartibi: avval kuryer, keyin buyurtma. Holat faqat OrderStateMachine orqali o'zgaradi.
 */
class OrderAssignmentService
{
    private const ASSIGNABLE = [
        OrderStatus::Ready, OrderStatus::Assigned, OrderStatus::OnTheWay, OrderStatus::Arrived, OrderStatus::Failed,
    ];

    public function __construct(
        private OrderStateMachine $machine,
        private AuditLogger $audit,
        private CourierOrderNotifier $couriers,
        private TelegramNotifier $customers,
    ) {}

    public function canAssign(Order $order): bool
    {
        return in_array($order->status, self::ASSIGNABLE, true) && ! $this->isPaid($order);
    }

    public function canUnassign(Order $order): bool
    {
        return $order->courier_id !== null
            && in_array($order->status, CourierState::activeOrderStatuses(), true)
            && ! $this->isPaid($order);
    }

    public function assign(Order $order, Courier $courier, User $actor, ?string $reason = null): Order
    {
        $this->authorize($actor);
        $reason = $this->clean($reason);

        $result = DB::transaction(function () use ($order, $courier, $actor, $reason): ?array {
            $target = Courier::query()->whereKey($courier->getKey())->lockForUpdate()->first();
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if (! $target) {
                $this->fail('courier', __('Kuryer topilmadi.'));
            }

            if (! in_array($locked->status, self::ASSIGNABLE, true)) {
                $this->fail('order', __("Bu holatdagi buyurtmaga kuryer biriktirilmaydi (avval «Ready» holatiga o'tkazing)."));
            }

            if ($this->isPaid($locked)) {
                $this->fail('order', __("Pul allaqachon olingan: kuryerni o'zgartirib bo'lmaydi."));
            }

            $from = $locked->status;
            $previousId = $locked->courier_id === null ? null : (int) $locked->courier_id;

            if ($previousId === (int) $target->id && in_array($from, CourierState::activeOrderStatuses(), true)) {
                return null;
            }

            $replacing = $previousId !== null && $previousId !== (int) $target->id;

            if ($replacing && $reason === null) {
                $this->fail('reason', __('Kuryerni almashtirish sababini yozing.'));
            }

            if ((int) $locked->user_id === (int) $target->user_id && ! Qa::allowsOwnOrders()) {
                $this->fail('courier', __("Kuryer o'z buyurtmasiga biriktirilmaydi."));
            }

            $this->checkCourier($target, $locked);
            $note = $reason ?? 'Courier #'.$target->id;

            if ($from === OrderStatus::Failed) {
                $this->machine->transition($locked, OrderStatus::Ready, $actor, 'staff', $note);
            }

            $locked->update([
                'courier_id' => $target->id,
                'assigned_at' => now(),
                'eta_at' => null,
                'failed_reason' => null,
            ]);

            $this->machine->transition(
                $locked,
                OrderStatus::Assigned,
                $actor,
                'staff',
                $note,
                force: in_array($from, [OrderStatus::OnTheWay, OrderStatus::Arrived], true),
            );

            $this->audit->record(
                $replacing ? 'order.courier_reassigned' : 'order.courier_assigned',
                $locked,
                ['courier_id' => $previousId],
                ['courier_id' => $target->id, 'reason' => $reason],
                $actor,
            );

            return ['from' => $from, 'previous' => $replacing ? $previousId : null];
        });

        $order->refresh();

        if ($result === null) {
            return $order;
        }

        $this->quietly(fn () => $this->couriers->assigned($order, $courier));

        if ($result['previous'] !== null && ($old = Courier::withTrashed()->find($result['previous']))) {
            $this->quietly(fn () => $this->couriers->removed($order, $old));
        }

        // Holat o'zgarmagan bo'lsa observer xabar bermaydi.
        if ($result['from'] === OrderStatus::Assigned) {
            $this->quietly(fn () => $this->customers->courierChanged($order->load('user')));
        }

        return $order;
    }

    /** Kuryerni olib tashlaydi: buyurtma «Ready» holatiga qaytadi. */
    public function unassign(Order $order, User $actor, ?string $reason): Order
    {
        $this->authorize($actor);
        $reason = $this->clean($reason) ?? $this->fail('reason', __('Sababni yozing.'));

        $previousId = DB::transaction(function () use ($order, $actor, $reason): int {
            $courierId = Order::query()->whereKey($order->getKey())->value('courier_id');

            if ($courierId !== null) {
                Courier::withTrashed()->whereKey($courierId)->lockForUpdate()->first();
            }

            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if (! $this->canUnassign($locked)) {
                $this->fail('order', __("Bu buyurtmadan kuryerni olib bo'lmaydi."));
            }

            $previousId = (int) $locked->courier_id;
            $from = $locked->status;

            $locked->update(['courier_id' => null, 'assigned_at' => null, 'eta_at' => null]);
            $this->machine->transition($locked, OrderStatus::Ready, $actor, 'staff', $reason, force: $from !== OrderStatus::Assigned);

            $this->audit->record('order.courier_unassigned', $locked, ['courier_id' => $previousId], ['courier_id' => null, 'reason' => $reason], $actor);

            return $previousId;
        });

        $order->refresh();

        if ($old = Courier::withTrashed()->find($previousId)) {
            $this->quietly(fn () => $this->couriers->removed($order, $old));
        }

        return $order;
    }

    private function checkCourier(Courier $courier, Order $order): void
    {
        if (! $courier->isActive() || ! $courier->user?->is_active) {
            $this->fail('courier', __('Kuryer bloklangan yoki hisobi o\'chirilgan.'));
        }

        if (! $courier->on_shift) {
            $this->fail('courier', __('Kuryer smenada emas.'));
        }

        if ($courier->on_pause) {
            $this->fail('courier', __('Kuryer pauzada.'));
        }

        if (! $courier->servesApartment($order->apartment_id)) {
            $this->fail('courier', __('Kuryer boshqa punktga biriktirilgan.'));
        }

        if ((int) $courier->user_id === (int) $order->user_id && ! Qa::allowsOwnOrders()) {
            $this->fail('courier', __("Kuryer o'z buyurtmasini yetkaza olmaydi."));
        }

        $busy = Order::query()
            ->where('courier_id', $courier->id)
            ->whereKeyNot($order->getKey())
            ->whereIn('status', CourierState::activeOrderValues())
            ->count();
        $max = max(1, (int) config('courier.max_active_orders', 3));

        if ($busy >= $max) {
            $this->fail('courier', "Kuryerda allaqachon {$busy} ta faol buyurtma bor (eng ko'pi {$max}).");
        }
    }

    private function isPaid(Order $order): bool
    {
        return in_array($order->payment_status, [PaymentStatus::Collected, PaymentStatus::Confirmed], true);
    }

    private function authorize(User $actor): void
    {
        if (! $actor->can('assignCourier', Order::class)) {
            throw new AuthorizationException(__('Only staff can assign couriers.'));
        }
    }

    private function clean(?string $reason): ?string
    {
        $reason = Str::limit(Str::squish((string) $reason), 200, '');

        return $reason === '' ? null : $reason;
    }

    /** Xabar javobdan keyin yuboriladi; yuborilmasa ham biriktirish bekor bo'lmaydi. */
    private function quietly(callable $send): void
    {
        AfterResponse::run($send, 'Courier assignment notice');
    }

    private function fail(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }
}
