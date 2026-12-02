<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Support\OrderTimeline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CourierTimelineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // 05:00 UTC = Toshkentda 10:00.
        $this->travelTo(Carbon::parse('2026-12-02 05:00:00', 'UTC'));
    }

    private function courier(): Courier
    {
        $user = User::factory()->create(['name' => 'Bekzod Kuryer']);

        return Courier::factory()->for($user)->create(['phone' => '+998 90 000-00-02']);
    }

    private function order(?User $owner = null): Order
    {
        return Order::create([
            'user_id' => ($owner ?? User::factory()->create())->id,
            'customer_name' => 'Ali',
            'status' => OrderStatus::Pending,
            'total_price' => '25.00',
        ]);
    }

    private function move(Order $order, OrderStatus $to, array $extra = []): void
    {
        $this->travel(5)->minutes();
        $order->update(['status' => $to] + $extra);
    }

    public function test_steps_show_when_each_stage_started(): void
    {
        $order = $this->order();
        $this->move($order, OrderStatus::Preparing);
        $this->move($order, OrderStatus::Ready);
        $this->move($order, OrderStatus::Assigned, ['courier_id' => $this->courier()->id]);

        $data = OrderTimeline::for($order->fresh(), 'en');

        $this->assertSame([true, true, true, false, false, false], array_column($data['steps'], 'done'));
        $this->assertSame(['10:00', '10:05', '10:15', null, null, null], array_column($data['steps'], 'at'));
        $this->assertSame('Bekzod Kuryer', $data['courier']['name']);
        $this->assertSame('+998900000002', $data['courier']['tel']);
    }

    public function test_the_courier_is_hidden_before_assignment_and_after_delivery(): void
    {
        $order = $this->order();
        $courier = $this->courier();
        $order->update(['courier_id' => $courier->id]);
        $this->assertNull(OrderTimeline::for($order->fresh())['courier']);

        $this->move($order, OrderStatus::Delivered);

        $data = OrderTimeline::for($order->fresh());
        $this->assertNull($data['courier']);
        $this->assertNull($data['eta']);
        $this->assertTrue($data['steps'][5]['done']);
    }

    public function test_a_cancelled_order_keeps_the_stages_it_reached(): void
    {
        $order = $this->order();
        $this->move($order, OrderStatus::Preparing);
        $this->move($order, OrderStatus::Cancelled);

        $data = OrderTimeline::for($order->fresh(), 'uz');

        $this->assertSame('Bekor qilindi', $data['closed']['label']);
        $this->assertSame([true, true, false, false, false, false], array_column($data['steps'], 'done'));
    }

    public function test_the_site_and_the_mini_app_show_the_courier_phone(): void
    {
        $owner = User::factory()->create();
        $owner->forceFill(['telegram_id' => 555001, 'locale' => 'uz'])->save();
        $order = $this->order($owner);
        $this->move($order, OrderStatus::OnTheWay, ['courier_id' => $this->courier()->id]);

        $this->actingAs($owner)->get(route('orders.show', $order))->assertOk()->assertSee('+998 90 000-00-02');
        $this->actingAs($owner)->get(route('tma.orders.show', $order))->assertOk()->assertSee('+998 90 000-00-02')->assertSee('Kuryer');
    }

    public function test_bot_lines_include_the_courier(): void
    {
        $order = $this->order();
        $this->move($order, OrderStatus::Assigned, ['courier_id' => $this->courier()->id]);

        $text = implode("\n", OrderTimeline::botLines($order->fresh()));

        $this->assertStringContainsString('Bekzod Kuryer', $text);
        $this->assertStringContainsString('10:05', $text);
    }
}
