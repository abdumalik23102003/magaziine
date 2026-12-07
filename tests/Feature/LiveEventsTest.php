<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Events\Live\OrderContentEdited;
use App\Events\Live\OrderCourierChanged;
use App\Events\Live\OrderPlaced;
use App\Events\Live\OrderStatusChanged;
use App\Models\Courier;
use App\Models\Order;
use App\Models\OrderEditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Laravel\Reverb\ReverbServiceProvider;
use Tests\TestCase;

class LiveEventsTest extends TestCase
{
    use RefreshDatabase;

    private const EVENTS = [OrderPlaced::class, OrderStatusChanged::class, OrderCourierChanged::class, OrderContentEdited::class];

    private function enableLive(): void
    {
        config(['broadcasting.default' => 'reverb', 'live.enabled' => null, 'live.key' => 'test-key']);
    }

    private function order(?User $owner = null, OrderStatus $status = OrderStatus::Pending, ?int $courierId = null): Order
    {
        return Order::create([
            'user_id' => ($owner ?? User::factory()->create())->id,
            'customer_name' => 'Ali',
            'status' => $status,
            'total_price' => '12.00',
            'cash_due' => '12.00',
            'courier_id' => $courierId,
        ]);
    }

    /** @return list<string> */
    private function channelsOf(object $event): array
    {
        $names = array_map(fn ($channel) => $channel->name, $event->broadcastOn());
        // Punkt kanali (apartment.{id}.orders) OperationsBoardTest da tekshiriladi.
        $names = array_values(array_filter($names, fn (string $name): bool => ! str_starts_with($name, 'private-apartment.')));
        sort($names);

        return $names;
    }

    /** @return list<string> */
    private function expected(string ...$names): array
    {
        sort($names);

        return $names;
    }

    public function test_nothing_is_dispatched_while_live_is_off(): void
    {
        Event::fake(self::EVENTS);

        $order = $this->order();
        $order->update(['status' => OrderStatus::Confirmed]);

        foreach (self::EVENTS as $event) {
            Event::assertNotDispatched($event);
        }
    }

    public function test_new_order_goes_to_staff_only(): void
    {
        $this->enableLive();
        Event::fake(self::EVENTS);

        $order = $this->order();

        Event::assertDispatched(OrderPlaced::class, fn (OrderPlaced $e) => $e->orderId === $order->id
            && $e->broadcastAs() === 'order.placed'
            && $this->channelsOf($e) === $this->expected('private-orders.staff'));
    }

    public function test_status_change_reaches_staff_customer_and_courier_without_private_data(): void
    {
        $this->enableLive();
        $owner = User::factory()->create();
        $courier = Courier::factory()->create();
        $order = $this->order($owner, OrderStatus::Preparing, $courier->id);

        Event::fake(self::EVENTS);
        $order->update(['status' => OrderStatus::Ready]);

        Event::assertDispatched(OrderStatusChanged::class, function (OrderStatusChanged $e) use ($owner, $courier) {
            $this->assertSame('ready', $e->payload['status']);
            $this->assertSame('preparing', $e->payload['from']);
            $this->assertArrayNotHasKey('phone', $e->payload);
            $this->assertArrayNotHasKey('address', $e->payload);

            return $e->broadcastAs() === 'order.status'
                && $this->channelsOf($e) === $this->expected('private-orders.staff', 'private-customer.'.$owner->id, 'private-courier.'.$courier->id);
        });
    }

    public function test_ready_order_without_courier_is_announced_to_the_open_pool(): void
    {
        $this->enableLive();
        $owner = User::factory()->create();
        $order = $this->order($owner, OrderStatus::Preparing);

        Event::fake(self::EVENTS);
        $order->update(['status' => OrderStatus::Ready]);

        Event::assertDispatched(OrderStatusChanged::class, fn (OrderStatusChanged $e) => $this->channelsOf($e)
            === $this->expected('private-orders.staff', 'private-customer.'.$owner->id, 'private-couriers.open'));
    }

    public function test_courier_change_reaches_old_and_new_courier_and_the_pool(): void
    {
        $this->enableLive();
        $owner = User::factory()->create();
        $a = Courier::factory()->create();
        $b = Courier::factory()->create();
        $order = $this->order($owner, OrderStatus::Assigned, $a->id);

        Event::fake(self::EVENTS);
        $order->update(['courier_id' => $b->id]);

        Event::assertDispatched(OrderCourierChanged::class, fn (OrderCourierChanged $e) => $e->broadcastAs() === 'order.courier'
            && $this->channelsOf($e) === $this->expected('private-orders.staff', 'private-customer.'.$owner->id, 'private-courier.'.$a->id, 'private-courier.'.$b->id));

        $order->update(['courier_id' => null]);

        Event::assertDispatched(OrderCourierChanged::class, fn (OrderCourierChanged $e) => $e->courierId === null
            && $this->channelsOf($e) === $this->expected('private-orders.staff', 'private-customer.'.$owner->id, 'private-courier.'.$b->id, 'private-couriers.open'));
    }

    public function test_edit_log_broadcasts_the_changed_item_types(): void
    {
        $this->enableLive();
        $order = $this->order();

        Event::fake(self::EVENTS);

        OrderEditLog::query()->create([
            'order_id' => $order->id,
            'actor_id' => null,
            'actor_type' => 'staff',
            'action' => 'item_added',
            'changes' => ['ops' => [['type' => 'item_added']], 'totals' => ['from' => [], 'to' => []]],
            'reason' => null,
        ]);

        Event::assertDispatched(OrderContentEdited::class, fn (OrderContentEdited $e) => $e->broadcastAs() === 'order.edited'
            && $e->payload['ops'] === ['item_added']
            && $e->payload['by'] === 'staff');
    }

    private function authorizeChannel(?User $user, string $channel): TestResponse
    {
        if (! class_exists(ReverbServiceProvider::class)) {
            $this->markTestSkipped('laravel/reverb o\'rnatilmagan.');
        }

        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test',
            'broadcasting.connections.reverb.options.host' => 'localhost',
            'broadcasting.connections.reverb.options.port' => 8080,
            'broadcasting.connections.reverb.options.scheme' => 'http',
            'broadcasting.connections.reverb.options.useTLS' => false,
        ]);

        // Kanallar ilova yuklanganda "null" drayverga yozilgan: Reverb drayverida qayta ro'yxatdan o'tkazamiz.
        Broadcast::purge('reverb');
        require base_path('routes/channels.php');

        $request = $user ? $this->actingAs($user) : $this;

        return $request->post('/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => 'private-'.$channel]);
    }

    public function test_staff_channel_is_for_staff_only(): void
    {
        $this->authorizeChannel(User::factory()->admin()->create(), 'orders.staff')->assertOk();
        $this->authorizeChannel(User::factory()->operator()->create(), 'orders.staff')->assertOk();
        $this->authorizeChannel(User::factory()->create(), 'orders.staff')->assertForbidden();
        $this->authorizeChannel(null, 'orders.staff')->assertForbidden();
    }

    public function test_customer_channel_is_for_its_owner_only(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();

        $this->authorizeChannel($me, 'customer.'.$me->id)->assertOk();
        $this->authorizeChannel($me, 'customer.'.$other->id)->assertForbidden();
    }

    public function test_courier_channels_are_for_active_couriers_only(): void
    {
        $mine = Courier::factory()->create();
        $other = Courier::factory()->create();
        $blocked = Courier::factory()->blocked()->create();

        $this->authorizeChannel($mine->user, 'courier.'.$mine->id)->assertOk();
        $this->authorizeChannel($mine->user, 'courier.'.$other->id)->assertForbidden();
        $this->authorizeChannel($blocked->user, 'courier.'.$blocked->id)->assertForbidden();

        $this->authorizeChannel($mine->user, 'couriers.open')->assertOk();
        $this->authorizeChannel($blocked->user, 'couriers.open')->assertForbidden();
        $this->authorizeChannel(User::factory()->create(), 'couriers.open')->assertForbidden();
    }
}
