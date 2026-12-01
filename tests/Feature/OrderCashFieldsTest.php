<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Models\Cart;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderCashFieldsTest extends TestCase
{
    use RefreshDatabase;

    private array $form = [
        'name' => 'Ali Valiyev',
        'phone' => '+998 90 123 45 67',
        'city' => 'Tashkent',
        'address' => 'Amir Temur 10',
        'delivery_method' => 'morning',
        'payment_method' => 'cod',
    ];

    private function place(User $user): Order
    {
        $variant = ProductVariant::factory()
            ->for(Product::factory())
            ->create(['price' => '10.00', 'stock' => 10, 'discount_percentage' => null, 'is_active' => true]);

        $cart = Cart::create(['user_id' => $user->id]);
        $cart->items()->create(['product_variant_id' => $variant->id, 'quantity' => 2]);

        $this->actingAs($user)->post('/checkout', $this->form)->assertRedirect();

        return Order::query()->firstOrFail();
    }

    public function test_a_new_order_has_the_amount_to_collect_and_is_unpaid(): void
    {
        $order = $this->place(User::factory()->create());

        $this->assertSame(PaymentStatus::Unpaid, $order->payment_status);
        $this->assertSame($order->total_price, $order->cash_due);
        $this->assertGreaterThan(0, (float) $order->cash_due);
        $this->assertNull($order->courier_id);
        $this->assertNull($order->collected_at);
        $this->assertNull($order->confirmed_by);
    }

    public function test_order_lines_start_available(): void
    {
        $order = $this->place(User::factory()->create());

        $this->assertFalse($order->items()->firstOrFail()->is_unavailable);
    }

    public function test_the_checkout_writes_the_first_status_log_for_the_customer(): void
    {
        $user = User::factory()->create();
        $order = $this->place($user);

        $logs = $order->statusLogs()->get();
        $this->assertCount(1, $logs);
        $this->assertSame('pending', $logs[0]->to_status);
        $this->assertSame('customer', $logs[0]->actor_type);
        $this->assertSame($user->id, $logs[0]->actor_id);
    }
}
