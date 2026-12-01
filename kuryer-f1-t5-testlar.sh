#!/usr/bin/env bash
# kuryer-f1-t5-testlar.sh  |  FAZA 1, T1.5: 1-faza testlari
# Loyiha ildizida:  bash kuryer-f1-t5-testlar.sh   (avval T1.1 - T1.4 va migrate)
# Nima qiladi: statuslar, holat mashinasi, tarix, admin tahriri, kassa maydonlari uchun testlar qo'shadi.
set -euo pipefail

[ -f artisan ] || { echo "Xato: loyiha ildizida (artisan turgan papkada) ishga tushiring." >&2; exit 1; }
[ -f app/Enums/PaymentStatus.php ] || { echo "Xato: avval T1.1 - T1.4 skriptlarini ishga tushiring." >&2; exit 1; }

echo ">> 1/3 tests/Feature/OrderStatusTest.php"
cat > tests/Feature/OrderStatusTest.php <<'EOF'
<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Services\OrderStateMachine;
use Illuminate\Support\Facades\Lang;
use Tests\TestCase;

class OrderStatusTest extends TestCase
{
    public function test_old_names_still_point_to_the_new_statuses(): void
    {
        $this->assertSame(OrderStatus::Preparing, OrderStatus::Processing);
        $this->assertSame(OrderStatus::OnTheWay, OrderStatus::Shipped);
        $this->assertSame('on_the_way', OrderStatus::Shipped->value);
    }

    public function test_every_status_has_a_label_a_color_and_a_badge(): void
    {
        foreach (OrderStatus::cases() as $status) {
            $this->assertNotSame('', $status->label());
            $this->assertStringNotContainsString('_', $status->label());
            $this->assertNotSame('', $status->getColor());
            $this->assertStringContainsString('border-', $status->badgeClass());
        }
    }

    public function test_the_customer_sees_four_steps(): void
    {
        $this->assertSame(0, OrderStatus::Pending->step());
        $this->assertSame(0, OrderStatus::Confirmed->step());
        $this->assertSame(1, OrderStatus::Assigned->step());
        $this->assertSame(2, OrderStatus::Arrived->step());
        $this->assertSame(3, OrderStatus::Delivered->step());
        $this->assertSame(3, OrderStatus::Completed->step());
        $this->assertNull(OrderStatus::Cancelled->step());
        $this->assertNull(OrderStatus::Failed->step());
    }

    public function test_the_customer_can_edit_until_the_courier_leaves(): void
    {
        foreach ([OrderStatus::Pending, OrderStatus::Confirmed, OrderStatus::Preparing, OrderStatus::Ready, OrderStatus::Assigned] as $status) {
            $this->assertTrue($status->isCustomerEditable(), $status->value);
        }

        foreach ([OrderStatus::OnTheWay, OrderStatus::Arrived, OrderStatus::Delivered, OrderStatus::Completed, OrderStatus::Cancelled, OrderStatus::Failed] as $status) {
            $this->assertFalse($status->isCustomerEditable(), $status->value);
        }
    }

    public function test_only_completed_and_cancelled_are_final(): void
    {
        $final = array_filter(OrderStatus::cases(), fn (OrderStatus $s): bool => $s->isFinal());

        $this->assertEqualsCanonicalizing([OrderStatus::Completed, OrderStatus::Cancelled], array_values($final));
    }

    public function test_the_transition_table_is_consistent(): void
    {
        $machine = new OrderStateMachine;

        foreach (OrderStatus::cases() as $from) {
            $targets = $machine->allowed($from);

            if ($from->isFinal()) {
                $this->assertSame([], $targets, $from->value);

                continue;
            }

            $this->assertNotEmpty($targets, $from->value);
            $this->assertNotContains($from, $targets, $from->value);
        }
    }

    public function test_status_texts_exist_in_every_language(): void
    {
        $notified = ['pending', 'confirmed', 'preparing', 'assigned', 'on_the_way', 'arrived', 'delivered', 'failed', 'cancelled'];

        foreach (['uz', 'ru', 'en'] as $locale) {
            foreach (OrderStatus::cases() as $status) {
                $this->assertTrue(Lang::has('bot.status.'.$status->value, $locale, false), "bot.status.{$status->value} ({$locale})");
            }

            foreach ($notified as $key) {
                $this->assertTrue(Lang::has('notify.status.'.$key, $locale, false), "notify.status.{$key} ({$locale})");
            }

            // Bu holatlarda mijozga xabar yuborilmaydi.
            foreach (['ready', 'completed'] as $key) {
                $this->assertFalse(Lang::has('notify.status.'.$key, $locale, false), "notify.status.{$key} ({$locale})");
            }
        }
    }
}
EOF

echo ">> 2/3 tests/Feature/OrderStateMachineTest.php"
cat > tests/Feature/OrderStateMachineTest.php <<'EOF'
<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\OrderStateMachine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class OrderStateMachineTest extends TestCase
{
    use RefreshDatabase;

    private function order(OrderStatus $status = OrderStatus::Pending): Order
    {
        return Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => $status,
            'subtotal' => '10.00',
            'total_price' => '10.00',
        ]);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'admin'])->save();

        return $user;
    }

    private function lastLog(Order $order)
    {
        return $order->statusLogs()->get()->last();
    }

    public function test_a_new_order_gets_its_first_log_entry(): void
    {
        $order = $this->order();

        $logs = $order->statusLogs()->get();
        $this->assertCount(1, $logs);
        $this->assertNull($logs[0]->from_status);
        $this->assertSame('pending', $logs[0]->to_status);
        $this->assertSame('system', $logs[0]->actor_type);
    }

    public function test_a_transition_is_logged_with_the_actor_and_note(): void
    {
        $admin = $this->admin();
        $order = $this->order();

        app(OrderStateMachine::class)->transition($order, OrderStatus::Confirmed, $admin, null, 'Called the customer');

        $this->assertSame(OrderStatus::Confirmed, $order->status);
        $log = $this->lastLog($order);
        $this->assertSame('pending', $log->from_status);
        $this->assertSame('confirmed', $log->to_status);
        $this->assertSame($admin->id, $log->actor_id);
        $this->assertSame('staff', $log->actor_type);
        $this->assertSame('Called the customer', $log->note);
    }

    public function test_an_explicit_courier_actor_type_is_kept(): void
    {
        $courierUser = User::factory()->create();
        $order = $this->order(OrderStatus::Assigned);

        app(OrderStateMachine::class)->transition($order, OrderStatus::OnTheWay, $courierUser, 'courier');

        $log = $this->lastLog($order);
        $this->assertSame('courier', $log->actor_type);
        $this->assertSame($courierUser->id, $log->actor_id);
    }

    public function test_an_illegal_transition_is_refused_and_changes_nothing(): void
    {
        $order = $this->order();

        try {
            app(OrderStateMachine::class)->transition($order, OrderStatus::Delivered);
            $this->fail('The transition should have been refused.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
        $this->assertCount(1, $order->statusLogs()->get());
    }

    public function test_the_same_status_is_a_no_op(): void
    {
        $order = $this->order();

        app(OrderStateMachine::class)->transition($order, OrderStatus::Pending);

        $this->assertCount(1, $order->statusLogs()->get());
    }

    public function test_force_skips_steps_but_never_leaves_a_final_status(): void
    {
        $admin = $this->admin();
        $machine = app(OrderStateMachine::class);

        $order = $this->order();
        $machine->transition($order, OrderStatus::OnTheWay, $admin, null, null, true);
        $this->assertSame(OrderStatus::OnTheWay, $order->status);

        $done = $this->order(OrderStatus::Completed);
        try {
            $machine->transition($done, OrderStatus::Pending, $admin, null, null, true);
            $this->fail('A completed order must stay completed.');
        } catch (ValidationException) {
            // kutilgan
        }
        $this->assertSame(OrderStatus::Completed, $done->fresh()->status);
    }

    public function test_cancelling_restores_stock_once(): void
    {
        $admin = $this->admin();
        $variant = ProductVariant::factory()->for(Product::factory())->create(['stock' => 7, 'is_active' => true]);
        $order = $this->order(OrderStatus::Assigned);
        $order->items()->create([
            'product_variant_id' => $variant->id,
            'product_name' => 'P',
            'variant_name' => 'V',
            'price' => '5.00',
            'quantity' => 3,
        ]);

        $machine = app(OrderStateMachine::class);
        $machine->transition($order, OrderStatus::Cancelled, $admin);

        $this->assertSame(OrderStatus::Cancelled, $order->status);
        $this->assertSame(10, (int) $variant->fresh()->stock);
        $this->assertSame('cancelled', $this->lastLog($order)->to_status);
        $this->assertSame('staff', $this->lastLog($order)->actor_type);

        $machine->transition($order, OrderStatus::Cancelled, $admin);
        $this->assertSame(10, (int) $variant->fresh()->stock);
    }

    public function test_a_delivered_order_cannot_be_cancelled_even_by_force(): void
    {
        $order = $this->order(OrderStatus::Delivered);

        try {
            app(OrderStateMachine::class)->transition($order, OrderStatus::Cancelled, $this->admin(), null, null, true);
            $this->fail('The goods are with the customer.');
        } catch (ValidationException) {
            // kutilgan
        }

        $this->assertSame(OrderStatus::Delivered, $order->fresh()->status);
    }

    public function test_a_direct_update_is_logged_with_a_guessed_actor(): void
    {
        $customer = User::factory()->create();
        $order = $this->order();

        $this->actingAs($customer);
        $order->update(['status' => OrderStatus::Confirmed]);
        $this->assertSame('customer', $this->lastLog($order)->actor_type);
        $this->assertSame($customer->id, $this->lastLog($order)->actor_id);

        $this->actingAs($this->admin());
        $order->update(['status' => OrderStatus::Preparing]);
        $this->assertSame('staff', $this->lastLog($order)->actor_type);
    }

    public function test_the_admin_edit_page_changes_the_status_through_the_machine(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $order = $this->order();

        Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
            ->fillForm(['status' => OrderStatus::Confirmed->value])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(OrderStatus::Confirmed, $order->fresh()->status);
        $this->assertSame('staff', $this->lastLog($order)->actor_type);
        $this->assertSame($admin->id, $this->lastLog($order)->actor_id);
    }
}
EOF

echo ">> 3/3 tests/Feature/OrderCashFieldsTest.php"
cat > tests/Feature/OrderCashFieldsTest.php <<'EOF'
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
EOF

cat <<'DONE'

==================== T1.5 TAYYOR ====================
Yangi testlar: OrderStatusTest, OrderStateMachineTest, OrderCashFieldsTest
Buyruqlar:
  ./vendor/bin/sail artisan test --filter='OrderStatus|OrderStateMachine|OrderCashFields'
  ./vendor/bin/sail artisan test
  ./vendor/bin/sail bin pint
Hammasi yashil bo'lsa, 1-faza tugadi: commit qiling:
  git add -A && git commit -m "Courier phase 1: statuses, status log, state machine, cash fields" && git push
Xato chiqsa, shu qismini chatga yuboring. Keyingi: 2-faza (kuryerlar va botda qo'shish).
=====================================================
DONE
