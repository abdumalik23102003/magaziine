<?php

namespace Tests\Feature;

use App\Enums\CourierTransactionType as Type;
use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Services\Couriers\CourierDaySummary;
use App\Services\Couriers\CourierLedger;
use App\Support\CourierText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class CourierHomeTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    private function courierOf(User $user): Courier
    {
        return Courier::query()->where('user_id', $user->id)->firstOrFail();
    }

    /** @param  array<string, mixed>  $extra */
    private function order(OrderStatus $status, array $extra = []): Order
    {
        return Order::create($extra + [
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => $status,
            'total_price' => '10.00',
            'cash_due' => '10.00',
        ]);
    }

    public function test_the_summary_counts_only_todays_work_of_this_courier(): void
    {
        $courier = $this->courierOf($this->makeCourier());
        $other = $this->courierOf($this->makeCourier());

        $this->order(OrderStatus::Delivered, ['courier_id' => $courier->id, 'assigned_at' => now(), 'collected_at' => now(), 'collected_amount' => '40.00']);
        $this->order(OrderStatus::Completed, ['courier_id' => $courier->id, 'assigned_at' => now(), 'collected_at' => now(), 'collected_amount' => '25.00']);
        $this->order(OrderStatus::Completed, ['courier_id' => $courier->id, 'assigned_at' => now()->subDays(2), 'collected_at' => now()->subDays(2), 'collected_amount' => '99.00']);
        $this->order(OrderStatus::Failed, ['courier_id' => $courier->id, 'assigned_at' => now()]);
        $current = $this->order(OrderStatus::OnTheWay, ['courier_id' => $courier->id, 'assigned_at' => now(), 'cash_due' => '15.00']);
        $this->order(OrderStatus::Delivered, ['courier_id' => $other->id, 'assigned_at' => now(), 'collected_at' => now(), 'collected_amount' => '70.00']);

        $summary = app(CourierDaySummary::class)->for($courier);

        $this->assertSame(4, $summary['taken']);
        $this->assertSame(2, $summary['delivered']);
        $this->assertSame(1, $summary['failed']);
        $this->assertSame(1, $summary['active']);
        $this->assertSame(CourierText::money('65.00'), CourierText::money($summary['collected']));
        $this->assertTrue($summary['current']->is($current));
    }

    public function test_cash_to_hand_over_is_split_into_in_hand_and_undelivered(): void
    {
        $courier = $this->courierOf($this->makeCourier());
        $ledger = app(CourierLedger::class);
        $ledger->record($courier, Type::Collect, '50.00');
        $this->order(OrderStatus::OnTheWay, ['courier_id' => $courier->id, 'assigned_at' => now(), 'cash_due' => '20.00']);

        $summary = app(CourierDaySummary::class)->for($courier->fresh());

        $this->assertSame(
            [CourierText::money('70.00'), CourierText::money('50.00'), CourierText::money('20.00')],
            [CourierText::money($summary['to_hand_over']), CourierText::money($summary['in_hand']), CourierText::money($summary['in_transit'])],
        );
    }

    public function test_the_home_screen_shows_the_day_and_the_current_order(): void
    {
        $user = $this->makeCourier();
        $courier = $this->courierOf($user);
        app(CourierLedger::class)->record($courier, Type::Collect, '30.00');
        $current = $this->order(OrderStatus::Assigned, ['courier_id' => $courier->id, 'assigned_at' => now(), 'cash_due' => '0']);

        $this->actingAs($user)->get('/courier')
            ->assertOk()
            ->assertSee(__('courier_home.hand_over'))
            ->assertSee(CourierText::money('30.00'))
            ->assertSee(CourierText::orderNumber($current));
    }

    public function test_without_an_active_order_the_home_screen_points_to_open_orders(): void
    {
        $this->actingAs($this->makeCourier())->get('/courier')
            ->assertOk()
            ->assertSee(__('courier_home.no_current'))
            ->assertSee(route('courier.open'));
    }
}
