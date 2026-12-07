<?php

namespace App\Services\Couriers;

use App\Enums\CourierTransactionType as Type;
use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\CourierTransaction;
use App\Models\Order;
use App\Support\CourierState;
use App\Support\LocalDay;
use App\Support\Money;

/**
 * Kuryer bosh ekrani: bugungi ish (do'kon vaqt mintaqasida) va hozirgi pul holati.
 * "Kassaga topshirish kerak" kassa kitobidagi qarz; uning bir qismi hali yetkazilmagan buyurtmalardagi naqd (yo'lda).
 */
class CourierDaySummary
{
    public function __construct(private CourierLedger $ledger) {}

    /**
     * @return array{
     *     taken: int,
     *     delivered: int,
     *     failed: int,
     *     active: int,
     *     collected: string,
     *     to_hand_over: string,
     *     in_transit: string,
     *     in_hand: string,
     *     earned_today: string,
     *     earnings_balance: string,
     *     current: ?Order,
     * }
     */
    public function for(Courier $courier): array
    {
        [$from, $to] = LocalDay::range();
        $courierId = (int) $courier->getKey();

        $delivered = Order::query()
            ->where('courier_id', $courierId)
            ->whereIn('status', [OrderStatus::Delivered->value, OrderStatus::Completed->value])
            ->whereBetween('collected_at', [$from, $to])
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(collected_amount), 0) as cash')
            ->first();

        $active = Order::query()
            ->where('courier_id', $courierId)
            ->whereIn('status', CourierState::activeOrderValues())
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(cash_due), 0) as cash')
            ->first();

        $debtCents = Money::cents($this->ledger->cashDebt($courier));
        $inTransitCents = min(max(0, $debtCents), Money::cents($active->cash ?? 0));

        return [
            'taken' => Order::query()->where('courier_id', $courierId)->whereBetween('assigned_at', [$from, $to])->count(),
            'delivered' => (int) ($delivered->n ?? 0),
            'failed' => Order::query()
                ->where('courier_id', $courierId)
                ->where('status', OrderStatus::Failed->value)
                ->whereBetween('updated_at', [$from, $to])
                ->count(),
            'active' => (int) ($active->n ?? 0),
            'collected' => Money::format(Money::cents($delivered->cash ?? 0)),
            'to_hand_over' => Money::format($debtCents),
            'in_transit' => Money::format($inTransitCents),
            'in_hand' => Money::format($debtCents - $inTransitCents),
            'earned_today' => Money::format(Money::cents(
                CourierTransaction::query()
                    ->where('courier_id', $courierId)
                    ->whereIn('type', [Type::Earning->value, Type::Bonus->value, Type::Penalty->value])
                    ->whereBetween('created_at', [$from, $to])
                    ->sum('amount'),
            )),
            'earnings_balance' => $this->ledger->earningsBalance($courier),
            'current' => Order::query()
                ->where('courier_id', $courierId)
                ->whereIn('status', CourierState::activeOrderValues())
                ->orderBy('assigned_at')
                ->first(),
        ];
    }
}
