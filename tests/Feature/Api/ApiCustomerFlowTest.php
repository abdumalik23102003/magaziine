<?php

namespace Tests\Feature\Api;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;

class ApiCustomerFlowTest extends ApiTestCase
{
    private function variant(int $stock = 10, int $price = 50000): ProductVariant
    {
        $product = Product::factory()->create(['name' => 'Green apple', 'slug' => 'green-apple', 'is_active' => true]);

        return ProductVariant::factory()->for($product)->create(['price' => $price, 'discount_percentage' => null, 'stock' => $stock, 'is_active' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function checkoutPayload(): array
    {
        return [
            'name' => 'Ali Valiyev', 'phone' => '+998901112233', 'city' => 'Tashkent', 'address' => 'Amir Temur 1',
            'delivery_method' => array_key_first(config('shop.delivery_methods')),
            'payment_method' => array_key_first(config('shop.payment_methods')),
            'delivery_lat' => 41.3111, 'delivery_lng' => 69.2797,
        ];
    }

    public function test_catalog_endpoints_are_public_and_paginated(): void
    {
        $variant = $this->variant();

        $this->getJson('/api/v1/products')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'slug', 'name', 'variants' => [['id', 'price', 'final_price', 'in_stock']]]], 'links', 'meta' => ['current_page', 'per_page', 'total']])
            ->assertJsonPath('data.0.slug', 'green-apple');

        $this->getJson('/api/v1/products?q=green')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/products?q=zzz')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/products/green-apple')->assertOk()->assertJsonPath('data.variants.0.id', $variant->id);
        $this->getJson('/api/v1/categories')->assertOk()->assertJsonStructure(['data']);
        $this->getJson('/api/v1/brands')->assertOk()->assertJsonStructure(['data']);
        $this->getJson('/api/v1/apartments')->assertOk()->assertJsonStructure(['data']);
    }

    public function test_cart_add_update_remove_and_stock_cap(): void
    {
        $variant = $this->variant(stock: 3);
        $headers = $this->as(User::factory()->create());

        $this->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => 2], $headers)
            ->assertCreated()
            ->assertJsonPath('data.count', 2)
            ->assertJsonPath('data.subtotal', 100000)
            ->assertJsonPath('data.currency', 'UZS');

        $this->patchJson('/api/v1/cart/items/'.$variant->id, ['quantity' => 50], $headers)->assertStatus(422)->assertJsonPath('error.fields.quantity.0', 'Only 3 in stock.');
        $this->patchJson('/api/v1/cart/items/'.$variant->id, ['quantity' => 3], $headers)->assertOk()->assertJsonPath('data.items.0.quantity', 3);
        $this->deleteJson('/api/v1/cart/items/'.$variant->id, [], $headers)->assertOk()->assertJsonPath('data.count', 0);
        $this->postJson('/api/v1/cart/items', ['variant_id' => 999999], $headers)->assertStatus(422);
        $this->getJson('/api/v1/cart')->assertUnauthorized();
    }

    public function test_wishlist_toggle(): void
    {
        $variant = $this->variant();
        $headers = $this->as(User::factory()->create());

        $this->postJson('/api/v1/wishlist/'.$variant->product_id.'/toggle', [], $headers)->assertOk()->assertJsonPath('data.added', true);
        $this->getJson('/api/v1/wishlist', $headers)->assertOk();
        $this->postJson('/api/v1/wishlist/'.$variant->product_id.'/toggle', [], $headers)->assertOk()->assertJsonPath('data.added', false);
    }

    public function test_checkout_places_an_order_that_the_customer_can_list_edit_and_cancel(): void
    {
        $variant = $this->variant(stock: 5);
        $customer = User::factory()->create();
        $headers = $this->as($customer);

        $this->postJson('/api/v1/checkout', $this->checkoutPayload(), $headers)->assertStatus(422)->assertJsonPath('error.fields.cart.0', 'Your cart is empty.');

        $this->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => 2], $headers)->assertCreated();
        $this->getJson('/api/v1/checkout/options', $headers)->assertOk()->assertJsonStructure(['data' => ['delivery_methods' => [['key', 'fee']], 'payment_methods']]);
        $this->postJson('/api/v1/checkout/preview', ['delivery_lat' => 41.3111, 'delivery_lng' => 69.2797], $headers)->assertOk()->assertJsonStructure(['data' => ['ok', 'message']]);

        $placed = $this->postJson('/api/v1/checkout', $this->checkoutPayload(), $headers)
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.items.0.quantity', 2)
            ->assertJsonStructure(['data' => ['id', 'number', 'subtotal', 'total', 'currency', 'items']]);
        $id = $placed->json('data.id');

        $this->assertSame(3.0, (float) $variant->refresh()->stock);
        $this->getJson('/api/v1/cart', $headers)->assertJsonPath('data.count', 0);

        $this->getJson('/api/v1/orders', $headers)->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonStructure(['meta' => ['total']]);
        $this->getJson('/api/v1/orders/'.$id, $headers)->assertOk()->assertJsonMissingPath('data.courier_id');

        $this->patchJson('/api/v1/orders/'.$id, ['note' => 'Call me'], $headers)->assertOk()->assertJsonPath('data.note', 'Call me');

        $itemId = $placed->json('data.items.0.id');
        $this->patchJson("/api/v1/orders/{$id}/items/{$itemId}", ['quantity' => 3], $headers)->assertOk()->assertJsonPath('data.items.0.quantity', 3);

        $this->postJson("/api/v1/orders/{$id}/cancel", [], $headers)->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->postJson("/api/v1/orders/{$id}/cancel", [], $headers)->assertStatus(409);
    }

    public function test_customers_cannot_see_other_peoples_orders(): void
    {
        $order = Order::create(['user_id' => User::factory()->create()->id, 'customer_name' => 'X', 'status' => OrderStatus::Pending, 'total_price' => '1000', 'cash_due' => '1000']);

        $this->getJson('/api/v1/orders/'.$order->id, $this->as(User::factory()->create()))->assertNotFound()->assertJsonPath('error.code', 'not_found');
        $this->postJson("/api/v1/orders/{$order->id}/cancel", [], $this->as(User::factory()->create()))->assertNotFound();
    }

    public function test_profile_update_validates_input(): void
    {
        $headers = $this->as(User::factory()->create());

        $this->patchJson('/api/v1/me', ['name' => 'New Name', 'locale' => 'ru'], $headers)->assertOk()->assertJsonPath('data.name', 'New Name')->assertJsonPath('data.locale', 'ru');
        $this->patchJson('/api/v1/me', ['phone' => 'abc'], $headers)->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['phone']]]);
    }
}
