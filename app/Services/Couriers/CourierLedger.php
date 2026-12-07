<?php

namespace App\Services\Couriers;

use App\Enums\CourierTransactionType as Type;
use App\Models\Courier;
use App\Models\CourierShift;
use App\Models\CourierTransaction;
use App\Models\Order;
use App\Models\User;
use App\Services\Reporting\AuditLogger;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Kuryer kassa kitobi: yagona yozish joyi. Hisoblash faqat shu yerda, pul butun sentda.
 * Balans ustuni saqlanmaydi: qarz va daromad yozuvlar yig'indisidan chiqadi.
 */
class CourierLedger
{
    public function __construct(private AuditLogger $audit) {}

    /** Buyurtmaga bog'liq collect/earning ikki marta yozilmaydi: mavjud yozuv qaytadi. */
    public function record(
        Courier $courier,
        Type $type,
        string|int|float $amount,
        ?string $note = null,
        ?User $actor = null,
        ?Order $order = null,
        ?CourierShift $shift = null,
    ): CourierTransaction {
        $cents = Money::cents($amount);
        $note = $note !== null ? trim($note) : null;

        if ($cents === 0) {
            $this->fail('amount', 'amount_zero');
        }

        if ($type->requiresNote() && ($note === null || $note === '')) {
            $this->fail('note', 'note_required');
        }

        $cents = match ($type->sign()) {
            1 => abs($cents),
            -1 => -abs($cents),
            default => $cents,
        };

        return DB::transaction(function () use ($courier, $type, $cents, $note, $actor, $order, $shift): CourierTransaction {
            Courier::withTrashed()->whereKey($courier->getKey())->lockForUpdate()->firstOrFail();

            if ($order !== null && $type->perOrder()) {
                $existing = CourierTransaction::query()->where('order_id', $order->getKey())->where('type', $type->value)->first();
                if ($existing !== null) {
                    return $existing;
                }
            }

            if ($type === Type::Payout && $this->earningsCents($courier) + $cents < 0) {
                $this->fail('amount', 'payout_too_big', ['balance' => Money::format($this->earningsCents($courier))]);
            }

            $actor ??= auth()->user();

            $tx = CourierTransaction::query()->create([
                'courier_id' => $courier->getKey(),
                'shift_id' => $shift?->getKey(),
                'order_id' => $order?->getKey(),
                'type' => $type->value,
                'amount' => Money::format($cents),
                'note' => $note === '' ? null : $note,
                'created_by' => $actor?->getKey(),
            ]);

            $this->audit->record('courier.ledger_'.$type->value, $courier, null, [
                'amount' => Money::format($cents),
                'order_id' => $order?->getKey(),
                'note' => $note,
            ], $actor);

            return $tx;
        });
    }

    /** Kuryerning kassa oldidagi qarzi (musbat: kuryer kassaga qarz). */
    public function cashDebt(Courier $courier): string
    {
        return Money::format($this->cashCents($courier));
    }

    /** Kuryerga to'lanishi kerak qolgan ish haqi. */
    public function earningsBalance(Courier $courier): string
    {
        return Money::format($this->earningsCents($courier));
    }

    public function earnedBetween(Courier $courier, Carbon $from, Carbon $to): string
    {
        return Money::format($this->sumCents($courier->getKey(), [Type::Earning->value, Type::Bonus->value, Type::Penalty->value], $from, $to));
    }

    public function earnedToday(Courier $courier): string
    {
        return $this->earnedBetween($courier, now()->startOfDay(), now()->endOfDay());
    }

    /** Qarzi bor kuryerlar (eng katta qarz birinchi). @return Collection<int, array{courier: Courier, debt: string}> */
    public function debtors(): Collection
    {
        $rows = DB::table('courier_transactions')
            ->select('courier_id', DB::raw('SUM(amount) as debt'))
            ->whereIn('type', Type::cashValues())
            ->groupBy('courier_id')
            ->havingRaw('SUM(amount) > 0')
            ->orderByDesc('debt')
            ->get();

        $couriers = Courier::withTrashed()->with('user:id,name')->whereIn('id', $rows->pluck('courier_id'))->get()->keyBy('id');

        return $rows
            ->filter(fn ($row): bool => $couriers->has($row->courier_id))
            ->map(fn ($row): array => ['courier' => $couriers[$row->courier_id], 'debt' => Money::format(Money::cents($row->debt))])
            ->values();
    }

    public function totalDebt(): string
    {
        return Money::format(Money::cents(
            DB::table('courier_transactions')->whereIn('type', Type::cashValues())->sum('amount'),
        ));
    }

    /** @return EloquentCollection<int, CourierTransaction> */
    public function history(Courier $courier, int $limit = 30): EloquentCollection
    {
        return CourierTransaction::query()
            ->where('courier_id', $courier->getKey())
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    private function cashCents(Courier $courier): int
    {
        return $this->sumCents($courier->getKey(), Type::cashValues());
    }

    private function earningsCents(Courier $courier): int
    {
        return $this->sumCents($courier->getKey(), Type::earningValues());
    }

    /** @param  list<string>  $types */
    private function sumCents(int $courierId, array $types, ?Carbon $from = null, ?Carbon $to = null): int
    {
        $query = CourierTransaction::query()->where('courier_id', $courierId)->whereIn('type', $types);

        if ($from !== null && $to !== null) {
            $query->whereBetween('created_at', [$from, $to]);
        }

        return Money::cents($query->sum('amount'));
    }

    /** @param  array<string, mixed>  $params */
    private function fail(string $field, string $key, array $params = []): never
    {
        throw ValidationException::withMessages([$field => (string) __('courier_account.error.'.$key, $params)]);
    }
}
