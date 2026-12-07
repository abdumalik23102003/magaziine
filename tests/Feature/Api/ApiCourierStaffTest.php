<?php

namespace Tests\Feature\Api;

use App\Enums\OrderStatus;
use App\Models\Apartment;
use App\Models\Brand;
use App\Models\Courier;
use App\Models\Order;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\Http;

class ApiCourierStaffTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['telegram.bot_token' => '123456:TEST']);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
    }

    private function courier(): Courier
    {
        $user = User::factory()->create();
        $user->forceFill(['telegram_id' => random_int(100000, 999999999)])->save();

        return Courier::factory()->for($user)->create();
    }

    private function order(OrderStatus $status = OrderStatus::Ready, string $total = '40000'): Order
    {
        return Order::create(['user_id' => User::factory()->create()->id, 'customer_name' => 'Ali', 'phone' => '+998901112233', 'status' => $status, 'total_price' => $total, 'cash_due' => $total]);
    }

    public function test_courier_runs_an_order_from_the_open_list_to_the_cash_handover(): void
    {
        $courier = $this->courier();
        $headers = $this->as($courier->user);
        $order = $this->order();

        $this->postJson('/api/v1/courier/shift/start', [], $headers)->assertOk()->assertJsonPath('data.on_shift', true);
        $this->getJson('/api/v1/courier/orders/open', $headers)->assertOk()->assertJsonPath('data.0.id', $order->id);

        $this->postJson("/api/v1/courier/orders/{$order->id}/take", [], $headers)->assertOk()->assertJsonPath('data.status', 'assigned');
        $this->getJson('/api/v1/courier/orders/mine', $headers)->assertOk()->assertJsonCount(1, 'data');

        $this->postJson("/api/v1/courier/orders/{$order->id}/advance", ['lat' => 41.30, 'lng' => 69.25], $headers)->assertOk()->assertJsonPath('data.status', 'on_the_way');
        $this->assertEqualsWithDelta(41.30, (float) $courier->refresh()->last_lat, 0.001);
        $this->postJson("/api/v1/courier/orders/{$order->id}/advance", [], $headers)->assertOk()->assertJsonPath('data.status', 'arrived');
        $this->postJson("/api/v1/courier/orders/{$order->id}/collect", ['collected_amount' => 40000], $headers)->assertOk()->assertJsonPath('data.status', 'delivered');

        $this->getJson('/api/v1/courier/orders/done', $headers)->assertOk()->assertJsonPath('data.0.id', $order->id);
        $this->getJson('/api/v1/courier/account', $headers)->assertOk()->assertJsonStructure(['data' => ['to_hand_over', 'earnings_balance', 'today' => ['delivered'], 'history', 'currency']]);
    }

    public function test_courier_can_report_a_failed_delivery_and_validation_is_enforced(): void
    {
        $courier = $this->courier();
        $headers = $this->as($courier->user);
        $order = $this->order();

        $this->postJson('/api/v1/courier/shift/start', [], $headers)->assertOk();
        $this->postJson("/api/v1/courier/orders/{$order->id}/take", [], $headers)->assertOk();
        $this->postJson("/api/v1/courier/orders/{$order->id}/advance", [], $headers)->assertOk();

        $this->postJson("/api/v1/courier/orders/{$order->id}/fail", ['reason' => 'because'], $headers)->assertStatus(422);
        $this->postJson("/api/v1/courier/orders/{$order->id}/fail", ['reason' => 'no_answer'], $headers)->assertOk()->assertJsonPath('data.status', 'failed');
    }

    public function test_courier_endpoints_refuse_foreign_orders_and_ordinary_customers(): void
    {
        $courier = $this->courier();
        $other = $this->courier();
        $order = $this->order(OrderStatus::Assigned);
        $order->forceFill(['courier_id' => $other->id])->saveQuietly();

        $this->getJson("/api/v1/courier/orders/{$order->id}", $this->as($courier->user))->assertStatus(404);
        $this->getJson('/api/v1/courier/shift', $this->as(User::factory()->create()))->assertForbidden();
    }

    public function test_staff_lists_filters_and_moves_orders_through_the_state_machine(): void
    {
        $operator = User::factory()->operator()->create();
        $headers = $this->as($operator);
        $pending = $this->order(OrderStatus::Pending);
        $this->order(OrderStatus::Completed);

        $this->getJson('/api/v1/staff/orders?status=pending', $headers)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $pending->id)->assertJsonPath('data.0.courier_id', null);
        $this->getJson('/api/v1/staff/orders?status=bogus', $headers)->assertStatus(422);

        $this->getJson("/api/v1/staff/orders/{$pending->id}", $headers)->assertOk()->assertJsonStructure(['data' => ['allowed_statuses', 'history', 'phone']]);
        $this->postJson("/api/v1/staff/orders/{$pending->id}/transition", ['status' => 'preparing'], $headers)->assertOk()->assertJsonPath('data.status', 'preparing');
        $this->postJson("/api/v1/staff/orders/{$pending->id}/transition", ['status' => 'completed'], $headers)->assertStatus(422);
    }

    public function test_operator_assigns_and_unassigns_a_courier(): void
    {
        $operator = User::factory()->operator()->create();
        $courier = $this->courier();
        $courier->forceFill(['on_shift' => true])->save();
        $order = $this->order(OrderStatus::Ready);
        $headers = $this->as($operator);

        $this->postJson("/api/v1/staff/orders/{$order->id}/assign", ['courier_id' => $courier->id], $headers)->assertOk()->assertJsonPath('data.status', 'assigned')->assertJsonPath('data.courier_id', $courier->id);
        $this->postJson("/api/v1/staff/orders/{$order->id}/unassign", [], $headers)->assertStatus(422);
        $this->postJson("/api/v1/staff/orders/{$order->id}/unassign", ['reason' => 'wrong courier'], $headers)->assertOk()->assertJsonPath('data.status', 'ready');
    }

    public function test_cashier_confirms_a_collected_payment(): void
    {
        $moderator = User::factory()->moderator()->create();
        $courier = $this->courier();
        $order = $this->order(OrderStatus::Delivered);
        $order->forceFill(['courier_id' => $courier->id, 'payment_status' => 'collected', 'collected_amount' => '40000', 'collected_at' => now()])->saveQuietly();

        $this->postJson("/api/v1/staff/orders/{$order->id}/confirm-payment", [], $this->as($moderator))->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.payment_status', 'confirmed');
    }

    public function test_staff_couriers_and_reports_have_the_documented_shape(): void
    {
        $admin = User::factory()->admin()->create();
        $this->courier();
        $this->order(OrderStatus::Completed, '75000');

        $this->getJson('/api/v1/staff/couriers', $this->as($admin))->assertOk()->assertJsonStructure(['data' => [['id', 'name', 'on_shift', 'debt', 'balance']]]);
        $this->getJson('/api/v1/staff/reports/sales?period=7', $this->as($admin))
            ->assertOk()
            ->assertJsonPath('data.period_days', 7)
            ->assertJsonPath('data.today.sales', 75000)
            ->assertJsonStructure(['data' => ['daily' => ['labels', 'current', 'previous'], 'orders_by_status', 'hourly_load', 'top_products', 'courier_performance']]);
        $this->getJson('/api/v1/staff/reports/sales?period=5', $this->as($admin))->assertStatus(422);
    }

    public function test_apartment_header_narrows_staff_lists_and_rejects_foreign_apartments(): void
    {
        $north = Apartment::factory()->create(['lat' => 41.4, 'lng' => 69.2]);
        $south = Apartment::factory()->create(['lat' => 41.2, 'lng' => 69.3]);
        $mine = $this->order(OrderStatus::Pending);
        $mine->forceFill(['apartment_id' => $north->id])->saveQuietly();
        $this->order(OrderStatus::Pending)->forceFill(['apartment_id' => $south->id])->saveQuietly();

        $admin = $this->as(User::factory()->admin()->create());
        $this->getJson('/api/v1/staff/orders', $admin)->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/staff/orders', $admin + ['X-Apartment-Id' => (string) $north->id])->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);

        $operator = User::factory()->operator()->create();
        $operator->apartments()->sync([$north->id]);
        $this->getJson('/api/v1/staff/orders', $this->as($operator) + ['X-Apartment-Id' => (string) $south->id])->assertForbidden();
    }

    public function test_moderation_queue_and_admin_crud(): void
    {
        $moderator = User::factory()->moderator()->create();
        $admin = $this->as(User::factory()->admin()->create());
        $product = Product::factory()->create();
        $product->forceFill(['approval_status' => 'pending'])->save();

        $this->getJson('/api/v1/staff/moderation', $this->as($moderator))->assertOk()->assertJsonPath('data.0.key', 'product:'.$product->id);
        $this->postJson('/api/v1/staff/moderation/product/'.$product->id.'/reject', [], $this->as($moderator))->assertStatus(422);
        $this->postJson('/api/v1/staff/moderation/product/'.$product->id.'/approve', [], $this->as($moderator))->assertOk();

        $category = $this->postJson('/api/v1/admin/categories', ['name' => 'Snacks'], $admin)->assertCreated()->assertJsonPath('data.slug', 'snacks')->json('data.id');
        $created = $this->postJson('/api/v1/admin/products', [
            'name' => 'Chips', 'category_id' => $category,
            'brand_id' => Brand::factory()->create()->id, 'unit_id' => Unit::factory()->create()->id,
            'variants' => [['name' => '100 g', 'sku' => 'CHIPS-100', 'price' => 12000, 'stock' => 20]],
        ], $admin)->assertCreated()->assertJsonPath('data.variants.0.final_price', 12000);

        $this->patchJson('/api/v1/admin/products/'.$created->json('data.id').'/variants/'.$created->json('data.variants.0.id'), ['discount_percentage' => 50], $admin)
            ->assertOk()->assertJsonPath('data.variants.0.final_price', 6000);
        $this->deleteJson('/api/v1/admin/categories/'.$category, [], $admin)->assertStatus(422);
        $this->postJson('/api/v1/admin/apartments', ['name' => 'Test', 'lat' => 41.0, 'lng' => 69.0], $admin)->assertCreated()->assertJsonPath('data.timezone', 'Asia/Tashkent');

        $customer = User::factory()->create();
        $this->patchJson('/api/v1/admin/users/'.$customer->id, ['role' => 'operator'], $admin)->assertOk()->assertJsonPath('data.role', 'operator');
    }

    public function test_admin_cannot_demote_or_deactivate_themselves(): void
    {
        $adminUser = User::factory()->admin()->create();

        $this->patchJson('/api/v1/admin/users/'.$adminUser->id, ['role' => 'customer'], $this->as($adminUser))->assertStatus(422);
        $this->patchJson('/api/v1/admin/users/'.$adminUser->id, ['is_active' => false], $this->as($adminUser))->assertStatus(422);
    }
}
