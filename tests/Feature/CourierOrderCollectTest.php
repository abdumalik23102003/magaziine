<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Models\OrderStatusLog;
use App\Models\User;
use App\Services\Couriers\CourierOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class CourierOrderCollectTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    private function courierOf(User $user): Courier
    {
        return Courier::query()->where('user_id', $user->id)->firstOrFail();
    }

    private function arrivedFor(User $user, array $extra = []): Order
    {
        return Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => OrderStatus::Arrived,
            'total_price' => '20.00',
            'cash_due' => '20.00',
            'courier_id' => $this->courierOf($user)->id,
        ] + $extra);
    }

    public function test_collect_marks_delivered_and_records_cash(): void
    {
        $user = $this->makeCourier(onShift: true);
        $order = $this->arrivedFor($user);

        app(CourierOrderService::class)->collect($this->courierOf($user), $order->id, '18.00');

        $order->refresh();
        $this->assertSame(OrderStatus::Delivered, $order->status);
        $this->assertSame(PaymentStatus::Collected, $order->payment_status);
        $this->assertSame('18.00', (string) $order->collected_amount);
        $this->assertSame('courier', OrderStatusLog::query()
            ->where('order_id', $order->id)->where('to_status', 'delivered')->value('actor_type'));
    }

    public function test_collect_without_amount_uses_cash_due(): void
    {
        $user = $this->makeCourier(onShift: true);
        $order = $this->arrivedFor($user);

        app(CourierOrderService::class)->collect($this->courierOf($user), $order->id, null);

        $this->assertSame('20.00', (string) $order->refresh()->collected_amount);
    }

    public function test_delivery_code_is_required_when_set(): void
    {
        $user = $this->makeCourier(onShift: true);
        $order = $this->arrivedFor($user, ['delivery_code' => '4321']);

        try {
            app(CourierOrderService::class)->collect($this->courierOf($user), $order->id, '20.00', null);
            $this->fail('Kod talab qilinishi kerak edi.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('order', $e->errors());
        }

        app(CourierOrderService::class)->collect($this->courierOf($user), $order->id, '20.00', '4321');
        $this->assertSame(OrderStatus::Delivered, $order->refresh()->status);
    }

    public function test_collect_rejects_the_wrong_status(): void
    {
        $user = $this->makeCourier(onShift: true);
        $order = $this->arrivedFor($user);
        $order->forceFill(['status' => OrderStatus::OnTheWay])->save();

        $this->expectException(ValidationException::class);
        app(CourierOrderService::class)->collect($this->courierOf($user), $order->id, '20.00');
    }

    public function test_fail_requires_a_known_reason(): void
    {
        $user = $this->makeCourier(onShift: true);
        $order = $this->arrivedFor($user);

        $this->expectException(ValidationException::class);
        app(CourierOrderService::class)->fail($this->courierOf($user), $order->id, 'made_up');
    }

    public function test_fail_marks_the_order_failed(): void
    {
        $user = $this->makeCourier(onShift: true);
        $order = $this->arrivedFor($user);

        app(CourierOrderService::class)->fail($this->courierOf($user), $order->id, 'refused', 'Eshik ochmadi');

        $order->refresh();
        $this->assertSame(OrderStatus::Failed, $order->status);
        $this->assertSame('refused', $order->failed_reason);
        $this->assertSame('Eshik ochmadi', $order->courier_note);
        $this->assertSame('courier', OrderStatusLog::query()
            ->where('order_id', $order->id)->where('to_status', 'failed')->value('actor_type'));
    }

    public function test_http_collect_and_fail(): void
    {
        $user = $this->makeCourier(onShift: true);
        $order = $this->arrivedFor($user);

        $this->actingAs($user)->post(route('courier.orders.collect', $order->id), ['collected_amount' => '20.00'])
            ->assertRedirect(route('courier.done'));

        $failed = $this->arrivedFor($user);
        $this->actingAs($user)->post(route('courier.orders.fail', $failed->id), ['reason' => 'no_answer'])
            ->assertRedirect(route('courier.done'));

        $this->assertSame(OrderStatus::Delivered, $order->refresh()->status);
        $this->assertSame(OrderStatus::Failed, $failed->refresh()->status);
    }
}
