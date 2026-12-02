<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Filament\Pages\Cashier;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class LivePagesTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    private function enableLive(): void
    {
        config(['broadcasting.default' => 'reverb', 'live.enabled' => null, 'live.key' => 'test-key']);
    }

    private function order(User $owner): Order
    {
        return Order::create([
            'user_id' => $owner->id,
            'customer_name' => 'Ali',
            'status' => OrderStatus::Pending,
            'total_price' => '12.00',
            'cash_due' => '12.00',
        ]);
    }

    public function test_customer_order_pages_declare_their_live_channel(): void
    {
        $owner = User::factory()->create();
        // Mini App marshrutlari faqat Telegram orqali kirgan mijozga ochiladi.
        $owner->forceFill(['telegram_id' => 555002, 'locale' => 'uz'])->save();
        $order = $this->order($owner);
        $channel = 'data-live-channel="customer.'.$owner->id.'"';

        $this->actingAs($owner)->get(route('orders.show', $order))->assertOk()
            ->assertSee($channel, false)
            ->assertSee('data-live-match="'.$order->id.'"', false)
            ->assertDontSee('live-refresh.js', false);

        $this->actingAs($owner)->get(route('tma.orders.show', $order))->assertOk()->assertSee($channel, false);
        $this->actingAs($owner)->get(route('tma.orders.index'))->assertOk()->assertSee($channel, false);

        $this->enableLive();

        $this->actingAs($owner)->get(route('orders.show', $order))->assertOk()->assertSee('js/live-refresh.js', false);
        $this->actingAs($owner)->get(route('tma.orders.show', $order))->assertOk()->assertSee('js/live-refresh.js', false);
    }

    public function test_courier_pages_listen_to_the_right_channels(): void
    {
        $user = $this->makeCourier();
        $id = $user->courier->id;

        $this->actingAs($user)->get('/courier/open')->assertOk()
            ->assertSee('data-live-channel="couriers.open courier.'.$id.'"', false)
            ->assertDontSee('live-refresh.js', false);

        $this->actingAs($user)->get('/courier/mine')->assertOk()
            ->assertSee('data-live-channel="courier.'.$id.'"', false);

        $this->enableLive();

        $this->actingAs($user)->get('/courier/open')->assertOk()->assertSee('js/live-refresh.js', false);
    }

    public function test_cashier_polls_slowly_only_when_live_is_on(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(Cashier::class)->assertSeeHtml('wire:poll.10s="refreshOrders"');

        $this->enableLive();

        Livewire::test(Cashier::class)
            ->assertSeeHtml('wire:poll.60s="refreshOrders"')
            ->assertSeeHtml("MagLive.private('orders.staff'");
    }
}
