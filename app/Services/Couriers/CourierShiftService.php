<?php

namespace App\Services\Couriers;

use App\Services\Reporting\AuditLogger;
use App\Models\Courier;
use App\Models\CourierShift;
use App\Models\Order;
use App\Models\User;
use App\Support\CourierState;
use App\Support\LocalDay;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Kuryer smenasi. Hamma o'zgarish tranzaksiyada, kuryer qatoriga qulf va audit bilan. */
class CourierShiftService
{
    public function __construct(private AuditLogger $audit) {}

    public function start(Courier $courier): Courier
    {
        return DB::transaction(function () use ($courier): Courier {
            $locked = $this->lock($courier);

            if (! CourierState::isActive($locked)) {
                $this->fail('blocked');
            }

            if ($locked->on_shift) {
                $this->fail('shift_on');
            }

            // Qolib ketgan ochiq smena bo'lsa yopiladi (ikkita ochiq smena bo'lmasin).
            CourierShift::query()->where('courier_id', $locked->id)->whereNull('ended_at')->update(['ended_at' => now()]);

            $shift = new CourierShift;
            $shift->forceFill([
                'courier_id' => $locked->id,
                'started_at' => now(),
                'orders_count' => 0,
                'cash_collected' => 0,
                'cash_handed' => 0,
                'difference' => 0,
            ])->save();

            $locked->forceFill(['on_shift' => true, 'on_pause' => false, 'shift_started_at' => $shift->started_at])->save();
            $this->audit->record('courier.shift_started', $locked, null, ['shift_id' => $shift->id], $this->actor($locked));

            return $locked;
        });
    }

    public function pause(Courier $courier): Courier
    {
        return DB::transaction(function () use ($courier): Courier {
            $locked = $this->lock($courier);

            if (! $locked->on_shift) {
                $this->fail('not_on_shift');
            }

            if (! $locked->on_pause) {
                $locked->forceFill(['on_pause' => true])->save();
                $this->audit->record('courier.shift_paused', $locked, null, null, $this->actor($locked));
            }

            return $locked;
        });
    }

    public function resume(Courier $courier): Courier
    {
        return DB::transaction(function () use ($courier): Courier {
            $locked = $this->lock($courier);

            if (! $locked->on_shift) {
                $this->fail('not_on_shift');
            }

            if ($locked->on_pause) {
                $locked->forceFill(['on_pause' => false])->save();
                $this->audit->record('courier.shift_resumed', $locked, null, null, $this->actor($locked));
            }

            return $locked;
        });
    }

    /**
     * Smenani tugatadi va smena hisobini qaytaradi.
     *
     * @return array{orders: int, collected: string, to_hand_over: string, started_at: string, ended_at: string}
     */
    public function end(Courier $courier): array
    {
        return DB::transaction(function () use ($courier): array {
            $locked = $this->lock($courier);

            if (! $locked->on_shift) {
                $this->fail('not_on_shift');
            }

            $inHand = Order::query()
                ->where('courier_id', $locked->id)
                ->whereIn('status', CourierState::activeOrderValues())
                ->count();

            if ($inHand > 0) {
                $this->fail('orders_in_hand', ['count' => $inHand]);
            }

            $shift = CourierShift::query()
                ->where('courier_id', $locked->id)
                ->whereNull('ended_at')
                ->latest('started_at')
                ->lockForUpdate()
                ->first();

            $startedAt = $shift?->started_at ?? $locked->shift_started_at ?? now();
            $endedAt = now();

            // Smena davomida topshirilgan buyurtmalar (holat jurnalidan) va yig'ilgan pul.
            $orders = (int) DB::table('order_status_logs as l')
                ->join('orders as o', 'o.id', '=', 'l.order_id')
                ->where('o.courier_id', $locked->id)
                ->where('l.to_status', 'delivered')
                ->where('l.created_at', '>=', $startedAt)
                ->distinct()
                ->count('l.order_id');

            $collected = Money::cents(
                Order::query()->where('courier_id', $locked->id)->where('collected_at', '>=', $startedAt)->sum('collected_amount'),
            );

            // Kassaga topshirish va qarz 7-fazada hisoblanadi: bu yerda topshirilgani 0.
            if ($shift) {
                $shift->forceFill([
                    'ended_at' => $endedAt,
                    'orders_count' => $orders,
                    'cash_collected' => Money::format($collected),
                    'difference' => 0,
                ])->save();
            }

            $locked->forceFill(['on_shift' => false, 'on_pause' => false, 'shift_started_at' => null, 'last_lat' => null, 'last_lng' => null, 'location_at' => null])->save();

            $this->audit->record('courier.shift_ended', $locked, null, [
                'orders' => $orders,
                'collected' => Money::format($collected),
            ], $this->actor($locked));

            return [
                'orders' => $orders,
                'collected' => Money::format($collected),
                'to_hand_over' => Money::format($collected),
                'debt' => app(CourierLedger::class)->cashDebt($locked),
                'started_at' => $startedAt->copy()->timezone(LocalDay::timezoneFor($locked->apartment_id))->format('H:i'),
                'ended_at' => $endedAt->copy()->timezone(LocalDay::timezoneFor($locked->apartment_id))->format('H:i'),
            ];
        });
    }

    private function lock(Courier $courier): Courier
    {
        return Courier::query()->whereKey($courier->getKey())->lockForUpdate()->firstOrFail();
    }

    private function actor(Courier $courier): ?User
    {
        return User::query()->find($courier->user_id);
    }

    /** @param  array<string, mixed>  $params */
    private function fail(string $key, array $params = []): never
    {
        throw ValidationException::withMessages(['shift' => (string) __('courier.error.'.$key, $params)]);
    }
}
