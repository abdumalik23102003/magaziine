<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Support\CourierCurrent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

/** FAZA U, TU.3: kuryer ilovasi, bitta joriy buyurtma. */
class CourierNowCardTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    private function make(int $id, OrderStatus $status): Order
    {
        return (new Order)->forceFill(['id' => $id, 'status' => $status]);
    }

    private function order(User $courierUser, OrderStatus $status, array $extra = []): Order
    {
        $courier = Courier::query()->where('user_id', $courierUser->id)->firstOrFail();

        return Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali Valiyev',
            'phone' => '+998 90 123 45 67',
            'address' => 'Amir Temur ko\'chasi 1',
            'status' => $status,
            'courier_id' => $courier->id,
            'assigned_at' => now(),
            'total_price' => '25.00',
            'cash_due' => '25.00',
        ] + $extra);
    }

    public function test_current_order_prefers_arrived_then_on_the_way_then_oldest_assigned(): void
    {
        $orders = new Collection([
            $this->make(5, OrderStatus::Assigned),
            $this->make(3, OrderStatus::Assigned),
            $this->make(4, OrderStatus::OnTheWay),
            $this->make(9, OrderStatus::Arrived),
        ]);

        $this->assertSame(9, CourierCurrent::pick($orders)->id);
        $this->assertSame(4, CourierCurrent::pick($orders->reject(fn ($o) => $o->id === 9))->id);
        $this->assertSame(3, CourierCurrent::pick($orders->filter(fn ($o) => $o->status === OrderStatus::Assigned))->id);
        $this->assertNull(CourierCurrent::pick(new Collection));
    }

    public function test_distance_needs_both_locations_and_a_fresh_courier_position(): void
    {
        $order = (new Order)->forceFill(['delivery_lat' => '41.3265000', 'delivery_lng' => '69.2285000']);
        $courier = (new Courier)->forceFill(['last_lat' => '41.3111000', 'last_lng' => '69.2797000', 'location_at' => now()]);

        $this->assertEqualsWithDelta(4.6, CourierCurrent::distanceKm($order, $courier), 0.3);

        $courier->location_at = now()->subMinutes(45);
        $this->assertNull(CourierCurrent::distanceKm($order, $courier));

        $this->assertNull(CourierCurrent::distanceKm((new Order)->forceFill([]), (new Courier)->forceFill(['last_lat' => '41.3', 'last_lng' => '69.2', 'location_at' => now()])));
        $this->assertNull(CourierCurrent::distanceKm($order, null));
    }

    public function test_distance_text_uses_meters_below_one_kilometre(): void
    {
        $this->assertSame('850 m', CourierCurrent::distanceText(0.85));
        $this->assertSame('2.4 km', CourierCurrent::distanceText(2.4));
    }

    public function test_mine_page_shows_one_current_card_with_call_map_and_a_big_step(): void
    {
        $user = $this->makeCourier(onShift: true);
        $current = $this->order($user, OrderStatus::OnTheWay);
        $other = $this->order($user, OrderStatus::Assigned);

        $this->actingAs($user)->get('/courier/mine')
            ->assertOk()
            ->assertSee('tel:+998901234567', false)
            ->assertSee('openstreetmap.org', false)
            ->assertSee(__('ux_courier.next'))
            ->assertSee(__('courier.step.arrived'))
            ->assertSee(route('courier.orders.advance', $current->id), false)
            ->assertDontSee(route('courier.orders.advance', $other->id), false)
            ->assertSee(__('ux_courier.others'))
            ->assertSee(url('/courier/orders/'.$other->id), false);
    }

    public function test_list_cards_have_no_button_nested_inside_a_link(): void
    {
        $user = $this->makeCourier(onShift: true);
        $ready = Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali Valiyev',
            'status' => OrderStatus::Ready,
            'total_price' => '25.00',
            'cash_due' => '25.00',
        ]);

        $html = $this->actingAs($user)->get('/courier/open')->assertOk()->getContent();

        $this->assertStringContainsString(route('courier.orders.take', $ready->id), $html);
        $this->assertDoesNotMatchRegularExpression('#<a\b[^>]*>(?:(?!</a>).)*<form#s', $html);
    }

    public function test_collect_form_appears_only_after_arrival(): void
    {
        $user = $this->makeCourier(onShift: true);
        $onTheWay = $this->order($user, OrderStatus::OnTheWay);
        $arrived = $this->order($user, OrderStatus::Arrived);
        $arrived->forceFill(['delivery_code' => '1234'])->save();

        $this->actingAs($user)->get('/courier/orders/'.$onTheWay->id)->assertOk()
            ->assertDontSee(route('courier.orders.collect', $onTheWay->id), false)
            ->assertSee(route('courier.orders.advance', $onTheWay->id), false);

        $this->actingAs($user)->get('/courier/orders/'.$arrived->id)->assertOk()
            ->assertSee(route('courier.orders.collect', $arrived->id), false)
            ->assertSee('name="delivery_code"', false)
            ->assertSee(__('courier.step.delivered'));
    }

    public function test_translations_have_the_same_keys_in_all_languages(): void
    {
        $keys = fn (string $locale): array => array_keys(Arr::dot(require base_path("lang/{$locale}/ux_courier.php")));

        $this->assertSame($keys('uz'), $keys('ru'));
        $this->assertSame($keys('uz'), $keys('en'));
    }
}
