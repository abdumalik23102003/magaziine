<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\Live\CourierShiftChanged;
use App\Events\Live\OrderStatusChanged;
use App\Events\Live\PaymentCollected;
use App\Filament\Pages\OperationsBoard;
use App\Models\Apartment;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\TestCase;

class OperationsBoardTest extends TestCase
{
    use RefreshDatabase;

    private function enableLive(): void
    {
        config(['broadcasting.default' => 'reverb', 'live.enabled' => null, 'live.key' => 'test-key']);
    }

    private function order(OrderStatus $status, ?int $courierId = null, ?int $apartmentId = null): Order
    {
        return Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => $status,
            'total_price' => '12000',
            'cash_due' => '12000',
            'courier_id' => $courierId,
            'apartment_id' => $apartmentId,
        ]);
    }

    public function test_board_groups_active_orders_by_column_and_flags_late_ones(): void
    {
        $this->actingAs(User::factory()->operator()->create());
        $late = $this->order(OrderStatus::Preparing);
        $late->forceFill(['eta_at' => now()->subMinutes(5)])->saveQuietly();
        $this->order(OrderStatus::Pending);
        $this->order(OrderStatus::Completed);

        $component = Livewire::test(OperationsBoard::class)->assertOk();
        $columns = $component->instance()->columns();

        $this->assertSame(1, $columns['pending']['total']);
        $this->assertTrue($columns['preparing']['cards'][0]['late']);
        $this->assertArrayNotHasKey('completed', $columns);
    }

    public function test_board_lists_couriers_on_shift_with_their_current_order(): void
    {
        $this->actingAs(User::factory()->operator()->create());
        $courier = Courier::factory()->onShift()->create();
        $order = $this->order(OrderStatus::OnTheWay, $courier->id);

        $couriers = Livewire::test(OperationsBoard::class)->instance()->couriers();

        $this->assertSame($order->id, $couriers->first()['order_id']);
    }

    public function test_board_is_closed_to_customers(): void
    {
        $this->actingAs(User::factory()->create());

        $this->assertFalse(OperationsBoard::canAccess());
    }

    public function test_shift_change_is_broadcast_to_staff_and_apartment_channels(): void
    {
        $this->enableLive();
        $apartment = Apartment::factory()->create(['lat' => 41.2, 'lng' => 69.1]);
        $courier = Courier::factory()->create(['apartment_id' => $apartment->id]);
        Event::fake([CourierShiftChanged::class]);

        $courier->update(['on_shift' => true]);

        Event::assertDispatched(CourierShiftChanged::class, function (CourierShiftChanged $e) use ($courier, $apartment): bool {
            $names = array_map(fn ($c) => $c->name, $e->broadcastOn());

            return $e->courierId === $courier->id && $e->onShift
                && $names === ['private-orders.staff', 'private-apartment.'.$apartment->id.'.orders'];
        });
    }

    public function test_payment_collected_event_and_apartment_channel_on_orders(): void
    {
        $this->enableLive();
        $apartment = Apartment::factory()->create(['lat' => 41.2, 'lng' => 69.1]);
        $order = $this->order(OrderStatus::OnTheWay, null, $apartment->id);
        Event::fake([PaymentCollected::class, OrderStatusChanged::class]);

        $order->update(['payment_status' => PaymentStatus::Collected, 'collected_amount' => '12000', 'status' => OrderStatus::Arrived]);

        Event::assertDispatched(PaymentCollected::class, fn (PaymentCollected $e) => $e->payload['collected_amount'] === 12000
            && $e->broadcastAs() === 'payment.collected');
        Event::assertDispatched(OrderStatusChanged::class, fn (OrderStatusChanged $e) => in_array('private-apartment.'.$apartment->id.'.orders', array_map(fn ($c) => $c->name, $e->broadcastOn()), true));
    }

    public function test_no_live_events_while_live_is_off(): void
    {
        Event::fake([CourierShiftChanged::class, PaymentCollected::class]);

        Courier::factory()->create()->update(['on_shift' => true]);

        Event::assertNotDispatched(CourierShiftChanged::class);
    }
}
