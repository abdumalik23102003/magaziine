<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Services\Couriers\CourierOrderService;
use App\Services\Couriers\OrderAssignmentService;
use App\Support\Qa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class QaScenarioTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    private function ownReadyOrder(User $courierUser): Order
    {
        return Order::create([
            'user_id' => $courierUser->id,
            'customer_name' => 'Kuryer o\'zi',
            'status' => OrderStatus::Ready,
            'total_price' => '12.00',
            'cash_due' => '12.00',
        ]);
    }

    public function test_courier_cannot_take_their_own_order(): void
    {
        $user = $this->makeCourier(onShift: true);
        $courier = Courier::query()->where('user_id', $user->id)->firstOrFail();
        $order = $this->ownReadyOrder($user);

        try {
            app(CourierOrderService::class)->take($courier, $order->id);
            $this->fail('ValidationException kutilgan edi.');
        } catch (ValidationException $e) {
            $this->assertSame((string) __('courier.error.own_order'), $e->errors()['order'][0]);
        }

        $order->refresh();
        $this->assertNull($order->courier_id);
        $this->assertSame(OrderStatus::Ready, $order->status);
    }

    public function test_staff_cannot_assign_a_courier_to_their_own_order(): void
    {
        $user = $this->makeCourier(onShift: true);
        $courier = Courier::query()->where('user_id', $user->id)->firstOrFail();
        $order = $this->ownReadyOrder($user);

        $this->expectException(ValidationException::class);

        try {
            app(OrderAssignmentService::class)->assign($order, $courier, User::factory()->admin()->create());
        } finally {
            $this->assertNull($order->refresh()->courier_id);
        }
    }

    public function test_qa_flag_lets_a_courier_take_their_own_order_outside_production(): void
    {
        config(['qa.allow_own_orders' => true]);
        $user = $this->makeCourier(onShift: true);
        $courier = Courier::query()->where('user_id', $user->id)->firstOrFail();
        $order = $this->ownReadyOrder($user);

        app(CourierOrderService::class)->take($courier, $order->id);

        $this->assertSame($courier->id, $order->refresh()->courier_id);
    }

    public function test_qa_own_order_flag_is_ignored_in_production(): void
    {
        config(['qa.allow_own_orders' => true]);
        $this->app->detectEnvironment(fn (): string => 'production');

        $this->assertFalse(Qa::allowsOwnOrders());
    }

    public function test_own_order_message_exists_in_all_languages(): void
    {
        foreach (['uz', 'ru', 'en'] as $locale) {
            app()->setLocale($locale);
            $this->assertNotSame('courier.error.own_order', __('courier.error.own_order'), $locale);
        }
    }
}
