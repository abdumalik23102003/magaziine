<?php

namespace App\Services\Couriers;

use App\Enums\CourierTransactionType as Type;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Support\LocalDay;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Kassa oynasi va hisob sahifalari uchun jamlangan raqamlar (so'rovlar soni kuryerlar soniga bog'liq emas). */
class CourierBalances
{
    public function __construct(private CourierLedger $ledger, private ShiftSettlement $settlement) {}

    /**
     * @param  iterable<int, Courier|int>  $couriers
     * @return array<int, array{debt: string, balance: string, today: string}>
     */
    public function forCouriers(iterable $couriers): array
    {
        $ids = collect($couriers)->map(fn ($courier): int => $courier instanceof Courier ? (int) $courier->getKey() : (int) $courier)->unique()->values()->all();

        if ($ids === []) {
            return [];
        }

        $debt = array_fill_keys($ids, 0);
        $balance = array_fill_keys($ids, 0);
        $today = array_fill_keys($ids, 0);

        foreach ($this->grouped($ids) as $row) {
            $cents = Money::cents($row->total);
            if (in_array($row->type, Type::cashValues(), true)) {
                $debt[$row->courier_id] += $cents;
            } else {
                $balance[$row->courier_id] += $cents;
            }
        }

        [$from, $to] = LocalDay::range();
        foreach ($this->grouped($ids, [Type::Earning->value, Type::Bonus->value, Type::Penalty->value], $from, $to) as $row) {
            $today[$row->courier_id] += Money::cents($row->total);
        }

        $out = [];
        foreach ($ids as $id) {
            $out[$id] = [
                'debt' => Money::format($debt[$id]),
                'balance' => Money::format($balance[$id]),
                'today' => Money::format($today[$id]),
            ];
        }

        return $out;
    }

    /**
     * Kassa terminali tepasidagi kartalar.
     *
     * @return array{cash_today: string, awaiting_count: int, awaiting_sum: string, earned_today: string, debt: string, on_shift: int, couriers: int, to_settle: int}
     */
    public function cashierStats(): array
    {
        [$from, $to] = LocalDay::range();

        $handedToday = Money::cents(
            DB::table('courier_transactions')->where('type', Type::Handover->value)->whereBetween('created_at', [$from, $to])->sum('amount'),
        );
        $earnedToday = Money::cents(
            DB::table('courier_transactions')
                ->whereIn('type', [Type::Earning->value, Type::Bonus->value, Type::Penalty->value])
                ->whereBetween('created_at', [$from, $to])
                ->sum('amount'),
        );

        $awaiting = Order::query()
            ->where('status', OrderStatus::Delivered->value)
            ->where('payment_status', PaymentStatus::Collected->value);

        return [
            'cash_today' => Money::format(abs($handedToday)),
            'awaiting_count' => (clone $awaiting)->count(),
            'awaiting_sum' => Money::format(Money::cents((clone $awaiting)->sum('collected_amount'))),
            'earned_today' => Money::format($earnedToday),
            'debt' => $this->ledger->totalDebt(),
            'on_shift' => Courier::query()->active()->where('on_shift', true)->count(),
            'couriers' => Courier::query()->active()->count(),
            'to_settle' => $this->settlement->pending()->count(),
        ];
    }

    /**
     * @param  list<int>  $ids
     * @param  list<string>|null  $types
     * @return Collection<int, object>
     */
    private function grouped(array $ids, ?array $types = null, $from = null, $to = null)
    {
        $query = DB::table('courier_transactions')
            ->select('courier_id', 'type', DB::raw('SUM(amount) as total'))
            ->whereIn('courier_id', $ids)
            ->groupBy('courier_id', 'type');

        if ($types !== null) {
            $query->whereIn('type', $types);
        }

        if ($from !== null && $to !== null) {
            $query->whereBetween('created_at', [$from, $to]);
        }

        return $query->get();
    }
}
