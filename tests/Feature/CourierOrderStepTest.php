<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Models\OrderStatusLog;
use App\Models\User;
use App\Services\Couriers\CourierOrderService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class CourierOrderStepTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    private function courierOf(User $user): Courier
    {
        return Courier::query()->where('user_id', $user->id)->firstOrFail();
    }

    private function order(OrderStatus $status, array $extra = []): Order
    {
        return Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => $status,
            'total_price' => '12.00',
            'cash_due' => '12.00',
        ] + $extra);
    }

    public function test_take_assigns_the_order_to_the_courier(): void
    {
        $user = $this->makeCourier(onShift: true);
        $order = $this->order(OrderStatus::Ready);

        app(CourierOrderService::class)->take($this->courierOf($user), $order->id);

        $order->refresh();
        $this->assertSame(OrderStatus::Assigned, $order->status);
        $this->assertNotNull($order->assigned_at);
        $this->assertSame($this->courierOf($user)->id, (int) $order->courier_id);
        $this->assertSame(1, OrderStatusLog::query()
            ->where('order_id', $order->id)->where('to_status', 'assigned')->where('actor_type', 'courier')->count());
    }

    public function test_take_requires_an_open_shift(): void
    {
        $user = $this->makeCourier();
        $order = $this->order(OrderStatus::Ready);

        $this->expectException(ValidationException::class);
        app(CourierOrderService::class)->take($this->courierOf($user), $order->id);
    }

    public function test_take_is_refused_on_pause(): void
    {
        $user = $this->makeCourier(onShift: true);
        $this->courierOf($user)->forceFill(['on_pause' => true])->save();
        $order = $this->order(OrderStatus::Ready);

        $this->expectException(ValidationException::class);
        app(CourierOrderService::class)->take($this->courierOf($user), $order->id);
    }

    public function test_take_is_refused_when_active_limit_is_reached(): void
    {
        config(['courier.max_active_orders' => 1]);
        $user = $this->makeCourier(onShift: true);
        $courier = $this->courierOf($user);
        $this->order(OrderStatus::OnTheWay, ['courier_id' => $courier->id]);
        $second = $this->order(OrderStatus::Ready);

        $this->expectException(ValidationException::class);
        app(CourierOrderService::class)->take($courier, $second->id);
    }

    public function test_take_is_idempotent_under_a_race(): void
    {
        $first = $this->makeCourier(onShift: true);
        $second = $this->makeCourier(onShift: true);
        $order = $this->order(OrderStatus::Ready);

        app(CourierOrderService::class)->take($this->courierOf($first), $order->id);

        $this->expectException(ValidationException::class);
        app(CourierOrderService::class)->take($this->courierOf($second), $order->id);
    }

    public function test_advance_walks_through_all_steps_and_collects_money(): void
    {
        $user = $this->makeCourier(onShift: true);
        $courier = $this->courierOf($user);
        $order = $this->order(OrderStatus::Ready);
        $service = app(CourierOrderService::class);
        $service->take($courier, $order->id);

        $service->advance($courier, $order->id);
        $this->assertSame(OrderStatus::OnTheWay, $order->refresh()->status);

        $service->advance($courier, $order->id);
        $this->assertSame(OrderStatus::Arrived, $order->refresh()->status);

        $service->advance($courier, $order->id);
        $order->refresh();
        $this->assertSame(OrderStatus::Delivered, $order->status);
        $this->assertSame(PaymentStatus::Collected, $order->payment_status);
        $this->assertSame('12.00', (string) $order->collected_amount);
    }

    public function test_advance_is_refused_when_order_is_not_mine(): void
    {
        $user = $this->makeCourier(onShift: true);
        $courier = $this->courierOf($user);
        $foreign = $this->order(OrderStatus::OnTheWay);

        $this->expectException(ModelNotFoundException::class);
        app(CourierOrderService::class)->advance($courier, $foreign->id);
    }

    public function test_http_take_redirects_to_mine(): void
    {
        $user = $this->makeCourier(onShift: true);
        $order = $this->order(OrderStatus::Ready);

        $this->actingAs($user)->post(route('courier.orders.take', $order->id))
            ->assertRedirect(route('courier.mine'));

        $this->assertSame(OrderStatus::Assigned, $order->refresh()->status);
    }
}
