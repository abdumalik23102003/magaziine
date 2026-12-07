<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourierOrderItemsUiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->variant = ProductVariant::factory()
            ->for(Product::factory()->create(['name' => 'Green apple']))
            ->create(['name' => '1 kg', 'price' => '10.00', 'discount_percentage' => null, 'stock' => 20]);
    }

    private function order(OrderStatus $status = OrderStatus::Pending, ?User $owner = null): Order
    {
        $order = Order::create([
            'user_id' => ($owner ?? $this->user)->id,
            'customer_name' => 'Ali',
            'status' => $status,
            'subtotal' => '20.00',
            'total_price' => '20.00',
            'cash_due' => '20.00',
            'phone' => '+998901234567',
            'address' => 'Amir Temur 1, Tashkent',
        ]);
        $order->items()->create([
            'product_variant_id' => $this->variant->id,
            'product_name' => 'Green apple',
            'variant_name' => '1 kg',
            'price' => '10.00',
            'quantity' => 2,
        ]);
        $this->variant->decrement('stock', 2);

        return $order;
    }

    public function test_the_owner_changes_a_quantity_and_the_totals_follow(): void
    {
        $order = $this->order();
        $item = $order->items()->firstOrFail();

        $this->actingAs($this->user)
            ->put(route('orders.items.update', [$order, $item]), ['quantity' => 3])
            ->assertSessionHasNoErrors();

        $this->assertSame(3, (int) $item->fresh()->quantity);
        $this->assertSame('30.00', $order->fresh()->subtotal);
        // Ombor: 20 - 2 (buyurtma) - 1 (qo'shimcha).
        $this->assertSame('17.000', $this->variant->fresh()->stock);
    }

    public function test_removing_a_line_returns_stock(): void
    {
        $order = $this->order();
        $keep = $order->items()->create([
            'product_variant_id' => ProductVariant::factory()->for(Product::factory()->create())->create(['stock' => 5, 'price' => '4.00', 'discount_percentage' => null])->id,
            'product_name' => 'Other', 'variant_name' => '1', 'price' => '4.00', 'quantity' => 1,
        ]);
        $item = $order->items()->where('product_name', 'Green apple')->firstOrFail();

        $this->actingAs($this->user)->delete(route('orders.items.remove', [$order, $item]))->assertSessionHasNoErrors();

        $this->assertNull($item->fresh());
        $this->assertNotNull($keep->fresh());
        $this->assertSame('20.000', $this->variant->fresh()->stock);
    }

    public function test_someone_elses_order_is_not_found(): void
    {
        $order = $this->order(owner: User::factory()->create());
        $item = $order->items()->firstOrFail();

        $this->actingAs($this->user)->put(route('orders.items.update', [$order, $item]), ['quantity' => 5])->assertNotFound();
        $this->actingAs($this->user)->delete(route('orders.items.remove', [$order, $item]))->assertNotFound();
        $this->assertSame(2, (int) $item->fresh()->quantity);
    }

    public function test_a_line_from_another_order_cannot_be_changed_through_this_one(): void
    {
        $mine = $this->order();
        $other = $this->order();
        $foreign = $other->items()->firstOrFail();

        $this->actingAs($this->user)
            ->put(route('orders.items.update', [$mine, $foreign]), ['quantity' => 9])
            ->assertSessionHasErrors();

        $this->assertSame(2, (int) $foreign->fresh()->quantity);
    }

    public function test_after_the_courier_picks_up_the_customer_cannot_edit(): void
    {
        $order = $this->order(OrderStatus::OnTheWay);
        $item = $order->items()->firstOrFail();

        $this->actingAs($this->user)
            ->put(route('orders.items.update', [$order, $item]), ['quantity' => 5])
            ->assertSessionHasErrors('order');

        $this->assertSame(2, (int) $item->fresh()->quantity);
        $this->actingAs($this->user)->get(route('orders.show', $order))->assertOk()->assertDontSee('Add item');
    }

    public function test_the_order_page_shows_the_editor_only_while_editable(): void
    {
        $editable = $this->order(OrderStatus::Assigned);

        $this->actingAs($this->user)->get(route('orders.show', $editable))->assertOk()->assertSee(__('checkout.order.remove'));
    }

    public function test_quantity_is_validated(): void
    {
        $order = $this->order();
        $item = $order->items()->firstOrFail();

        $this->actingAs($this->user)
            ->put(route('orders.items.update', [$order, $item]), ['quantity' => 0])
            ->assertSessionHasErrors('quantity');
    }
}
