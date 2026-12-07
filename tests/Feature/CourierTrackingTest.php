<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Services\Couriers\CourierLocationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class CourierTrackingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['telegram.bot_token' => '123456:TEST', 'telegram.public_url' => 'https://shop.example']);
        Http::preventStrayRequests();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
    }

    private function courier(): Courier
    {
        $user = User::factory()->create();
        $user->forceFill(['telegram_id' => random_int(100000, 999999999), 'locale' => 'en'])->save();

        return Courier::factory()->for($user)->onShift()->create();
    }

    private function order(Courier $courier, OrderStatus $status): Order
    {
        $customer = User::factory()->create();
        $customer->forceFill(['telegram_id' => random_int(100000, 999999999), 'telegram_notifications' => true, 'locale' => 'en'])->save();

        $order = Order::create([
            'user_id' => $customer->id,
            'customer_name' => 'Ali',
            'status' => $status,
            'total_price' => '25.00',
            'cash_due' => '25.00',
            'courier_id' => $courier->id,
        ]);
        $order->forceFill(['delivery_lat' => 41.3111, 'delivery_lng' => 69.2797])->saveQuietly();

        return $order->refresh();
    }

    private function sentTo(int|string $chatId, ?string $containing = null): int
    {
        return collect(Http::recorded())
            ->filter(fn (array $pair): bool => str_ends_with($pair[0]->url(), '/sendMessage')
                && (string) ($pair[0]['chat_id'] ?? '') === (string) $chatId
                && ($containing === null || str_contains($pair[0]->body(), $containing)))
            ->count();
    }

    public function test_going_on_the_way_with_a_location_gives_the_customer_a_tracking_link(): void
    {
        $courier = $this->courier();
        $order = $this->order($courier, OrderStatus::Assigned);

        $this->actingAs($courier->user)
            ->post(route('courier.orders.advance', $order->id), ['lat' => 41.30, 'lng' => 69.25])
            ->assertRedirect();

        $courier->refresh();
        $this->assertSame(OrderStatus::OnTheWay, $order->refresh()->status);
        $this->assertEqualsWithDelta(41.30, (float) $courier->last_lat, 0.0001);

        Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), '/sendMessage')
            && (string) $r['chat_id'] === (string) $order->user->telegram_id
            && str_contains(json_encode($r['reply_markup'] ?? []), 'https:\/\/shop.example\/track\/'.$order->id));
        $this->assertSame(1, $this->sentTo($courier->user->telegram_id), 'courier is asked once to share live location');
    }

    public function test_app_pings_do_not_repeat_the_customer_message(): void
    {
        $courier = $this->courier();
        $order = $this->order($courier, OrderStatus::OnTheWay);

        $this->actingAs($courier->user)->postJson(route('courier.location'), ['lat' => 41.30, 'lng' => 69.25])->assertOk();
        $this->actingAs($courier->user)->postJson(route('courier.location'), ['lat' => 41.31, 'lng' => 69.26])->assertOk();

        $this->assertSame(1, $this->sentTo($order->user->telegram_id, 'track'));
        $this->assertEqualsWithDelta(41.31, (float) $courier->refresh()->last_lat, 0.0001);
    }

    public function test_a_bad_point_is_rejected(): void
    {
        $courier = $this->courier();

        $this->actingAs($courier->user)->postJson(route('courier.location'), ['lat' => 120, 'lng' => 69.25])->assertUnprocessable();
    }

    public function test_the_tracking_page_needs_a_valid_signature(): void
    {
        $order = $this->order($this->courier(), OrderStatus::OnTheWay);

        $this->get('/track/'.$order->id)->assertForbidden();
        $this->get(URL::temporarySignedRoute('track.show', now()->addHour(), ['order' => $order->id], absolute: false))
            ->assertOk()
            ->assertSee($order->number);
    }

    public function test_position_shows_the_courier_only_while_the_order_is_on_the_way(): void
    {
        $courier = $this->courier();
        $order = $this->order($courier, OrderStatus::OnTheWay);
        app(CourierLocationService::class)->record($courier, 41.30, 69.25);
        $url = URL::temporarySignedRoute('track.position', now()->addHour(), ['order' => $order->id], absolute: false);

        $this->getJson($url)->assertOk()->assertJsonPath('courier.lat', 41.3)->assertJsonPath('destination.lat', 41.3111);

        $order->forceFill(['status' => OrderStatus::Delivered])->saveQuietly();

        $this->getJson($url)->assertOk()->assertJsonPath('courier', null);
    }

    public function test_a_stale_location_is_not_shown(): void
    {
        $courier = $this->courier();
        $order = $this->order($courier, OrderStatus::OnTheWay);
        $courier->forceFill(['last_lat' => 41.3, 'last_lng' => 69.25, 'location_at' => now()->subHour()])->save();

        $this->assertNull(app(CourierLocationService::class)->position($order)['courier']);
        $this->assertNull(app(CourierLocationService::class)->urlFor($order));
    }

    public function test_position_includes_the_route_from_courier_to_customer(): void
    {
        $courier = $this->courier();
        $order = $this->order($courier, OrderStatus::OnTheWay);
        $courier->forceFill(['last_lat' => 41.30, 'last_lng' => 69.25, 'location_at' => now()])->save();

        $position = app(CourierLocationService::class)->position($order);

        $this->assertNotNull($position['route']);
        $this->assertGreaterThan(0, $position['route']['distance_km']);
        $this->assertGreaterThanOrEqual(1, $position['route']['minutes']);
    }

    public function test_purge_clears_locations_of_couriers_off_shift_and_stale_ones(): void
    {
        $onShiftFresh = $this->courier();
        $onShiftFresh->forceFill(['last_lat' => 41.3, 'last_lng' => 69.2, 'location_at' => now()])->save();
        $onShiftOld = $this->courier();
        $onShiftOld->forceFill(['last_lat' => 41.3, 'last_lng' => 69.2, 'location_at' => now()->subDays(8)])->save();
        $offShift = Courier::factory()->create(['on_shift' => false]);
        $offShift->forceFill(['last_lat' => 41.3, 'last_lng' => 69.2, 'location_at' => now()])->save();

        $this->artisan('courier:purge-locations')->assertSuccessful();

        $this->assertNotNull($onShiftFresh->refresh()->location_at);
        $this->assertNull($onShiftOld->refresh()->location_at);
        $this->assertNull($offShift->refresh()->location_at);
    }
}
