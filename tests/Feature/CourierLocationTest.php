<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Services\CourierLocationService;
use App\Services\Telegram\Bot\BotKernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CourierLocationTest extends TestCase
{
    use RefreshDatabase;

    private const COURIER = 880001;

    private const CUSTOMER = 880002;

    private int $updateId = 100;

    protected function setUp(): void
    {
        parent::setUp();

        config(['telegram.bot_token' => '123456:TEST']);

        Http::preventStrayRequests();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
    }

    private function user(int $telegramId): User
    {
        $user = User::factory()->create();
        $user->forceFill(['telegram_id' => $telegramId, 'locale' => 'en', 'telegram_notifications' => true])->save();

        return $user;
    }

    private function courier(): Courier
    {
        return Courier::factory()->for($this->user(self::COURIER))->onShift()->create();
    }

    private function order(Courier $courier, OrderStatus $status = OrderStatus::OnTheWay): Order
    {
        return Order::create([
            'user_id' => $this->user(self::CUSTOMER)->id,
            'customer_name' => 'Ali',
            'status' => $status,
            'total_price' => '25.00',
            'courier_id' => $courier->id,
        ]);
    }

    private function send(string $type, float $lat, ?int $livePeriod = 3600, int $from = self::COURIER): void
    {
        app(BotKernel::class)->handle([
            'update_id' => ++$this->updateId,
            $type => [
                'message_id' => 5,
                'date' => now()->timestamp,
                'chat' => ['id' => $from, 'type' => 'private'],
                'from' => ['id' => $from, 'is_bot' => false, 'first_name' => 'K', 'language_code' => 'en'],
                'location' => array_filter(['latitude' => $lat, 'longitude' => 69.27, 'live_period' => $livePeriod]),
            ],
        ]);
    }

    public function test_live_location_is_stored_and_the_customer_is_told_once(): void
    {
        $courier = $this->courier();
        $order = $this->order($courier);

        $this->send('message', 41.31);
        $this->send('edited_message', 41.32);

        $this->assertSame('41.3200000', $courier->fresh()->last_lat);
        $this->assertStringContainsString('mlat=41.3200000', (string) app(CourierLocationService::class)->urlFor($order->fresh()));

        $told = Http::recorded(fn (Request $r) => (int) ($r->data()['chat_id'] ?? 0) === self::CUSTOMER
            && str_contains((string) ($r->data()['text'] ?? ''), 'live location'));
        $this->assertCount(1, $told);
    }

    public function test_stopping_the_live_location_hides_it(): void
    {
        $courier = $this->courier();
        $order = $this->order($courier);
        $this->send('message', 41.31);

        $this->send('edited_message', 41.31, null);

        $this->assertNull($courier->fresh()->last_lat);
        $this->assertNull(app(CourierLocationService::class)->urlFor($order->fresh()));
    }

    public function test_old_points_and_orders_not_on_the_way_are_hidden(): void
    {
        $courier = $this->courier();
        $assigned = $this->order($courier, OrderStatus::Assigned);
        $this->send('message', 41.31);
        $this->assertNull(app(CourierLocationService::class)->urlFor($assigned));

        $assigned->update(['status' => OrderStatus::OnTheWay]);
        $this->assertNotNull(app(CourierLocationService::class)->urlFor($assigned));

        $this->travel(20)->minutes();
        $this->assertNull(app(CourierLocationService::class)->urlFor($assigned));
    }

    public function test_locations_from_other_people_are_ignored(): void
    {
        $this->user(880003);

        $this->assertFalse(app(CourierLocationService::class)->receive(880003, ['latitude' => 41.3, 'longitude' => 69.2]));
    }
}
