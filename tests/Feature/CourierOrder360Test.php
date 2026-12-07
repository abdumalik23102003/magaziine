<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Pages\Order360;
use App\Models\Order;
use App\Models\OrderEditLog;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Orders\OrderEditor;
use App\Services\Orders\OrderHistory;
use App\Services\Orders\OrderStateMachine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CourierOrder360Test extends TestCase
{
    use RefreshDatabase;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->variant = $this->variant('Green apple', '1 kg', 20);
    }

    private function variant(string $product, string $name, int $stock): ProductVariant
    {
        $model = Product::factory()->create(['name' => $product]);
        $model->forceFill(['approval_status' => 'approved'])->save();

        return ProductVariant::factory()->for($model)->create([
            'name' => $name, 'price' => '10.00', 'discount_percentage' => null, 'stock' => $stock, 'is_active' => true,
        ]);
    }

    private function order(OrderStatus $status = OrderStatus::Preparing): Order
    {
        $order = Order::create([
            'user_id' => User::factory()->create()->id,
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

    private function page(Order $order, ?User $user = null)
    {
        return Livewire::actingAs($user ?? User::factory()->admin()->create())
            ->test(Order360::class, ['record' => $order->getRouteKey()]);
    }

    public function test_staff_open_the_360_page_and_customers_do_not(): void
    {
        $order = $this->order();
        $url = OrderResource::getUrl('360', ['record' => $order]);

        foreach ([User::factory()->admin(), User::factory()->moderator(), User::factory()->operator()] as $staff) {
            $this->actingAs($staff->create())->get($url)
                ->assertOk()
                ->assertSee($order->number)
                ->assertSee('P'.$this->variant->product_id.'·V'.$this->variant->id);
        }

        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    }

    public function test_a_quantity_change_goes_through_the_editor_with_a_reason(): void
    {
        $order = $this->order();
        $item = $order->items()->firstOrFail();
        $admin = User::factory()->admin()->create();

        $this->page($order, $admin)
            ->callAction('qty', data: ['quantity' => 5, 'reason' => 'Mijoz telefon qildi'], arguments: ['item' => $item->id])
            ->assertHasNoActionErrors();

        $this->assertEquals(5, $item->fresh()->quantity);
        $this->assertSame('50.00', (string) $order->fresh()->subtotal);
        $this->assertEquals(15, $this->variant->fresh()->stock);

        $log = OrderEditLog::query()->where('order_id', $order->id)->latest('id')->firstOrFail();
        $this->assertSame('staff', $log->actor_type);
        $this->assertSame($admin->id, $log->actor_id);
        $this->assertSame('Mijoz telefon qildi', $log->reason);
    }

    public function test_the_reason_is_required_for_every_edit(): void
    {
        $order = $this->order();
        $item = $order->items()->firstOrFail();

        $this->page($order)
            ->callAction('qty', data: ['quantity' => 5, 'reason' => ''], arguments: ['item' => $item->id])
            ->assertHasActionErrors(['reason' => 'required']);

        $this->assertEquals(2, $item->fresh()->quantity);
    }

    public function test_an_operator_can_edit_too(): void
    {
        $order = $this->order();
        $item = $order->items()->firstOrFail();

        $this->page($order, User::factory()->operator()->create())
            ->callAction('qty', data: ['quantity' => 3, 'reason' => 'Mijoz so\'radi'], arguments: ['item' => $item->id]);

        $this->assertEquals(3, $item->fresh()->quantity);
    }

    public function test_a_product_can_be_added_and_removed(): void
    {
        $order = $this->order();
        $second = $this->variant('Red pear', '500 g', 10);

        $page = $this->page($order);
        $page->callAction('addItem', data: ['variant_id' => $second->id, 'quantity' => 2, 'reason' => "Qo'shimcha so'radi"])
            ->assertHasNoActionErrors();

        $this->assertSame(2, $order->items()->count());
        $this->assertEquals(8, $second->fresh()->stock);

        $added = $order->items()->where('product_variant_id', $second->id)->firstOrFail();
        $page->callAction('removeItem', data: ['reason' => 'Fikridan qaytdi'], arguments: ['item' => $added->id]);

        $this->assertSame(1, $order->items()->count());
        $this->assertEquals(10, $second->fresh()->stock);
    }

    public function test_the_address_and_pin_are_saved(): void
    {
        $order = $this->order();

        $this->page($order)
            ->callAction('address', data: [
                'city' => 'Tashkent', 'address' => 'Amir Temur', 'house_number' => '1',
                'delivery_lat' => '41.2995', 'delivery_lng' => '69.2401', 'reason' => 'Mijoz aniqlashtirdi',
            ])
            ->assertHasNoActionErrors();

        $fresh = $order->fresh();
        $this->assertEquals(41.2995, (float) $fresh->delivery_lat);
        $this->assertEquals(69.2401, (float) $fresh->delivery_lng);
        $this->assertTrue($fresh->hasLocation());
    }

    public function test_the_status_goes_through_the_state_machine_and_never_to_completed(): void
    {
        $order = $this->order(OrderStatus::Preparing);
        $page = $this->page($order);

        $choices = $page->instance()->statusChoices();
        $this->assertArrayHasKey('ready', $choices);
        $this->assertArrayNotHasKey('completed', $choices);
        $this->assertArrayNotHasKey('delivered', $choices);

        $page->callAction('status', data: ['status' => 'ready', 'reason' => 'Tayyor bo\'ldi']);

        $this->assertSame(OrderStatus::Ready, $order->fresh()->status);
        $log = $order->statusLogs()->get()->last();
        $this->assertSame('staff', $log->actor_type);
        $this->assertSame('Tayyor bo\'ldi', $log->note);
    }

    public function test_a_closed_order_cannot_be_edited(): void
    {
        $order = $this->order(OrderStatus::Completed);

        $this->assertFalse($this->page($order)->instance()->canEditOrder());
    }

    public function test_the_history_merges_status_and_edit_entries(): void
    {
        $order = $this->order(OrderStatus::Pending);
        $admin = User::factory()->admin()->create();
        $item = $order->items()->firstOrFail();

        app(OrderStateMachine::class)->transition($order, OrderStatus::Confirmed, $admin, 'staff', 'Qabul');
        app(OrderEditor::class)->setQuantity($order, $item->id, 4, $admin, OrderEditor::STAFF, 'Mijoz oshirdi');

        $history = app(OrderHistory::class)->for($order->fresh());

        $this->assertContains('status', $history->pluck('kind')->all());
        $edit = $history->firstWhere('kind', 'edit');
        $this->assertNotNull($edit);
        $this->assertSame('Mijoz oshirdi', $edit['reason']);
        $this->assertStringContainsString('Green apple', implode(' ', $edit['lines']));
    }
}
