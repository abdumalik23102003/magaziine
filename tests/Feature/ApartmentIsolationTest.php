<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Apartment;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Services\Couriers\CourierOrderService;
use App\Services\Couriers\OrderAssignmentService;
use App\Support\LocalDay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ApartmentIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Apartment $north;

    private Apartment $south;

    protected function setUp(): void
    {
        parent::setUp();

        config(['telegram.bot_token' => '123456:TEST']);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);

        $this->north = Apartment::factory()->create(['lat' => 41.40, 'lng' => 69.20]);
        $this->south = Apartment::factory()->create(['lat' => 41.20, 'lng' => 69.30]);
    }

    private function courierAt(?Apartment $apartment): Courier
    {
        return Courier::factory()->onShift()->create(['apartment_id' => $apartment?->id]);
    }

    private function readyOrderAt(?Apartment $apartment): Order
    {
        return Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => OrderStatus::Ready,
            'total_price' => '25000',
            'cash_due' => '25000',
            'apartment_id' => $apartment?->id,
        ]);
    }

    public function test_courier_open_list_contains_only_own_apartment_orders(): void
    {
        $mine = $this->readyOrderAt($this->north);
        $this->readyOrderAt($this->south);

        $ids = app(CourierOrderService::class)->openOrders($this->courierAt($this->north))->pluck('id')->all();

        $this->assertSame([$mine->id], $ids);
    }

    public function test_courier_cannot_take_an_order_of_another_apartment(): void
    {
        $foreign = $this->readyOrderAt($this->south);

        $this->expectException(ValidationException::class);

        try {
            app(CourierOrderService::class)->take($this->courierAt($this->north), $foreign->id);
        } finally {
            $this->assertNull($foreign->refresh()->courier_id);
        }
    }

    public function test_staff_cannot_assign_a_courier_of_another_apartment(): void
    {
        $order = $this->readyOrderAt($this->south);

        $this->expectException(ValidationException::class);

        app(OrderAssignmentService::class)->assign($order, $this->courierAt($this->north), User::factory()->admin()->create());
    }

    public function test_courier_and_orders_default_to_the_main_apartment(): void
    {
        $order = $this->readyOrderAt(null);
        $this->readyOrderAt($this->south);

        $ids = app(CourierOrderService::class)->openOrders($this->courierAt(null))->pluck('id')->all();

        $this->assertSame([$order->id], $ids);
    }

    public function test_admin_apartment_switch_narrows_lists_and_all_restores_them(): void
    {
        $this->readyOrderAt($this->north);
        $this->readyOrderAt($this->south);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $this->assertSame(2, Order::query()->count());

        $this->post(route('staff.apartment.select'), ['apartment' => $this->north->id])->assertRedirect();
        $this->assertSame(1, Order::query()->count());

        $this->post(route('staff.apartment.select'), ['apartment' => 'all'])->assertRedirect();
        $this->assertSame(2, Order::query()->count());
    }

    public function test_staff_cannot_switch_to_an_apartment_they_do_not_work_at(): void
    {
        $operator = User::factory()->operator()->create();
        $operator->apartments()->attach($this->north->id);

        $this->actingAs($operator)
            ->post(route('staff.apartment.select'), ['apartment' => $this->south->id])
            ->assertForbidden();
    }

    public function test_customers_cannot_use_the_staff_switcher(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('staff.apartment.select'), ['apartment' => 'all'])
            ->assertForbidden();
    }

    public function test_apartment_timezone_is_used_and_falls_back_to_the_shop_zone(): void
    {
        LocalDay::forgetApartmentZones();
        $dubai = Apartment::factory()->create(['lat' => 25.2, 'lng' => 55.3, 'timezone' => 'Asia/Dubai']);
        $broken = Apartment::factory()->create(['lat' => 1.1, 'lng' => 2.2, 'timezone' => 'Mars/Olympus']);

        $this->assertSame('Asia/Dubai', LocalDay::timezoneFor($dubai->id));
        $this->assertSame(LocalDay::timezone(), LocalDay::timezoneFor($broken->id));
        $this->assertSame(LocalDay::timezone(), LocalDay::timezoneFor(null));
    }
}
