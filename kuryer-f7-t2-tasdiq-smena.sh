#!/usr/bin/env bash
set -euo pipefail
ROOT="$(pwd)"
if [ ! -f "$ROOT/artisan" ]; then echo "Loyiha ildizida ishga tushiring"; exit 1; fi
if [ ! -f "$ROOT/app/Services/CourierLedger.php" ]; then echo "Avval kuryer-f7-t1-ledger.sh ni ishga tushiring"; exit 1; fi
BK="$ROOT/storage/app/script-backups/$(date +%Y%m%d-%H%M%S)"
bk() { mkdir -p "$ROOT/$(dirname "$1")"; if [ -f "$ROOT/$1" ]; then mkdir -p "$BK/$(dirname "$1")"; cp "$ROOT/$1" "$BK/$1"; fi; }

bk app/Services/CashierService.php
cat > "$ROOT/app/Services/CashierService.php" <<'EOF'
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
EOF

bk app/Services/ShiftSettlement.php
cat > "$ROOT/app/Services/ShiftSettlement.php" <<'EOF'
<?php

namespace App\Services;

use App\Enums\CourierTransactionType;
use App\Models\Courier;
use App\Models\CourierShift;
use App\Models\User;
use App\Support\Money;
use App\Support\Staff;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Smena qabuli: kuryer smenani yopgach, kassir topshirilgan naqdni kiritadi.
 * Farq = yig'ilgan - topshirilgan (musbat: kam topshirdi). Farq qarzda o'zi qoladi:
 * collect to'liq yoziladi, handover esa faqat topshirilgan summaga.
 */
class ShiftSettlement
{
    public function __construct(private CourierLedger $ledger, private AuditLogger $audit) {}

    /** Yopilgan, puli bor, hali qabul qilinmagan smenalar. @return Collection<int, CourierShift> */
    public function pending(): Collection
    {
        return CourierShift::query()
            ->with('courier.user:id,name')
            ->whereNotNull('ended_at')
            ->whereNull('closed_by')
            ->where('cash_collected', '>', 0)
            ->orderBy('ended_at')
            ->get();
    }

    public function settle(CourierShift $shift, string|int|float $handed, User $actor, ?string $note = null): CourierShift
    {
        if (! Staff::isModerator($actor) || ! $actor->is_active) {
            $this->fail('forbidden');
        }

        $handedCents = Money::cents($handed);
        if ($handedCents < 0) {
            $this->fail('amount_negative');
        }

        $note = $note !== null ? trim($note) : null;

        return DB::transaction(function () use ($shift, $handedCents, $actor, $note): CourierShift {
            $locked = CourierShift::query()->whereKey($shift->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->ended_at === null) {
                $this->fail('shift_open');
            }

            if ($locked->closed_by !== null) {
                $this->fail('shift_settled');
            }

            $difference = Money::cents($locked->cash_collected) - $handedCents;

            if ($difference !== 0 && ($note === null || $note === '')) {
                $this->fail('difference_note');
            }

            if ($handedCents > 0) {
                $courier = Courier::withTrashed()->findOrFail($locked->courier_id);
                $this->ledger->record($courier, CourierTransactionType::Handover, Money::format($handedCents), $note, $actor, null, $locked);
            }

            $locked->forceFill([
                'cash_handed' => Money::format($handedCents),
                'difference' => Money::format($difference),
                'closed_by' => $actor->getKey(),
            ])->save();

            $this->audit->record('courier.shift_settled', $locked, null, [
                'collected' => (string) $locked->cash_collected,
                'handed' => Money::format($handedCents),
                'difference' => Money::format($difference),
                'note' => $note,
            ], $actor);

            return $locked->refresh();
        });
    }

    private function fail(string $key): never
    {
        throw ValidationException::withMessages(['shift' => (string) __('courier_account.error.'.$key)]);
    }
}
EOF

bk tests/Feature/CashierConfirmTest.php
cat > "$ROOT/tests/Feature/CashierConfirmTest.php" <<'EOF'
<?php

namespace Tests\Feature;

use App\Enums\CourierTransactionType as Type;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Courier;
use App\Models\CourierShift;
use App\Models\CourierTransaction;
use App\Models\Order;
use App\Models\User;
use App\Services\CashierService;
use App\Services\CourierLedger;
use App\Services\ShiftSettlement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class CashierConfirmTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    private function courier(string $rate = '0'): Courier
    {
        $user = $this->makeCourier(onShift: true);
        $courier = Courier::query()->where('user_id', $user->id)->firstOrFail();
        $courier->forceFill(['delivery_rate' => $rate])->save();

        return $courier;
    }

    private function delivered(Courier $courier, string $collected = '100.00'): Order
    {
        $order = Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => OrderStatus::Delivered,
            'total_price' => $collected,
            'cash_due' => $collected,
            'courier_id' => $courier->id,
        ]);
        $order->forceFill([
            'payment_status' => PaymentStatus::Collected->value,
            'collected_amount' => $collected,
            'collected_at' => now(),
        ])->save();

        return $order->refresh();
    }

    public function test_confirm_completes_the_order_and_writes_collect_and_earning(): void
    {
        $courier = $this->courier('20.00');
        $order = $this->delivered($courier);
        $admin = User::factory()->admin()->create();

        $done = app(CashierService::class)->confirm($order, $admin);

        $this->assertSame(OrderStatus::Completed, $done->status);
        $this->assertSame(PaymentStatus::Confirmed, $done->payment_status);
        $this->assertEquals($admin->id, $done->confirmed_by);
        $this->assertNotNull($done->confirmed_at);

        $ledger = app(CourierLedger::class);
        $this->assertSame('100.00', $ledger->cashDebt($courier));
        $this->assertSame('20.00', $ledger->earningsBalance($courier));
        $this->assertNotNull(CourierTransaction::query()->where('type', 'collect')->value('shift_id'));
    }

    public function test_confirming_twice_is_refused_and_does_not_double_write(): void
    {
        $courier = $this->courier('5.00');
        $order = $this->delivered($courier);
        $moderator = User::factory()->moderator()->create();
        $service = app(CashierService::class);

        $service->confirm($order, $moderator);

        try {
            $service->confirm($order, $moderator);
            $this->fail('Ikkinchi tasdiq o\'tib ketdi');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('payment', $e->errors());
        }

        $this->assertSame(2, CourierTransaction::query()->count());
    }

    public function test_an_operator_cannot_confirm(): void
    {
        $order = $this->delivered($this->courier());

        $this->expectException(ValidationException::class);
        app(CashierService::class)->confirm($order, User::factory()->operator()->create());
    }

    public function test_an_order_that_is_not_delivered_cannot_be_confirmed(): void
    {
        $courier = $this->courier();
        $order = $this->delivered($courier);
        $order->forceFill(['status' => OrderStatus::OnTheWay->value])->save();

        $this->expectException(ValidationException::class);
        app(CashierService::class)->confirm($order, User::factory()->admin()->create());
    }

    public function test_a_prepaid_order_writes_only_the_earning(): void
    {
        $courier = $this->courier('7.00');
        $order = $this->delivered($courier, '0.00');

        app(CashierService::class)->confirm($order, User::factory()->admin()->create());

        $this->assertSame(0, CourierTransaction::query()->where('type', 'collect')->count());
        $this->assertSame('7.00', app(CourierLedger::class)->earningsBalance($courier));
    }

    private function closedShift(Courier $courier, string $collected): CourierShift
    {
        $shift = CourierShift::query()->where('courier_id', $courier->id)->firstOrFail();
        $shift->forceFill(['ended_at' => now(), 'cash_collected' => $collected])->save();

        return $shift->refresh();
    }

    public function test_settlement_with_the_exact_amount_clears_the_debt(): void
    {
        $courier = $this->courier();
        app(CashierService::class)->confirm($this->delivered($courier, '80.00'), User::factory()->admin()->create());
        $shift = $this->closedShift($courier, '80.00');
        $moderator = User::factory()->moderator()->create();

        $this->assertCount(1, app(ShiftSettlement::class)->pending());

        $settled = app(ShiftSettlement::class)->settle($shift, '80.00', $moderator);

        $this->assertSame('0.00', (string) $settled->difference);
        $this->assertEquals($moderator->id, $settled->closed_by);
        $this->assertSame('0.00', app(CourierLedger::class)->cashDebt($courier));
        $this->assertCount(0, app(ShiftSettlement::class)->pending());
    }

    public function test_a_shortfall_needs_a_note_and_stays_as_debt(): void
    {
        $courier = $this->courier();
        app(CashierService::class)->confirm($this->delivered($courier, '80.00'), User::factory()->admin()->create());
        $shift = $this->closedShift($courier, '80.00');
        $moderator = User::factory()->moderator()->create();
        $service = app(ShiftSettlement::class);

        try {
            $service->settle($shift, '70.00', $moderator);
            $this->fail('Sababsiz farq o\'tib ketdi');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('shift', $e->errors());
        }

        $settled = $service->settle($shift, '70.00', $moderator, 'Qaytim yetmadi');

        $this->assertSame('10.00', (string) $settled->difference);
        $this->assertSame('10.00', app(CourierLedger::class)->cashDebt($courier));
    }

    public function test_an_open_or_settled_shift_cannot_be_settled(): void
    {
        $courier = $this->courier();
        $open = CourierShift::query()->where('courier_id', $courier->id)->firstOrFail();
        $moderator = User::factory()->moderator()->create();
        $service = app(ShiftSettlement::class);

        try {
            $service->settle($open, '0', $moderator);
            $this->fail('Ochiq smena qabul qilindi');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('shift', $e->errors());
        }

        $shift = $this->closedShift($courier, '10.00');
        $service->settle($shift, '10.00', $moderator);

        $this->expectException(ValidationException::class);
        $service->settle($shift, '10.00', $moderator);
    }
}
EOF

echo
echo "T7.2 tayyor. Ishga tushiring:"
echo "./vendor/bin/sail bin pint --dirty"
echo "./vendor/bin/sail artisan test --filter=CashierConfirmTest"
