<?php

namespace Tests\Feature;

use App\Enums\CourierTransactionType as Type;
use App\Models\Courier;
use App\Models\CourierTransaction;
use App\Models\Order;
use App\Models\User;
use App\Services\Couriers\CourierLedger;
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
        // Bu test faqat Collect idempotency'sini tekshiradi.
        // Order uchun avtomatik Custody yozuvini yaratmaymiz.
        $order = Order::withoutEvents(fn () => $this->order($courier));
        $ledger = app(CourierLedger::class);

        $first = $ledger->record($courier, Type::Collect, '10.00', null, null, $order);
        $second = $ledger->record($courier, Type::Collect, '10.00', null, null, $order);

        $this->assertEquals($first->id, $second->id);
        $this->assertSame(
            1,
            CourierTransaction::query()
                ->where('order_id', $order->id)
                ->where('type', Type::Collect->value)
                ->count()
        );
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
