<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Services\Telegram\CourierLocationSender;
use App\Services\Telegram\CourierOrderNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CourierLocationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['telegram.bot_token' => '123456:TEST']);
        Http::preventStrayRequests();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
    }

    private function courier(): Courier
    {
        $user = User::factory()->create();
        $user->forceFill([
            'telegram_id' => random_int(100000, 999999999),
            'locale' => 'en',
        ])->save();

        return Courier::factory()->for($user)->create();
    }

    private function order(Courier $courier, bool $pin = true, OrderStatus $status = OrderStatus::Assigned): Order
    {
        $order = Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => $status,
            'total_price' => '25.00',
            'cash_due' => '25.00',
            'courier_id' => $courier->id,
        ]);

        if ($pin) {
            $order->forceFill(['delivery_lat' => 41.3111, 'delivery_lng' => 69.2797])->saveQuietly();
        }

        return $order->refresh();
    }

    public function test_location_is_sent_to_the_courier_chat(): void
    {
        $courier = $this->courier();

        $this->assertTrue(app(CourierLocationSender::class)->send($this->order($courier), $courier));

        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/sendLocation')
            && (int) $r->data()['chat_id'] === (int) $courier->user->telegram_id
            && abs((float) $r->data()['latitude'] - 41.3111) < 0.0001);
    }

    public function test_nothing_is_sent_without_pin_or_for_other_courier_or_finished_order(): void
    {
        $courier = $this->courier();
        $sender = app(CourierLocationSender::class);

        $this->assertFalse($sender->send($this->order($courier, pin: false), $courier));
        $this->assertFalse($sender->send($this->order($courier, status: OrderStatus::Delivered), $courier));
        $this->assertFalse($sender->send($this->order($this->courier()), $courier));

        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/sendLocation'));
    }

    public function test_assignment_message_carries_the_location_button_only_with_a_pin(): void
    {
        $courier = $this->courier();

        app(CourierOrderNotifier::class)->assigned($this->order($courier), $courier);
        app(CourierOrderNotifier::class)->assigned($this->order($courier, pin: false), $courier);

        $withButton = Http::recorded(fn (Request $r) => str_contains($r->url(), '/sendMessage')
            && str_contains(json_encode($r->data()), 'cl:'));

        $this->assertCount(1, $withButton);
    }

    public function test_courier_app_button_posts_the_location(): void
    {
        $courier = $this->courier();
        $order = $this->order($courier);

        $this->actingAs($courier->user)->post(route('courier.orders.location', $order->id))
            ->assertRedirect();

        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/sendLocation'));
    }
}
