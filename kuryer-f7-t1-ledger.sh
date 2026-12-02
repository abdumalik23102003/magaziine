#!/usr/bin/env bash
set -euo pipefail
ROOT="$(pwd)"
if [ ! -f "$ROOT/artisan" ]; then echo "Loyiha ildizida ishga tushiring"; exit 1; fi
BK="$ROOT/storage/app/script-backups/$(date +%Y%m%d-%H%M%S)"
bk() { mkdir -p "$ROOT/$(dirname "$1")"; if [ -f "$ROOT/$1" ]; then mkdir -p "$BK/$(dirname "$1")"; cp "$ROOT/$1" "$BK/$1"; fi; }

bk database/migrations/2026_12_10_100000_create_courier_transactions_table.php
cat > "$ROOT/database/migrations/2026_12_10_100000_create_courier_transactions_table.php" <<'EOF'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('courier_transactions')) {
            return;
        }

        Schema::create('courier_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('courier_id')->constrained('couriers')->restrictOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained('courier_shifts')->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->string('type', 16)->index();
            $table->decimal('amount', 12, 2);
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['courier_id', 'created_at']);
            $table->unique(['order_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('courier_transactions');
    }
};
EOF

bk app/Enums/CourierTransactionType.php
cat > "$ROOT/app/Enums/CourierTransactionType.php" <<'EOF'
<?php

namespace App\Enums;

/**
 * Kuryer kassa kitobi yozuvi turi.
 * Naqd pul qarzi: collect (+), handover (-), adjustment (qo'lda, ishorali).
 * Daromad hisobi: earning (+), bonus (+), penalty (-), payout (-).
 */
enum CourierTransactionType: string
{
    case Collect = 'collect';
    case Handover = 'handover';
    case Earning = 'earning';
    case Bonus = 'bonus';
    case Penalty = 'penalty';
    case Payout = 'payout';
    case Adjustment = 'adjustment';

    public function affectsCash(): bool
    {
        return in_array($this, [self::Collect, self::Handover, self::Adjustment], true);
    }

    public function affectsEarnings(): bool
    {
        return ! $this->affectsCash();
    }

    /** 1: doim musbat, -1: doim manfiy, 0: ishorani foydalanuvchi beradi. */
    public function sign(): int
    {
        return match ($this) {
            self::Collect, self::Earning, self::Bonus => 1,
            self::Handover, self::Penalty, self::Payout => -1,
            self::Adjustment => 0,
        };
    }

    /** Qo'lda kiritiladigan yozuvlarda sabab majburiy. */
    public function requiresNote(): bool
    {
        return in_array($this, [self::Bonus, self::Penalty, self::Payout, self::Adjustment], true);
    }

    /** Buyurtmaga bog'liq va bir buyurtmada faqat bir marta yoziladigan turlar. */
    public function perOrder(): bool
    {
        return in_array($this, [self::Collect, self::Earning], true);
    }

    public function label(): string
    {
        return (string) __('courier_account.type.'.$this->value);
    }

    /** @return list<string> */
    public static function cashValues(): array
    {
        return array_values(array_map(
            fn (self $type): string => $type->value,
            array_filter(self::cases(), fn (self $type): bool => $type->affectsCash()),
        ));
    }

    /** @return list<string> */
    public static function earningValues(): array
    {
        return array_values(array_map(
            fn (self $type): string => $type->value,
            array_filter(self::cases(), fn (self $type): bool => $type->affectsEarnings()),
        ));
    }
}
EOF

bk app/Models/CourierTransaction.php
cat > "$ROOT/app/Models/CourierTransaction.php" <<'EOF'
<?php

namespace App\Models;

use App\Enums\CourierTransactionType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kuryer kassa kitobi: o'zgarmas yozuvlar. Balans va qarz shu jadvaldan yig'indi sifatida hisoblanadi. */
class CourierTransaction extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'courier_id',
        'shift_id',
        'order_id',
        'type',
        'amount',
        'note',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'type' => CourierTransactionType::class,
            'amount' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    public function courier(): BelongsTo
    {
        return $this->belongsTo(Courier::class)->withTrashed();
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(CourierShift::class, 'shift_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
EOF

bk app/Services/CourierLedger.php
cat > "$ROOT/app/Services/CourierLedger.php" <<'EOF'
<?php

namespace App\Services;

use App\Enums\CourierTransactionType as Type;
use App\Models\Courier;
use App\Models\CourierShift;
use App\Models\CourierTransaction;
use App\Models\Order;
use App\Models\User;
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
EOF

for L in uz ru en; do bk lang/$L/courier_account.php; done

cat > "$ROOT/lang/uz/courier_account.php" <<'EOF'
<?php

return [
    'title' => 'Hisob',
    'debt' => 'Kassaga qarz',
    'debt_hint' => 'Kassaga topshirishingiz kerak',
    'balance' => "To'lanadigan ish haqi",
    'today' => 'Bugungi daromad',
    'history' => 'Oxirgi yozuvlar',
    'empty' => "Hali yozuv yo'q.",
    'type' => [
        'collect' => "Pul yig'ildi",
        'handover' => 'Kassaga topshirildi',
        'earning' => 'Yetkazish haqi',
        'bonus' => 'Bonus',
        'penalty' => 'Jarima',
        'payout' => "Ish haqi to'landi",
        'adjustment' => 'Tuzatish',
    ],
    'error' => [
        'amount_zero' => "Summa 0 bo'lmasligi kerak.",
        'note_required' => 'Sababni yozing.',
        'payout_too_big' => "To'lov ish haqi qoldig'idan oshib ketdi (qoldiq: :balance).",
        'forbidden' => 'Bu amal uchun ruxsat yoq.',
        'not_confirmable' => "Buyurtma tasdiqlashga tayyor emas: u topshirilgan va puli olingan bo'lishi kerak.",
        'shift_open' => 'Smena hali yopilmagan.',
        'shift_settled' => 'Bu smena allaqachon qabul qilingan.',
        'difference_note' => "Summa mos kelmayapti: farq sababini yozing.",
        'amount_negative' => "Summa manfiy bo'lmasligi kerak.",
    ],
];
EOF

cat > "$ROOT/lang/ru/courier_account.php" <<'EOF'
<?php

return [
    'title' => 'Счёт',
    'debt' => 'Долг перед кассой',
    'debt_hint' => 'Нужно сдать в кассу',
    'balance' => 'Зарплата к выплате',
    'today' => 'Заработано сегодня',
    'history' => 'Последние записи',
    'empty' => 'Записей пока нет.',
    'type' => [
        'collect' => 'Получены деньги',
        'handover' => 'Сдано в кассу',
        'earning' => 'Оплата за доставку',
        'bonus' => 'Бонус',
        'penalty' => 'Штраф',
        'payout' => 'Зарплата выплачена',
        'adjustment' => 'Корректировка',
    ],
    'error' => [
        'amount_zero' => 'Сумма не должна быть равна 0.',
        'note_required' => 'Укажите причину.',
        'payout_too_big' => 'Выплата больше остатка зарплаты (остаток: :balance).',
        'forbidden' => 'Нет прав на это действие.',
        'not_confirmable' => 'Заказ нельзя подтвердить: он должен быть доставлен, а деньги получены.',
        'shift_open' => 'Смена ещё не закрыта.',
        'shift_settled' => 'Эта смена уже принята.',
        'difference_note' => 'Сумма не сходится: укажите причину разницы.',
        'amount_negative' => 'Сумма не может быть отрицательной.',
    ],
];
EOF

cat > "$ROOT/lang/en/courier_account.php" <<'EOF'
<?php

return [
    'title' => 'Account',
    'debt' => 'Owed to the cashier',
    'debt_hint' => 'Cash you still have to hand over',
    'balance' => 'Pay due',
    'today' => 'Earned today',
    'history' => 'Recent entries',
    'empty' => 'No entries yet.',
    'type' => [
        'collect' => 'Cash collected',
        'handover' => 'Handed to the cashier',
        'earning' => 'Delivery fee',
        'bonus' => 'Bonus',
        'penalty' => 'Penalty',
        'payout' => 'Pay paid out',
        'adjustment' => 'Adjustment',
    ],
    'error' => [
        'amount_zero' => 'The amount must not be 0.',
        'note_required' => 'Please give a reason.',
        'payout_too_big' => 'The payout is larger than the pay balance (balance: :balance).',
        'forbidden' => 'You are not allowed to do this.',
        'not_confirmable' => 'The order cannot be confirmed: it must be delivered and the cash collected.',
        'shift_open' => 'The shift is not closed yet.',
        'shift_settled' => 'This shift has already been settled.',
        'difference_note' => 'The amounts do not match: please give a reason for the difference.',
        'amount_negative' => 'The amount must not be negative.',
    ],
];
EOF

bk tests/Feature/CourierLedgerTest.php
cat > "$ROOT/tests/Feature/CourierLedgerTest.php" <<'EOF'
<?php

namespace Tests\Feature;

use App\Enums\CourierTransactionType as Type;
use App\Models\Courier;
use App\Models\CourierTransaction;
use App\Models\Order;
use App\Models\User;
use App\Services\CourierLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class CourierLedgerTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    private function courier(string $name = 'Jasur'): Courier
    {
        $user = $this->makeCourier(name: $name);

        return Courier::query()->where('user_id', $user->id)->firstOrFail();
    }

    private function order(Courier $courier): Order
    {
        return Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => 'delivered',
            'total_price' => '10.00',
            'cash_due' => '10.00',
            'courier_id' => $courier->id,
        ]);
    }

    public function test_collect_and_handover_move_the_cash_debt(): void
    {
        $courier = $this->courier();
        $ledger = app(CourierLedger::class);

        $ledger->record($courier, Type::Collect, '100.00');
        $ledger->record($courier, Type::Collect, '50.50');
        $this->assertSame('150.50', $ledger->cashDebt($courier));

        $ledger->record($courier, Type::Handover, '120.00');
        $this->assertSame('30.50', $ledger->cashDebt($courier));
        $this->assertSame('0.00', $ledger->earningsBalance($courier));
    }

    public function test_signs_are_normalised_by_type(): void
    {
        $courier = $this->courier();
        $ledger = app(CourierLedger::class);

        $ledger->record($courier, Type::Earning, '20.00');
        $penalty = $ledger->record($courier, Type::Penalty, '5.00', 'Kechikdi');
        $ledger->record($courier, Type::Bonus, '3.00', 'Reja');

        $this->assertSame('-5.00', (string) $penalty->fresh()->amount);
        $this->assertSame('18.00', $ledger->earningsBalance($courier));
        $this->assertSame('0.00', $ledger->cashDebt($courier));
    }

    public function test_adjustment_keeps_the_given_sign_and_needs_a_reason(): void
    {
        $courier = $this->courier();
        $ledger = app(CourierLedger::class);

        $ledger->record($courier, Type::Collect, '40.00');
        $ledger->record($courier, Type::Adjustment, '-10.00', 'Hisob xatosi');
        $this->assertSame('30.00', $ledger->cashDebt($courier));

        $this->expectException(ValidationException::class);
        $ledger->record($courier, Type::Adjustment, '5.00');
    }

    public function test_manual_entries_need_a_reason_and_a_non_zero_amount(): void
    {
        $courier = $this->courier();
        $ledger = app(CourierLedger::class);

        try {
            $ledger->record($courier, Type::Bonus, '5.00');
            $this->fail('Sababsiz bonus o\'tib ketdi');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('note', $e->errors());
        }

        try {
            $ledger->record($courier, Type::Collect, '0');
            $this->fail('Nol summa o\'tib ketdi');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('amount', $e->errors());
        }

        $this->assertSame(0, CourierTransaction::query()->count());
    }

    public function test_an_order_is_written_once_per_type(): void
    {
        $courier = $this->courier();
        $order = $this->order($courier);
        $ledger = app(CourierLedger::class);

        $first = $ledger->record($courier, Type::Collect, '10.00', null, null, $order);
        $second = $ledger->record($courier, Type::Collect, '10.00', null, null, $order);

        $this->assertEquals($first->id, $second->id);
        $this->assertSame(1, CourierTransaction::query()->where('order_id', $order->id)->count());
        $this->assertSame('10.00', $ledger->cashDebt($courier));
    }

    public function test_a_payout_cannot_exceed_the_earnings_balance(): void
    {
        $courier = $this->courier();
        $ledger = app(CourierLedger::class);
        $ledger->record($courier, Type::Earning, '30.00');

        try {
            $ledger->record($courier, Type::Payout, '31.00', 'Oylik');
            $this->fail('Ortiqcha to\'lov o\'tib ketdi');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('amount', $e->errors());
        }

        $ledger->record($courier, Type::Payout, '30.00', 'Oylik');
        $this->assertSame('0.00', $ledger->earningsBalance($courier));
    }

    public function test_debtors_lists_only_positive_debts_largest_first(): void
    {
        $small = $this->courier('Kichik');
        $big = $this->courier('Katta');
        $paid = $this->courier('Toladi');
        $ledger = app(CourierLedger::class);

        $ledger->record($small, Type::Collect, '10.00');
        $ledger->record($big, Type::Collect, '90.00');
        $ledger->record($paid, Type::Collect, '20.00');
        $ledger->record($paid, Type::Handover, '20.00');

        $debtors = $ledger->debtors();

        $this->assertSame([$big->id, $small->id], $debtors->pluck('courier.id')->all());
        $this->assertSame('90.00', $debtors->first()['debt']);
        $this->assertSame('100.00', $ledger->totalDebt());
    }

    public function test_earned_today_counts_earning_bonus_and_penalty_only(): void
    {
        $courier = $this->courier();
        $ledger = app(CourierLedger::class);

        $ledger->record($courier, Type::Earning, '20.00');
        $ledger->record($courier, Type::Penalty, '4.00', 'Kechikish');
        $ledger->record($courier, Type::Collect, '500.00');

        $this->assertSame('16.00', $ledger->earnedToday($courier));
    }
}
EOF

echo
echo "T7.1 tayyor. Ishga tushiring:"
echo "./vendor/bin/sail artisan migrate"
echo "./vendor/bin/sail bin pint --dirty"
echo "./vendor/bin/sail artisan test --filter=CourierLedgerTest"
