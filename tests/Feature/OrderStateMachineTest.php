<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Orders\OrderStateMachine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class OrderStateMachineTest extends TestCase
{
    use RefreshDatabase;

    private function order(OrderStatus $status = OrderStatus::Pending): Order
    {
        return Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => $status,
            'subtotal' => '10.00',
            'total_price' => '10.00',
        ]);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'admin'])->save();

        return $user;
    }

    private function lastLog(Order $order)
    {
        return $order->statusLogs()->get()->last();
    }

    public function test_a_new_order_gets_its_first_log_entry(): void
    {
        $order = $this->order();

        $logs = $order->statusLogs()->get();
        $this->assertCount(1, $logs);
        $this->assertNull($logs[0]->from_status);
        $this->assertSame('pending', $logs[0]->to_status);
        $this->assertSame('system', $logs[0]->actor_type);
    }

    public function test_a_transition_is_logged_with_the_actor_and_note(): void
    {
        $admin = $this->admin();
        $order = $this->order();

        app(OrderStateMachine::class)->transition($order, OrderStatus::Confirmed, $admin, null, 'Called the customer');

        $this->assertSame(OrderStatus::Confirmed, $order->status);
        $log = $this->lastLog($order);
        $this->assertSame('pending', $log->from_status);
        $this->assertSame('confirmed', $log->to_status);
        $this->assertSame($admin->id, $log->actor_id);
        $this->assertSame('staff', $log->actor_type);
        $this->assertSame('Called the customer', $log->note);
    }

    public function test_an_explicit_courier_actor_type_is_kept(): void
    {
        $courierUser = User::factory()->create();
        $order = $this->order(OrderStatus::Assigned);

        app(OrderStateMachine::class)->transition($order, OrderStatus::OnTheWay, $courierUser, 'courier');

        $log = $this->lastLog($order);
        $this->assertSame('courier', $log->actor_type);
        $this->assertSame($courierUser->id, $log->actor_id);
    }

    public function test_an_illegal_transition_is_refused_and_changes_nothing(): void
    {
        $order = $this->order();

        try {
            app(OrderStateMachine::class)->transition($order, OrderStatus::Delivered);
            $this->fail('The transition should have been refused.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
        $this->assertCount(1, $order->statusLogs()->get());
    }

    public function test_the_same_status_is_a_no_op(): void
    {
        $order = $this->order();

        app(OrderStateMachine::class)->transition($order, OrderStatus::Pending);

        $this->assertCount(1, $order->statusLogs()->get());
    }

    public function test_force_skips_steps_but_never_leaves_a_final_status(): void
    {
        $admin = $this->admin();
        $machine = app(OrderStateMachine::class);

        $order = $this->order();
        $machine->transition($order, OrderStatus::OnTheWay, $admin, null, null, true);
        $this->assertSame(OrderStatus::OnTheWay, $order->status);

        $done = $this->order(OrderStatus::Completed);
        try {
            $machine->transition($done, OrderStatus::Pending, $admin, null, null, true);
            $this->fail('A completed order must stay completed.');
        } catch (ValidationException) {
            // kutilgan
        }
        $this->assertSame(OrderStatus::Completed, $done->fresh()->status);
    }

    public function test_cancelling_restores_stock_once(): void
    {
        $admin = $this->admin();
        $variant = ProductVariant::factory()->for(Product::factory())->create(['stock' => 7, 'is_active' => true]);
        $order = $this->order(OrderStatus::Assigned);
        $order->items()->create([
            'product_variant_id' => $variant->id,
            'product_name' => 'P',
            'variant_name' => 'V',
            'price' => '5.00',
            'quantity' => 3,
        ]);

        $machine = app(OrderStateMachine::class);
        $machine->transition($order, OrderStatus::Cancelled, $admin);

        $this->assertSame(OrderStatus::Cancelled, $order->status);
        $this->assertSame(10, (int) $variant->fresh()->stock);
        $this->assertSame('cancelled', $this->lastLog($order)->to_status);
        $this->assertSame('staff', $this->lastLog($order)->actor_type);

        $machine->transition($order, OrderStatus::Cancelled, $admin);
        $this->assertSame(10, (int) $variant->fresh()->stock);
    }

    public function test_a_delivered_order_cannot_be_cancelled_even_by_force(): void
    {
        $order = $this->order(OrderStatus::Delivered);

        try {
            app(OrderStateMachine::class)->transition($order, OrderStatus::Cancelled, $this->admin(), null, null, true);
            $this->fail('The goods are with the customer.');
        } catch (ValidationException) {
            // kutilgan
        }

        $this->assertSame(OrderStatus::Delivered, $order->fresh()->status);
    }

    public function test_a_direct_update_is_logged_with_a_guessed_actor(): void
    {
        $customer = User::factory()->create();
        $order = $this->order();

        $this->actingAs($customer);
        $order->update(['status' => OrderStatus::Confirmed]);
        $this->assertSame('customer', $this->lastLog($order)->actor_type);
        $this->assertSame($customer->id, $this->lastLog($order)->actor_id);

        $this->actingAs($this->admin());
        $order->update(['status' => OrderStatus::Preparing]);
        $this->assertSame('staff', $this->lastLog($order)->actor_type);
    }

    public function test_the_admin_edit_page_changes_the_status_through_the_machine(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $order = $this->order();

        Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
            ->fillForm(['status' => OrderStatus::Confirmed->value])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(OrderStatus::Confirmed, $order->fresh()->status);
        $this->assertSame('staff', $this->lastLog($order)->actor_type);
        $this->assertSame($admin->id, $this->lastLog($order)->actor_id);
    }
}
