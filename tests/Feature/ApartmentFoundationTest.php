<?php

namespace Tests\Feature;

use App\Models\Apartment;
use App\Models\Courier;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Apartments\ApartmentContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class ApartmentFoundationTest extends TestCase
{
    use MakesCouriers, RefreshDatabase;

    private function order(?int $apartmentId = null): Order
    {
        $order = Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => 'pending',
            'total_price' => '10000.00',
        ]);

        if ($apartmentId) {
            $order->forceFill(['apartment_id' => $apartmentId])->saveQuietly();
        }

        return $order->fresh();
    }

    public function test_main_apartment_exists_after_migration(): void
    {
        $main = Apartment::main();

        $this->assertNotNull($main);
        $this->assertSame(Apartment::MAIN_SLUG, $main->slug);
    }

    public function test_new_order_defaults_to_main_apartment(): void
    {
        $this->assertSame(Apartment::main()->id, $this->order()->apartment_id);
    }

    public function test_new_staff_is_attached_to_main_apartment(): void
    {
        $operator = User::factory()->operator()->create();

        $this->assertSame([Apartment::main()->id], $operator->apartments()->pluck('apartments.id')->all());
    }

    public function test_admin_sees_all_apartments(): void
    {
        $second = Apartment::factory()->create();
        $a = $this->order();
        $b = $this->order($second->id);

        $this->actingAs(User::factory()->admin()->create());

        $this->assertEqualsCanonicalizing([$a->id, $b->id], Order::query()->pluck('id')->all());
    }

    public function test_staff_of_other_apartment_does_not_see_orders_and_couriers(): void
    {
        $second = Apartment::factory()->create();
        $mainOrder = $this->order();
        $secondOrder = $this->order($second->id);

        $courierUser = $this->makeCourier();
        $courier = Courier::withoutGlobalScopes()->where('user_id', $courierUser->id)->firstOrFail();
        $courier->forceFill(['apartment_id' => $second->id])->saveQuietly();

        $operator = User::factory()->operator()->create();
        $operator->apartments()->sync([$second->id]);

        $this->actingAs($operator);
        $this->assertSame([$secondOrder->id], Order::query()->pluck('id')->all());
        $this->assertSame(1, Courier::query()->count());

        $mainOperator = User::factory()->operator()->create();
        $this->actingAs($mainOperator);
        $this->assertSame([$mainOrder->id], Order::query()->pluck('id')->all());
        $this->assertSame(0, Courier::query()->where('id', $courier->id)->count());
    }

    public function test_admin_links_staff_courier_and_product_to_second_apartment(): void
    {
        $second = Apartment::factory()->create();
        $operator = User::factory()->operator()->create();
        $courierUser = $this->makeCourier();
        $courier = Courier::withoutGlobalScopes()->where('user_id', $courierUser->id)->firstOrFail();
        $product = Product::factory()->create();

        $second->staff()->attach($operator->id);
        $second->couriers()->save($courier);
        $second->products()->attach($product->id, ['stock' => 5, 'price' => '1000.00']);

        $this->assertTrue($second->staff()->whereKey($operator->id)->exists());
        $this->assertSame($second->id, $courier->fresh()->apartment_id);
        $this->assertSame(5, (int) $second->products()->first()->pivot->stock);
    }

    public function test_context_uses_selected_apartment_only_if_allowed(): void
    {
        $second = Apartment::factory()->create();
        $operator = User::factory()->operator()->create();
        $ctx = app(ApartmentContext::class);

        $this->assertFalse($ctx->select($operator, $second->id));
        $operator->apartments()->attach($second->id);
        $this->assertTrue($ctx->select($operator, $second->id));
        $this->assertSame($second->id, $ctx->current($operator)->id);
    }

    public function test_customer_context_is_main_by_default(): void
    {
        $this->assertSame(Apartment::main()->id, app(ApartmentContext::class)->current(User::factory()->create())->id);
    }

    public function test_only_admin_can_manage_apartments(): void
    {
        $this->assertTrue(User::factory()->admin()->create()->can('viewAny', Apartment::class));
        $this->assertFalse(User::factory()->operator()->create()->can('viewAny', Apartment::class));
        $this->assertFalse(User::factory()->moderator()->create()->can('create', Apartment::class));
    }
}
