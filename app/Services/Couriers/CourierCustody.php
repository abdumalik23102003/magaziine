<?php

namespace App\Services\Couriers;

use App\Enums\CourierTransactionType as Type;
use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\CourierShift;
use App\Models\CourierTransaction;
use App\Models\Order;
use App\Models\User;
use App\Services\Reporting\AuditLogger;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * FAZA M qoidasi (TM.1):
 *  - kuryer buyurtmani qabul qilishi bilan (naqd summa bo'lsa) summa uning zimmasiga yoziladi: custody (+);
 *  - kuryer olib tashlansa, buyurtma bekor bo'lsa, yetkazilmasa yoki tovar qaytsa: custody_release (-);
 *  - kassaga topshirsa: handover (-) (smena qabuli, o'zgarmagan);
 *  - ish haqi (earning) faqat kassir buyurtmani yopgach (completed) yoziladi.
 * Hisob buyurtma holatidan kelib chiqadi (sync), shuning uchun har joyda alohida chaqirish shart emas:
 * Order observer har saqlashda sync() ni chaqiradi. Takroriy chaqiruv qo'shimcha yozuv yaratmaydi.
 */
class CourierCustody
{
    /** Kuryer zimmasi saqlanadigan holatlar (completed: pul hali kassaga topshirilmagan bo'lishi mumkin). */
    public const HOLDING = [
        OrderStatus::Assigned,
        OrderStatus::OnTheWay,
        OrderStatus::Arrived,
        OrderStatus::Delivered,
        OrderStatus::Completed,
    ];

    /** Buyurtma hali yopilmagan: ish haqi "kutilmoqda". */
    public const OPEN = [
        OrderStatus::Assigned,
        OrderStatus::OnTheWay,
        OrderStatus::Arrived,
        OrderStatus::Delivered,
    ];

    public function __construct(private AuditLogger $audit, private CourierLedger $ledger) {}

    /** Buyurtma holatiga qarab zimmani ochadi, yopadi yoki almashtiradi. */
    public function sync(Order $order): void
    {
        DB::transaction(function () use ($order): void {
            $cents = Money::cents($order->cash_due);
            $holding = $order->courier_id !== null
                && in_array($order->status, self::HOLDING, true)
                && $cents > 0;

            $open = $this->open($order);

            if ($open !== null && (! $holding || $open['courier_id'] !== (int) $order->courier_id || $open['cents'] !== $cents)) {
                $this->release($order, $open);
                $open = null;
            }

            // Completed order uchun yangi custody ochilmaydi.
            // Avvaldan ochilgan custody esa kassir tasdiqlaguncha saqlanadi.
            if ($holding && $open === null && $order->status !== OrderStatus::Completed) {
                $this->openCustody($order, (int) $order->courier_id, $cents);
            }
        });
    }

    /**
     * Kassir buyurtmani yopganda: zimma bor bo'lsa, faqat olingan summa bilan farq tuzatiladi;
     * zimma hech qachon ochilmagan (eski buyurtma) bo'lsa, eski yo'l: collect yoziladi.
     */
    public function settleCollected(Order $order, Courier $courier, ?User $actor, ?CourierShift $shift): void
    {
        $collected = Money::cents($order->collected_amount);
        $hadCustody = CourierTransaction::query()->where('order_id', $order->getKey())->where('type', Type::Custody->value)->exists();

        if (! $hadCustody) {
            if ($collected > 0) {
                $this->ledger->record($courier, Type::Collect, Money::format($collected), null, $actor, $order, $shift);
            }

            return;
        }

        $open = $this->open($order);
        $held = $open['cents'] ?? 0;
        $difference = $collected - $held;

        if ($difference !== 0) {
            $this->ledger->record($courier, Type::Adjustment, Money::format($difference), (string) __('custody.difference_note'), $actor, $order, $shift);
        }
    }

    /**
     * Kuryerlar bo'yicha: zimmada (yopilmagan buyurtmalardagi naqd) va kutilayotgan ish haqi (yopilmagan buyurtmalar x haq).
     *
     * @param  iterable<int, Courier|int>  $couriers
     * @return array<int, array{custody: string, pending: string, orders: int}>
     */
    public function holdings(iterable $couriers): array
    {
        $ids = collect($couriers)->map(fn ($courier): int => $courier instanceof Courier ? (int) $courier->getKey() : (int) $courier)->unique()->values()->all();

        if ($ids === []) {
            return [];
        }

        $custody = array_fill_keys($ids, 0);
        $pending = array_fill_keys($ids, 0);
        $orders = array_fill_keys($ids, 0);

        $rows = DB::table('orders as o')
            ->join('couriers as c', 'c.id', '=', 'o.courier_id')
            ->whereIn('o.courier_id', $ids)
            ->whereIn('o.status', array_map(fn (OrderStatus $status): string => $status->value, self::OPEN))
            ->groupBy('o.courier_id', 'c.delivery_rate')
            ->select('o.courier_id', 'c.delivery_rate', DB::raw('SUM(o.cash_due) as cash'), DB::raw('COUNT(*) as n'))
            ->get();

        foreach ($rows as $row) {
            $id = (int) $row->courier_id;
            $custody[$id] += Money::cents($row->cash);
            $pending[$id] += Money::cents($row->delivery_rate) * (int) $row->n;
            $orders[$id] += (int) $row->n;
        }

        $out = [];
        foreach ($ids as $id) {
            $out[$id] = [
                'custody' => Money::format($custody[$id]),
                'pending' => Money::format($pending[$id]),
                'orders' => $orders[$id],
            ];
        }

        return $out;
    }

    /** Ochiq (yopilmagan) zimma: oxirgi custody yozuvi va unga release yo'q. @return array{courier_id: int, cycle: int, cents: int}|null */
    private function open(Order $order): ?array
    {
        $last = CourierTransaction::query()
            ->where('order_id', $order->getKey())
            ->where('type', Type::Custody->value)
            ->orderByDesc('cycle')
            ->first();

        if ($last === null) {
            return null;
        }

        $released = CourierTransaction::query()
            ->where('order_id', $order->getKey())
            ->where('type', Type::CustodyRelease->value)
            ->where('cycle', $last->cycle)
            ->exists();

        if ($released) {
            return null;
        }

        return ['courier_id' => (int) $last->courier_id, 'cycle' => (int) $last->cycle, 'cents' => Money::cents($last->amount)];
    }

    private function openCustody(Order $order, int $courierId, int $cents): void
    {
        $next = (int) CourierTransaction::query()
            ->where('order_id', $order->getKey())
            ->where('type', Type::Custody->value)
            ->max('cycle') + 1;

        $this->write($order, $courierId, Type::Custody, $next, $cents, 'courier.custody_opened');
    }

    /** @param  array{courier_id: int, cycle: int, cents: int}  $open */
    private function release(Order $order, array $open): void
    {
        $this->write($order, $open['courier_id'], Type::CustodyRelease, $open['cycle'], -$open['cents'], 'courier.custody_released');
    }

    private function write(Order $order, int $courierId, Type $type, int $cycle, int $cents, string $audit): void
    {
        Courier::withTrashed()->whereKey($courierId)->lockForUpdate()->first();

        $tx = new CourierTransaction;
        $tx->forceFill([
            'courier_id' => $courierId,
            'order_id' => $order->getKey(),
            'type' => $type->value,
            'cycle' => $cycle,
            'amount' => Money::format($cents),
            'created_by' => auth()->id(),
        ])->save();

        $courier = Courier::withTrashed()->find($courierId);

        if ($courier !== null) {
            $this->audit->record($audit, $courier, null, [
                'order_id' => $order->getKey(),
                'amount' => Money::format($cents),
                'cycle' => $cycle,
            ]);
        }
    }
}
