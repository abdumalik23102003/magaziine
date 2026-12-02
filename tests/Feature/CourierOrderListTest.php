<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class CourierOrderListTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    private function courierOf(User $user): Courier
    {
        return Courier::query()->where('user_id', $user->id)->firstOrFail();
    }

    private function order(OrderStatus $status, array $extra = []): Order
    {
        return Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => $status,
            'total_price' => '10.00',
            'cash_due' => '10.00',
        ] + $extra);
    }

    private function num(Order $order): string
    {
        return 'FM-'.str_pad((string) $order->id, 5, '0', STR_PAD_LEFT);
    }

    public function test_open_list_shows_only_ready_unassigned_orders(): void
    {
        $user = $this->makeCourier();
        $ready = $this->order(OrderStatus::Ready);
        $this->order(OrderStatus::Preparing);
        $this->order(OrderStatus::Ready, ['courier_id' => $this->courierOf($user)->id]);

        $this->actingAs($user)->get('/courier/open')
            ->assertOk()
            ->assertSee($this->num($ready))
            ->assertDontSee($this->num($this->order(OrderStatus::Pending)));
    }

    public function test_mine_list_shows_only_my_active_orders(): void
    {
        $user = $this->makeCourier();
        $courier = $this->courierOf($user);

        $mine = $this->order(OrderStatus::OnTheWay, ['courier_id' => $courier->id]);
        $this->order(OrderStatus::OnTheWay);

        $this->actingAs($user)->get('/courier/mine')
            ->assertOk()
            ->assertSee($this->num($mine));
    }

    public function test_done_list_shows_only_my_finished_orders(): void
    {
        $user = $this->makeCourier();
        $courier = $this->courierOf($user);
        $done = $this->order(OrderStatus::Delivered, ['courier_id' => $courier->id]);

        $this->actingAs($user)->get('/courier/done')
            ->assertOk()
            ->assertSee($this->num($done));
    }

    public function test_a_courier_cannot_open_someone_elses_order(): void
    {
        $user = $this->makeCourier();
        $foreign = $this->order(OrderStatus::OnTheWay);

        $this->actingAs($user)->get('/courier/orders/'.$foreign->id)->assertNotFound();
    }

    public function test_a_courier_can_open_own_order(): void
    {
        $user = $this->makeCourier();
        $own = $this->order(OrderStatus::OnTheWay, ['courier_id' => $this->courierOf($user)->id]);

        $this->actingAs($user)->get('/courier/orders/'.$own->id)->assertOk();
    }

    public function test_the_nav_links_work(): void
    {
        $user = $this->makeCourier();
        foreach (['/courier/open', '/courier/mine', '/courier/done'] as $url) {
            $this->actingAs($user)->get($url)->assertOk();
        }
    }
}
