<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Filament\Pages\QaOrderConsole;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class QaOrderConsoleTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['qa.enabled' => true]);
    }

    private function order(OrderStatus $status, array $extra = []): Order
    {
        return Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => $status,
            'total_price' => '12.00',
            'cash_due' => '12.00',
        ] + $extra);
    }

    private function courierOf(User $user): Courier
    {
        return Courier::query()->where('user_id', $user->id)->firstOrFail();
    }

    public function test_admin_opens_the_console_and_sees_orders(): void
    {
        $this->order(OrderStatus::Pending);

        $this->actingAs(User::factory()->admin()->create())->get('/admin/qa-orders')
            ->assertOk()
            ->assertSee('Ali');
    }

    public function test_console_is_closed_for_non_admins_and_when_disabled(): void
    {
        $operator = User::factory()->create();
        $operator->forceFill(['role' => 'operator'])->save();

        $this->actingAs($operator)->get('/admin/qa-orders')->assertForbidden();

        config(['qa.enabled' => false]);
        $this->actingAs(User::factory()->admin()->create())->get('/admin/qa-orders')->assertForbidden();
    }

    public function test_staff_buttons_follow_the_state_machine(): void
    {
        $order = $this->order(OrderStatus::Pending);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(QaOrderConsole::class)
            ->call('selectOrder', $order->id)
            ->call('moveTo', 'confirmed');

        $this->assertSame(OrderStatus::Confirmed, $order->refresh()->status);

        // Ruxsat etilmagan o'tish: holat o'zgarmaydi
        Livewire::test(QaOrderConsole::class)
            ->call('selectOrder', $order->id)
            ->call('moveTo', 'delivered');

        $this->assertSame(OrderStatus::Confirmed, $order->refresh()->status);
    }

    public function test_force_move_skips_the_sequence_but_not_final_states(): void
    {
        $order = $this->order(OrderStatus::Pending);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(QaOrderConsole::class)
            ->call('selectOrder', $order->id)
            ->set('forceTo', 'ready')
            ->call('forceMove');

        $this->assertSame(OrderStatus::Ready, $order->refresh()->status);

        $done = $this->order(OrderStatus::Completed);

        Livewire::test(QaOrderConsole::class)
            ->call('selectOrder', $done->id)
            ->set('forceTo', 'ready')
            ->call('forceMove');

        $this->assertSame(OrderStatus::Completed, $done->refresh()->status);
    }

    public function test_full_journey_from_ready_to_completed(): void
    {
        $courierUser = $this->makeCourier(onShift: true);
        $courier = $this->courierOf($courierUser);
        $order = $this->order(OrderStatus::Ready);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(QaOrderConsole::class)
            ->call('selectOrder', $order->id)
            ->set('courierId', $courier->id)
            ->call('takeOrder')
            ->call('advanceOrder')
            ->call('advanceOrder')
            ->call('collectCash')
            ->call('confirmPayment');

        $order->refresh();
        $this->assertSame(OrderStatus::Completed, $order->status);
        $this->assertSame($courier->id, (int) $order->courier_id);
        $this->assertSame(PaymentStatus::Confirmed, $order->payment_status);
    }

    public function test_assign_and_unassign_through_the_console(): void
    {
        $courierUser = $this->makeCourier(onShift: true);
        $courier = $this->courierOf($courierUser);
        $order = $this->order(OrderStatus::Ready);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(QaOrderConsole::class)
            ->call('selectOrder', $order->id)
            ->set('courierId', $courier->id)
            ->call('assignCourier');

        $this->assertSame($courier->id, (int) $order->refresh()->courier_id);

        Livewire::test(QaOrderConsole::class)
            ->call('selectOrder', $order->id)
            ->call('unassignCourier');

        $this->assertNull($order->refresh()->courier_id);
    }

    public function test_courier_cannot_take_without_an_open_shift(): void
    {
        $courierUser = $this->makeCourier();
        $courier = $this->courierOf($courierUser);
        $order = $this->order(OrderStatus::Ready);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(QaOrderConsole::class)
            ->call('selectOrder', $order->id)
            ->set('courierId', $courier->id)
            ->call('takeOrder');

        $this->assertSame(OrderStatus::Ready, $order->refresh()->status);

        Livewire::test(QaOrderConsole::class)
            ->call('selectOrder', $order->id)
            ->set('courierId', $courier->id)
            ->call('startShift')
            ->call('takeOrder');

        $this->assertSame(OrderStatus::Assigned, $order->refresh()->status);
    }

    public function test_fail_marks_the_order_as_not_delivered(): void
    {
        $courierUser = $this->makeCourier(onShift: true);
        $courier = $this->courierOf($courierUser);
        $order = $this->order(OrderStatus::OnTheWay, ['courier_id' => $courier->id]);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(QaOrderConsole::class)
            ->call('selectOrder', $order->id)
            ->set('failReason', 'no_answer')
            ->call('failOrder');

        $this->assertSame(OrderStatus::Failed, $order->refresh()->status);
    }
}
