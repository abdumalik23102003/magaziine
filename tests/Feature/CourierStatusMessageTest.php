<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Services\Orders\OrderStateMachine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CourierStatusMessageTest extends TestCase
{
    use RefreshDatabase;

    private const CUSTOMER = 881001;

    protected function setUp(): void
    {
        parent::setUp();

        config(['telegram.bot_token' => '123456:TEST']);

        Http::preventStrayRequests();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
    }

    /** @param  array<string, mixed>  $extra */
    private function order(OrderStatus $status, array $extra = []): Order
    {
        $user = User::factory()->create();
        $user->forceFill(['telegram_id' => self::CUSTOMER, 'locale' => 'en', 'telegram_notifications' => true])->save();

        return Order::create(array_merge([
            'user_id' => $user->id,
            'customer_name' => 'Ali',
            'status' => $status,
            'total_price' => '25.00',
        ], $extra));
    }

    private function lastMessage(): array
    {
        return Http::recorded(fn (Request $r) => (int) ($r->data()['chat_id'] ?? 0) === self::CUSTOMER)->last()[0]->data();
    }

    public function test_on_the_way_message_has_courier_time_eta_and_location_button(): void
    {
        $courier = Courier::factory()->onShift()->create(['phone' => '+998901112233']);
        $courier->forceFill(['last_lat' => 41.31, 'last_lng' => 69.27, 'location_at' => now()])->save();
        $order = $this->order(OrderStatus::Assigned, ['courier_id' => $courier->id, 'eta_at' => now()->addMinutes(30)]);

        app(OrderStateMachine::class)->transition($order, OrderStatus::OnTheWay, null, 'system');

        $message = $this->lastMessage();
        $this->assertStringContainsString('+998901112233', $message['text']);
        $this->assertStringContainsString('Estimated arrival', $message['text']);
        $this->assertStringContainsString('🕒', $message['text']);
        $this->assertStringContainsString('yandex.uz/maps', json_encode($message['reply_markup'], JSON_UNESCAPED_SLASHES));
    }

    public function test_delivered_message_hides_courier_details(): void
    {
        $courier = Courier::factory()->onShift()->create(['phone' => '+998901112233']);
        $order = $this->order(OrderStatus::Arrived, ['courier_id' => $courier->id]);

        app(OrderStateMachine::class)->transition($order, OrderStatus::Delivered, null, 'system');

        $this->assertStringNotContainsString('+998901112233', $this->lastMessage()['text']);
    }

    public function test_ready_status_stays_silent(): void
    {
        $order = $this->order(OrderStatus::Preparing);
        $before = Http::recorded()->count();

        app(OrderStateMachine::class)->transition($order, OrderStatus::Ready, null, 'system');

        $this->assertSame($before, Http::recorded()->count());
    }
}
