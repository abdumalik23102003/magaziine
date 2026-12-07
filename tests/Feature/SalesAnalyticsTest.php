<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Filament\Pages\Dashboard;
use App\Filament\Widgets\DashboardKpis;
use App\Filament\Widgets\SalesTrendChart;
use App\Models\Apartment;
use App\Models\Order;
use App\Models\User;
use App\Services\Reporting\SalesAnalytics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\TestCase;

class SalesAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function order(OrderStatus $status, string $total, ?\DateTimeInterface $at = null, ?int $apartmentId = null): Order
    {
        $order = Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => $status,
            'total_price' => $total,
            'cash_due' => $total,
            'apartment_id' => $apartmentId,
        ]);

        if ($at) {
            $order->forceFill(['created_at' => $at])->saveQuietly();
        }

        return $order;
    }

    public function test_kpis_compare_today_with_yesterday_and_skip_cancelled_orders(): void
    {
        $this->order(OrderStatus::Completed, '100000');
        $this->order(OrderStatus::Pending, '50000');
        $this->order(OrderStatus::Cancelled, '999000');
        $this->order(OrderStatus::Completed, '40000', now()->subDay());

        $kpis = app(SalesAnalytics::class)->kpis();

        $this->assertSame(150000, $kpis['sales']);
        $this->assertSame(2, $kpis['orders']);
        $this->assertSame(75000, $kpis['average_check']);
        $this->assertSame(40000, $kpis['previous_sales']);
    }

    public function test_daily_sales_returns_one_point_per_day_and_the_previous_period(): void
    {
        $this->order(OrderStatus::Completed, '10000');
        $this->order(OrderStatus::Completed, '5000', now()->subDays(8));

        $data = app(SalesAnalytics::class)->dailySales(7);

        $this->assertCount(7, $data['labels']);
        $this->assertSame(10000, array_sum($data['current']));
        $this->assertSame(5000, array_sum($data['previous']));
    }

    public function test_apartment_filter_separates_orders(): void
    {
        $a = Apartment::factory()->create(['lat' => 41.2, 'lng' => 69.1]);
        $b = Apartment::factory()->create(['lat' => 41.4, 'lng' => 69.3]);
        $this->order(OrderStatus::Completed, '10000', null, $a->id);
        $this->order(OrderStatus::Completed, '30000', null, $b->id);

        $service = app(SalesAnalytics::class);

        $this->assertSame(10000, $service->kpis($a->id)['sales']);
        $this->assertSame(40000, $service->kpis()['sales']);
        $this->assertSame(1, array_sum($service->hourlyLoad(7, $a->id)));
    }

    public function test_orders_by_status_and_top_products(): void
    {
        $order = $this->order(OrderStatus::Completed, '30000');
        $order->items()->create(['product_name' => 'Olma', 'variant_name' => '1 kg', 'price' => '10000', 'quantity' => 3]);
        $this->order(OrderStatus::Pending, '1000');

        $service = app(SalesAnalytics::class);

        $this->assertSame(1, $service->ordersByStatus(30)[OrderStatus::Pending->value]);
        $this->assertSame('Olma', $service->topProducts(30)[0]['name']);
        $this->assertSame(30000, $service->topProducts(30)[0]['revenue']);
    }

    public function test_dashboard_and_widgets_render_for_admin_only_where_intended(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->get('/admin')->assertOk()->assertSee('Davr');
        Livewire::test(DashboardKpis::class)->assertSee('Bugungi sotuv');
        Livewire::test(SalesTrendChart::class)->assertOk();

        $this->assertTrue(class_exists(Dashboard::class));
        $this->actingAs(User::factory()->operator()->create());
        $this->assertFalse(SalesTrendChart::canView());
    }
}
