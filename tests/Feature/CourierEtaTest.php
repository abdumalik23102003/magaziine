<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\User;
use App\Services\Orders\EtaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CourierEtaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // 05:00 UTC = Toshkentda 10:00.
        $this->travelTo(Carbon::parse('2026-12-02 05:00:00', 'UTC'));
    }

    private function order(string $method = 'express'): Order
    {
        return Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => OrderStatus::Ready,
            'total_price' => '25.00',
            'delivery_method' => $method,
        ]);
    }

    private function local(Order $order): ?string
    {
        return $order->fresh()->eta_at?->setTimezone('Asia/Tashkent')->format('d.m H:i');
    }

    public function test_eta_follows_the_courier_steps(): void
    {
        $order = $this->order();

        $order->update(['status' => OrderStatus::Assigned]);
        $this->assertSame('02.12 10:45', $this->local($order));
        $this->assertNotNull($order->fresh()->assigned_at);

        $this->travel(10)->minutes();
        $order->update(['status' => OrderStatus::OnTheWay]);
        $this->assertSame('02.12 10:35', $this->local($order));

        $this->travel(5)->minutes();
        $order->update(['status' => OrderStatus::Arrived]);
        $this->assertSame('02.12 10:15', $this->local($order));
    }

    public function test_slot_deliveries_are_not_promised_before_the_slot(): void
    {
        $evening = $this->order('evening');
        $evening->update(['status' => OrderStatus::Assigned]);
        $this->assertSame('02.12 20:00', $this->local($evening));

        $morning = $this->order('morning');
        $morning->update(['status' => OrderStatus::Assigned]);
        $this->assertSame('03.12 09:00', $this->local($morning));
    }

    public function test_eta_is_cleared_when_the_order_goes_back_to_ready(): void
    {
        $order = $this->order();
        $order->update(['status' => OrderStatus::Assigned]);

        $order->update(['status' => OrderStatus::Ready]);

        $this->assertNull($this->local($order));
    }

    public function test_changing_the_delivery_method_recalculates(): void
    {
        $order = $this->order();
        $order->update(['status' => OrderStatus::Assigned]);

        $order->update(['delivery_method' => 'evening']);

        $this->assertSame('02.12 20:00', $this->local($order));
    }

    public function test_staff_sets_the_time_with_a_reason(): void
    {
        $operator = User::factory()->operator()->create();
        $order = $this->order();
        $order->update(['status' => OrderStatus::Assigned]);

        try {
            app(EtaService::class)->set($order, 90, $operator, '');
            $this->fail('Sababsiz o\'tmasligi kerak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reason', $e->errors());
        }

        app(EtaService::class)->set($order, 90, $operator, 'Traffic');

        $this->assertSame('02.12 11:30', $this->local($order));
        $this->assertSame(1, AuditLog::query()->where('action', 'order.eta_changed')->count());
    }
}
