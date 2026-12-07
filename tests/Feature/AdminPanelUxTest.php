<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Filament\Widgets\AdminOverview;
use App\Filament\Widgets\OperationsOverview;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminPanelUxTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_panel_is_uzbek_branded_and_has_one_stats_row(): void
    {
        app()->setLocale('en');

        $this->actingAs(User::factory()->admin()->create())->get('/admin')
            ->assertOk()
            ->assertSee('Magaziine')
            ->assertSee('/admin/apartments', false)
            ->assertSee('Buyurtmalar')
            ->assertDontSee('filament-info-widget', false)
            ->assertDontSee('Pending orders');
    }

    public function test_admin_overview_merges_shop_stats(): void
    {
        app()->setLocale('uz');
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(AdminOverview::class)
            ->assertSee(__('Tugagan variantlar'))
            ->assertSee('Tushum')
            ->assertSee('Kutilayotgan');
    }

    public function test_operations_overview_counts_orders_waiting_for_a_courier_and_on_the_way(): void
    {
        app()->setLocale('uz');
        $this->actingAs(User::factory()->admin()->create());
        foreach ([OrderStatus::Ready, OrderStatus::Ready, OrderStatus::OnTheWay, OrderStatus::Delivered] as $status) {
            Order::create(['user_id' => User::factory()->create()->id, 'customer_name' => 'Ali', 'status' => $status, 'total_price' => '10.00', 'cash_due' => '10.00']);
        }

        Livewire::test(OperationsOverview::class)
            ->assertSee(__('Kuryer kutayotgan'))
            ->assertSeeInOrder([__('Kuryer kutayotgan'), '2', __("Yo'lda"), '1'])
            ->assertSee('Smenadagi kuryerlar');
    }

    public function test_products_list_shows_price_and_stock_columns(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get('/admin/products')
            ->assertOk()
            ->assertSee('Narx (dan)')
            ->assertSee('Qoldiq');
    }
}
