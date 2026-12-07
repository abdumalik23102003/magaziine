<?php

namespace Tests\Feature;

use App\Enums\CourierTransactionType as Type;
use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\CourierTransaction;
use App\Models\Order;
use App\Models\User;
use App\Services\Couriers\CourierCustody;
use App\Services\Couriers\CourierLedger;
use App\Services\Couriers\CourierOrderService;
use App\Services\Orders\CashierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class CourierCustodyTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
    }

    private function courierOf(User $user): Courier
    {
        return Courier::query()->where('user_id', $user->id)->firstOrFail();
    }

    private function order(OrderStatus $status = OrderStatus::Ready, string $cash = '150000.00'): Order
    {
        return Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => $status,
            'total_price' => $cash,
            'cash_due' => $cash,
        ]);
    }

    private function debt(Courier $courier): string
    {
        return app(CourierLedger::class)->cashDebt($courier);
    }

    private function rows(Order $order, Type $type): int
    {
        return CourierTransaction::query()->where('order_id', $order->id)->where('type', $type->value)->count();
    }

    private function deliver(Courier $courier, Order $order): void
    {
        $service = app(CourierOrderService::class);
        $service->take($courier, $order->id);
        $service->advance($courier, $order->id);
        $service->advance($courier, $order->id);
        $service->advance($courier, $order->id);
    }

    public function test_taking_an_order_puts_the_amount_on_the_courier_and_no_earning_yet(): void
    {
        $courier = $this->courierOf($this->makeCourier(onShift: true));
        DB::table('couriers')->where('id', $courier->id)->update(['delivery_rate' => '20000']);
        $order = $this->order();

        app(CourierOrderService::class)->take($courier, $order->id);

        $this->assertSame('150000.00', $this->debt($courier));
        $this->assertSame('0.00', app(CourierLedger::class)->earningsBalance($courier));
        $this->assertSame(1, $this->rows($order, Type::Custody));
    }

    public function test_saving_the_order_again_does_not_duplicate_custody(): void
    {
        $courier = $this->courierOf($this->makeCourier(onShift: true));
        $order = $this->order();
        app(CourierOrderService::class)->take($courier, $order->id);

        $order->refresh()->update(['customer_name' => 'Vali']);
        app(CourierCustody::class)->sync($order->refresh());

        $this->assertSame(1, $this->rows($order, Type::Custody));
        $this->assertSame('150000.00', $this->debt($courier));
    }

    public function test_removing_the_courier_releases_custody_and_retaking_opens_a_new_cycle(): void
    {
        $courier = $this->courierOf($this->makeCourier(onShift: true));
        $order = $this->order();
        $service = app(CourierOrderService::class);

        $service->take($courier, $order->id);
        $order->refresh()->forceFill(['courier_id' => null, 'status' => OrderStatus::Ready])->save();

        $this->assertSame('0.00', $this->debt($courier));
        $this->assertSame(1, $this->rows($order, Type::CustodyRelease));

        $service->take($courier, $order->id);

        $this->assertSame('150000.00', $this->debt($courier));
        $this->assertSame(2, $this->rows($order, Type::Custody));
    }

    public function test_reassigning_moves_custody_to_the_new_courier(): void
    {
        $first = $this->courierOf($this->makeCourier(onShift: true, name: 'Bir'));
        $second = $this->courierOf($this->makeCourier(onShift: true, name: 'Ikki'));
        $order = $this->order();

        app(CourierOrderService::class)->take($first, $order->id);
        $order->refresh()->forceFill(['courier_id' => $second->id])->save();

        $this->assertSame('0.00', $this->debt($first));
        $this->assertSame('150000.00', $this->debt($second));
    }

    public function test_cancelled_and_failed_orders_release_custody(): void
    {
        $courier = $this->courierOf($this->makeCourier(onShift: true));
        $cancelled = $this->order();
        $failed = $this->order();
        $service = app(CourierOrderService::class);

        $service->take($courier, $cancelled->id);
        $cancelled->refresh()->cancel();
        $this->assertSame('0.00', $this->debt($courier));

        $service->take($courier, $failed->id);
        $service->advance($courier, $failed->id);
        $service->fail($courier, $failed->id, (string) config('courier.failed_reasons.0'));

        $this->assertSame('0.00', $this->debt($courier));
    }

    public function test_full_cycle_debt_at_take_earning_only_after_cashier_closes(): void
    {
        $courierUser = $this->makeCourier(onShift: true);
        $courier = $this->courierOf($courierUser);
        DB::table('couriers')->where('id', $courier->id)->update(['delivery_rate' => '20000']);
        $order = $this->order();
        $admin = User::factory()->admin()->create();

        $this->deliver($courier, $order);

        $this->assertSame('150000.00', $this->debt($courier));
        $this->assertSame('0.00', app(CourierLedger::class)->earningsBalance($courier));

        app(CashierService::class)->confirm($order->refresh(), $admin);

        $this->assertSame(OrderStatus::Completed, $order->refresh()->status);
        $this->assertSame('150000.00', $this->debt($courier));
        $this->assertSame('20000.00', app(CourierLedger::class)->earningsBalance($courier));
        $this->assertSame(0, $this->rows($order, Type::Collect));
        $this->assertSame(1, $this->rows($order, Type::Earning));

        app(CourierLedger::class)->record($courier, Type::Handover, '150000', null, $admin);

        $this->assertSame('0.00', $this->debt($courier));
    }

    public function test_collected_amount_difference_is_adjusted_on_confirm(): void
    {
        $courier = $this->courierOf($this->makeCourier(onShift: true));
        $order = $this->order();
        $admin = User::factory()->admin()->create();

        $this->deliver($courier, $order);
        $order->refresh()->forceFill(['collected_amount' => '140000.00'])->save();

        app(CashierService::class)->confirm($order->refresh(), $admin);

        $this->assertSame('140000.00', $this->debt($courier));
        $this->assertSame(1, $this->rows($order, Type::Adjustment));
    }

    public function test_legacy_order_without_custody_still_records_collect_on_confirm(): void
    {
        $courier = $this->courierOf($this->makeCourier(onShift: true));
        $admin = User::factory()->admin()->create();

        $order = Order::withoutEvents(fn () => Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Eski',
            'status' => OrderStatus::Delivered,
            'total_price' => '90000.00',
            'cash_due' => '90000.00',
            'courier_id' => $courier->id,
            'collected_amount' => '90000.00',
            'collected_at' => now(),
            'payment_status' => 'collected',
        ]));

        app(CashierService::class)->confirm($order->refresh(), $admin);

        $this->assertSame(1, $this->rows($order, Type::Collect));
        $this->assertSame(0, $this->rows($order, Type::Custody));
        $this->assertNotNull(
            CourierTransaction::query()
                ->where('order_id', $order->id)
                ->where('type', Type::Collect->value)
                ->value('shift_id')
        );
        $this->assertSame('90000.00', $this->debt($courier));
    }

    public function test_prepaid_order_with_zero_cash_creates_no_custody(): void
    {
        $courier = $this->courierOf($this->makeCourier(onShift: true));
        $order = $this->order(cash: '0.00');

        app(CourierOrderService::class)->take($courier, $order->id);

        $this->assertSame(0, $this->rows($order, Type::Custody));
        $this->assertSame('0.00', $this->debt($courier));
    }

    public function test_holdings_show_cash_in_hand_and_pending_earnings_for_open_orders(): void
    {
        $courier = $this->courierOf($this->makeCourier(onShift: true));
        DB::table('couriers')->where('id', $courier->id)->update(['delivery_rate' => '20000']);
        $service = app(CourierOrderService::class);

        foreach ([$this->order(cash: '100000.00'), $this->order(cash: '50000.00')] as $order) {
            $service->take($courier, $order->id);
        }

        $holdings = app(CourierCustody::class)->holdings([$courier]);

        $this->assertSame('150000.00', $holdings[$courier->id]['custody']);
        $this->assertSame('40000.00', $holdings[$courier->id]['pending']);
        $this->assertSame(2, $holdings[$courier->id]['orders']);
    }

    public function test_backfill_command_opens_custody_for_old_open_orders_once(): void
    {
        $courier = $this->courierOf($this->makeCourier(onShift: true));

        $order = Order::withoutEvents(fn () => Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Eski',
            'status' => OrderStatus::OnTheWay,
            'total_price' => '70000.00',
            'cash_due' => '70000.00',
            'courier_id' => $courier->id,
        ]));

        $this->artisan('courier:backfill-custody')->assertSuccessful();
        $this->artisan('courier:backfill-custody')->assertSuccessful();

        $this->assertSame(1, $this->rows($order, Type::Custody));
        $this->assertSame('70000.00', $this->debt($courier));
    }

    public function test_new_ledger_types_are_cash_and_labelled(): void
    {
        $this->assertTrue(Type::Custody->affectsCash());
        $this->assertTrue(Type::CustodyRelease->affectsCash());
        $this->assertSame(1, Type::Custody->sign());
        $this->assertSame(-1, Type::CustodyRelease->sign());
        $this->assertNotSame('', Type::Custody->label());
        $this->assertStringNotContainsString('courier_account.type', Type::CustodyRelease->label());
    }

    public function test_account_page_and_cashier_accounts_show_the_new_lines(): void
    {
        app()->setLocale('en');
        $user = $this->makeCourier(onShift: true);
        $courier = $this->courierOf($user);
        app(CourierOrderService::class)->take($courier, $this->order()->id);

        $this->actingAs($user)->get('/courier/account')
            ->assertOk()
            ->assertSee('In undelivered orders')
            ->assertSee('Pending (not closed)');

        $this->actingAs(User::factory()->admin()->create())->get('/admin/courier-accounts')
            ->assertOk()
            ->assertSee(__('custody.to_hand_over', [], 'uz'))
            ->assertSee(__('custody.earned', [], 'uz'));
    }
}
