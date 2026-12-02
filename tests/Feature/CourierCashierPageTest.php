<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Filament\Pages\Cashier;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CourierCashierPageTest extends TestCase
{
    use RefreshDatabase;

    private function order(OrderStatus $status = OrderStatus::Pending): Order
    {
        return Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali Valiyev',
            'status' => $status,
            'total_price' => '25.00',
        ]);
    }

    public function test_only_admin_and_moderator_can_open_the_cashier(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get(Cashier::getUrl())->assertOk();
        $this->actingAs(User::factory()->moderator()->create())->get(Cashier::getUrl())->assertOk();
        $this->actingAs(User::factory()->operator()->create())->get(Cashier::getUrl())->assertForbidden();
    }

    public function test_active_orders_are_listed_newest_first(): void
    {
        $first = $this->order();
        $this->order(OrderStatus::Completed);
        $this->order(OrderStatus::Cancelled);
        $second = $this->order(OrderStatus::Preparing);

        $page = Livewire::actingAs(User::factory()->moderator()->create())->test(Cashier::class)
            ->assertOk()
            ->assertSee($first->number);

        $this->assertSame([$second->id, $first->id], $page->instance()->orders->pluck('id')->all());
        $this->assertSame(1, $page->instance()->counts['pending']);
    }

    public function test_polling_marks_new_orders_and_signals_once(): void
    {
        $this->order();
        $page = Livewire::actingAs(User::factory()->moderator()->create())->test(Cashier::class);

        $page->call('refreshOrders')->assertNotDispatched('cashier-new-orders');

        $new = $this->order();

        $page->call('refreshOrders')
            ->assertDispatched('cashier-new-orders')
            ->assertSet('freshIds', [$new->id]);

        $page->call('refreshOrders')->assertNotDispatched('cashier-new-orders');
        $page->call('markSeen', $new->id)->assertSet('freshIds', []);
    }
}
