<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Models\AuditLog;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Services\Couriers\OrderAssignmentService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class CourierAssignmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['telegram.bot_token' => '123456:TEST']);

        Http::preventStrayRequests();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
    }

    private function courier(int $telegramId = 777, bool $onShift = true): Courier
    {
        $user = User::factory()->create();
        $user->forceFill(['telegram_id' => $telegramId, 'locale' => 'en'])->save();
        $factory = Courier::factory()->for($user);

        return ($onShift ? $factory->onShift() : $factory)->create();
    }

    private function order(OrderStatus $status = OrderStatus::Ready, array $extra = []): Order
    {
        return Order::create(array_merge([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => $status,
            'total_price' => '25.00',
            'cash_due' => '25.00',
            'address' => 'Amir Temur 1, Tashkent',
        ], $extra));
    }

    private function service(): OrderAssignmentService
    {
        return app(OrderAssignmentService::class);
    }

    private function assertTold(int $chatId, string $needle): void
    {
        Http::assertSent(fn (Request $r) => (int) ($r->data()['chat_id'] ?? 0) === $chatId
            && str_contains((string) ($r->data()['text'] ?? ''), $needle));
    }

    private function assertRefused(callable $callback, string $key): void
    {
        try {
            $callback();
            $this->fail('Rad etilishi kerak edi: '.$key);
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());
        }
    }

    public function test_staff_assigns_a_ready_order(): void
    {
        $operator = User::factory()->operator()->create();
        $courier = $this->courier();
        $order = $this->order();

        $this->service()->assign($order, $courier, $operator);

        $this->assertSame(OrderStatus::Assigned, $order->status);
        $this->assertSame($courier->id, (int) $order->courier_id);
        $this->assertNotNull($order->assigned_at);
        $this->assertSame('staff', $order->statusLogs()->get()->last()->actor_type);
        $this->assertSame(1, AuditLog::query()->where('action', 'order.courier_assigned')->count());
        $this->assertTold(777, 'is assigned to you');
    }

    public function test_unfit_couriers_and_orders_are_refused(): void
    {
        $admin = User::factory()->admin()->create();
        $order = $this->order();

        $paused = $this->courier(701);
        $paused->forceFill(['on_pause' => true])->save();
        $blocked = $this->courier(702);
        $blocked->forceFill(['status' => 'blocked'])->save();

        foreach ([$this->courier(700, false), $paused, $blocked] as $courier) {
            $this->assertRefused(fn () => $this->service()->assign($order, $courier, $admin), 'courier');
        }

        $own = $this->courier(703);
        $this->assertRefused(fn () => $this->service()->assign($this->order(extra: ['user_id' => $own->user_id]), $own, $admin), 'courier');
        $this->assertRefused(fn () => $this->service()->assign($this->order(OrderStatus::Pending), $own, $admin), 'order');
        $this->assertNull($order->fresh()->courier_id);
    }

    public function test_a_courier_cannot_hold_more_than_the_limit(): void
    {
        config(['courier.max_active_orders' => 1]);
        $admin = User::factory()->admin()->create();
        $courier = $this->courier();
        $this->service()->assign($this->order(), $courier, $admin);

        $this->assertRefused(fn () => $this->service()->assign($this->order(), $courier, $admin), 'courier');
    }

    public function test_customers_cannot_assign(): void
    {
        $this->expectException(AuthorizationException::class);

        $this->service()->assign($this->order(), $this->courier(), User::factory()->create());
    }

    public function test_replacing_needs_a_reason_and_tells_both_couriers(): void
    {
        $admin = User::factory()->admin()->create();
        $first = $this->courier(711);
        $second = $this->courier(712);
        $order = $this->order();
        $this->service()->assign($order, $first, $admin);

        $this->assertRefused(fn () => $this->service()->assign($order, $second, $admin), 'reason');

        $this->service()->assign($order, $second, $admin, 'Flat tyre');

        $this->assertSame(OrderStatus::Assigned, $order->status);
        $this->assertSame($second->id, (int) $order->courier_id);
        $this->assertTold(711, 'removed from you');
        $this->assertTold(712, 'is assigned to you');
        $this->assertSame(1, AuditLog::query()->where('action', 'order.courier_reassigned')->count());
    }

    public function test_replacing_on_the_way_goes_back_to_assigned(): void
    {
        $admin = User::factory()->admin()->create();
        $first = $this->courier(721);
        $order = $this->order(OrderStatus::OnTheWay, ['courier_id' => $first->id]);

        $this->service()->assign($order, $this->courier(722), $admin, 'Accident');

        $this->assertSame(OrderStatus::Assigned, $order->status);
    }

    public function test_unassigning_returns_the_order_to_ready(): void
    {
        $admin = User::factory()->admin()->create();
        $courier = $this->courier(731);
        $order = $this->order();
        $this->service()->assign($order, $courier, $admin);

        $this->assertRefused(fn () => $this->service()->unassign($order, $admin, ' '), 'reason');
        $this->service()->unassign($order, $admin, 'Customer asked to wait');

        $this->assertSame(OrderStatus::Ready, $order->status);
        $this->assertNull($order->courier_id);
        $this->assertNull($order->assigned_at);
        $this->assertTold(731, 'removed from you');
    }

    public function test_an_order_with_collected_money_cannot_change_courier(): void
    {
        $admin = User::factory()->admin()->create();
        $first = $this->courier(741);
        $order = $this->order(OrderStatus::Arrived, ['courier_id' => $first->id, 'payment_status' => PaymentStatus::Collected]);

        $this->assertRefused(fn () => $this->service()->assign($order, $this->courier(742), $admin, 'x'), 'order');
        $this->assertRefused(fn () => $this->service()->unassign($order, $admin, 'x'), 'order');
    }

    public function test_the_orders_table_action_assigns_a_courier(): void
    {
        $this->actingAs(User::factory()->operator()->create());
        $courier = $this->courier();
        $order = $this->order();

        Livewire::test(ListOrders::class)->callTableAction('assignCourier', $order, data: ['courier_id' => $courier->id]);

        $this->assertSame($courier->id, (int) $order->fresh()->courier_id);
    }
}
