<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Filament\Pages\Cashier;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Support\LocalDay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class CourierCashierFiltersTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    private function order(OrderStatus $status = OrderStatus::Pending, ?Courier $courier = null): Order
    {
        return Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali Valiyev',
            'status' => $status,
            'total_price' => '25.00',
            'courier_id' => $courier?->id,
        ]);
    }

    private function courier(): Courier
    {
        $user = $this->makeCourier(onShift: true);

        return Courier::query()->where('user_id', $user->id)->firstOrFail();
    }

    private function page()
    {
        return Livewire::actingAs(User::factory()->moderator()->create())->test(Cashier::class);
    }

    public function test_the_status_filter_replaces_the_tab_condition(): void
    {
        $this->order(OrderStatus::Pending);
        $done = $this->order(OrderStatus::Completed);

        $page = $this->page();
        $this->assertNotContains($done->id, $page->instance()->orders->pluck('id')->all());

        $page->set('statusFilter', 'completed');
        $this->assertSame([$done->id], $page->instance()->orders->pluck('id')->all());
    }

    public function test_the_courier_filter_picks_one_courier_or_nobody(): void
    {
        $courier = $this->courier();
        $mine = $this->order(OrderStatus::Assigned, $courier);
        $free = $this->order(OrderStatus::Ready);

        $page = $this->page();

        $page->set('courierFilter', (string) $courier->id);
        $this->assertSame([$mine->id], $page->instance()->orders->pluck('id')->all());

        $page->set('courierFilter', 'none');
        $this->assertSame([$free->id], $page->instance()->orders->pluck('id')->all());
    }

    public function test_the_date_filter_uses_the_shop_day(): void
    {
        $old = $this->order();
        $old->forceFill(['created_at' => now()->subDays(10)])->save();
        $new = $this->order();

        $today = now()->timezone(LocalDay::timezone())->format('Y-m-d');
        $page = $this->page();

        $page->set('dateFrom', $today);
        $this->assertSame([$new->id], $page->instance()->orders->pluck('id')->all());

        $page->set('dateFrom', '')->set('dateTo', now()->timezone(LocalDay::timezone())->subDays(5)->format('Y-m-d'));
        $this->assertSame([$old->id], $page->instance()->orders->pluck('id')->all());
    }

    public function test_a_broken_date_is_ignored_and_filters_can_be_cleared(): void
    {
        $order = $this->order();
        $page = $this->page();

        $page->set('dateFrom', '2026-13-45')->set('statusFilter', 'cancelled');
        $this->assertSame([], $page->instance()->orders->pluck('id')->all());

        $page->call('clearFilters')->assertSet('statusFilter', '')->assertSet('dateFrom', '');
        $this->assertSame([$order->id], $page->instance()->orders->pluck('id')->all());
    }
}
