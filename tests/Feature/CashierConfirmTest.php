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
use App\Services\Couriers\CourierLedger;
use App\Services\Couriers\ShiftSettlement;
use App\Services\Orders\CashierService;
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
        $this->assertSame(
            0,
            CourierTransaction::query()
                ->where('order_id', $order->id)
                ->where('type', Type::Collect->value)
                ->count()
        );

        $this->assertSame(
            1,
            CourierTransaction::query()
                ->where('order_id', $order->id)
                ->where('type', Type::Custody->value)
                ->count()
        );

        $this->assertNotNull(
            CourierTransaction::query()
                ->where('order_id', $order->id)
                ->where('type', Type::Earning->value)
                ->value('shift_id')
        );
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
