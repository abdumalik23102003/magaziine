<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Couriers\CourierOrderService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class CourierUnavailableItemTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    private function courierOf(User $user): Courier
    {
        return Courier::query()->where('user_id', $user->id)->firstOrFail();
    }

    private function arrivedWithItem(User $user): array
    {
        $variant = ProductVariant::factory()
            ->for(Product::factory()->create(['name' => 'Apple']))
            ->create(['name' => '1 kg', 'price' => '10.00', 'discount_percentage' => null, 'stock' => 10]);

        $order = Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => OrderStatus::Arrived,
            'total_price' => '10.00',
            'cash_due' => '10.00',
            'courier_id' => $this->courierOf($user)->id,
        ]);

        $item = $order->items()->create([
            'product_variant_id' => $variant->id,
            'product_name' => 'Apple',
            'variant_name' => '1 kg',
            'price' => '10.00',
            'quantity' => 1,
        ]);

        return [$order, $item];
    }

    public function test_mark_unavailable_sets_flags(): void
    {
        $user = $this->makeCourier(onShift: true);
        [$order, $item] = $this->arrivedWithItem($user);

        app(CourierOrderService::class)->markUnavailable($this->courierOf($user), $order->id, $item->id, 'out_of_stock');

        $item->refresh();
        $this->assertTrue((bool) $item->is_unavailable);
        $this->assertSame('out_of_stock', $item->unavailable_reason);
    }

    public function test_mark_unavailable_requires_known_reason(): void
    {
        $user = $this->makeCourier(onShift: true);
        [$order, $item] = $this->arrivedWithItem($user);

        $this->expectException(ValidationException::class);
        app(CourierOrderService::class)->markUnavailable($this->courierOf($user), $order->id, $item->id, 'made_up');
    }

    public function test_mark_unavailable_rejects_foreign_order(): void
    {
        $user = $this->makeCourier(onShift: true);
        $other = $this->makeCourier(onShift: true);
        [$order, $item] = $this->arrivedWithItem($other);

        $this->expectException(ModelNotFoundException::class);
        app(CourierOrderService::class)->markUnavailable($this->courierOf($user), $order->id, $item->id, 'other');
    }

    public function test_clear_unavailable_resets_flags(): void
    {
        $user = $this->makeCourier(onShift: true);
        [$order, $item] = $this->arrivedWithItem($user);
        $item->forceFill(['is_unavailable' => true, 'unavailable_reason' => 'damaged'])->save();

        app(CourierOrderService::class)->clearUnavailable($this->courierOf($user), $order->id, $item->id);

        $item->refresh();
        $this->assertFalse((bool) $item->is_unavailable);
        $this->assertNull($item->unavailable_reason);
    }

    public function test_http_mark_and_clear(): void
    {
        $user = $this->makeCourier(onShift: true);
        [$order, $item] = $this->arrivedWithItem($user);

        $this->actingAs($user)
            ->post(route('courier.orders.items.unavailable', [$order->id, $item->id]), ['reason' => 'out_of_stock'])
            ->assertSessionHasNoErrors();
        $this->assertTrue((bool) $item->fresh()->is_unavailable);

        $this->actingAs($user)
            ->post(route('courier.orders.items.available', [$order->id, $item->id]))
            ->assertSessionHasNoErrors();
        $this->assertFalse((bool) $item->fresh()->is_unavailable);
    }

    public function test_order_page_shows_unavailable_button_when_active(): void
    {
        $user = $this->makeCourier(onShift: true);
        [$order] = $this->arrivedWithItem($user);

        $this->actingAs($user)->get('/courier/orders/'.$order->id)
            ->assertOk()
            ->assertSee(__('courier.unavailable.mark'));
    }

    public function test_order_page_hides_button_when_delivered(): void
    {
        $user = $this->makeCourier(onShift: true);
        [$order] = $this->arrivedWithItem($user);
        $order->forceFill(['status' => OrderStatus::Delivered])->save();

        $this->actingAs($user)->get('/courier/orders/'.$order->id)
            ->assertOk()
            ->assertDontSee(__('courier.unavailable.mark'));
    }
}
