<?php

namespace Tests\Feature;

use App\Enums\CourierTransactionType as Type;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Filament\Pages\Cashier;
use App\Filament\Pages\CourierAccounts;
use App\Models\Courier;
use App\Models\CourierShift;
use App\Models\CourierTransaction;
use App\Models\Order;
use App\Models\User;
use App\Services\Couriers\CourierBalances;
use App\Services\Couriers\CourierLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class CourierMoneyPagesTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    private function courier(bool $onShift = true): Courier
    {
        $user = $this->makeCourier(onShift: $onShift);

        return Courier::query()->where('user_id', $user->id)->firstOrFail();
    }

    private function delivered(Courier $courier, string $amount = '60.00'): Order
    {
        $order = Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali Valiyev',
            'phone' => '+998901234567',
            'status' => OrderStatus::Delivered,
            'total_price' => $amount,
            'cash_due' => $amount,
            'courier_id' => $courier->id,
        ]);
        $order->forceFill(['payment_status' => PaymentStatus::Collected->value, 'collected_amount' => $amount, 'collected_at' => now()])->save();

        return $order;
    }

    public function test_balances_are_grouped_per_courier(): void
    {
        $a = $this->courier();
        $b = $this->courier();
        $ledger = app(CourierLedger::class);
        $ledger->record($a, Type::Collect, '100.00');
        $ledger->record($a, Type::Handover, '40.00');
        $ledger->record($a, Type::Earning, '10.00');
        $ledger->record($b, Type::Bonus, '5.00', 'Reja');

        $balances = app(CourierBalances::class)->forCouriers([$a, $b]);

        $this->assertSame(['debt' => '60.00', 'balance' => '10.00', 'today' => '10.00'], $balances[$a->id]);
        $this->assertSame(['debt' => '0.00', 'balance' => '5.00', 'today' => '5.00'], $balances[$b->id]);
    }

    public function test_the_cashier_terminal_shows_the_stats_and_debtors(): void
    {
        $courier = $this->courier();
        app(CourierLedger::class)->record($courier, Type::Collect, '75.00');
        $this->delivered($courier, '60.00');
        app()->setLocale('uz');

        Livewire::actingAs(User::factory()->moderator()->create())->test(Cashier::class)
            ->set('section', 'money')
            ->assertOk()
            ->assertSee('Kuryerlar qarzi')
            ->assertSee('Tasdiq kutmoqda')
            ->assertSee(__('ux_cashier.money.stand_title'));

        $stats = app(CourierBalances::class)->cashierStats();
        $this->assertSame('135.00', $stats['debt']);
        $this->assertSame(1, $stats['awaiting_count']);
        $this->assertSame('60.00', $stats['awaiting_sum']);
        $this->assertSame(1, $stats['on_shift']);
    }

    public function test_the_awaiting_tab_and_search_filter_the_orders(): void
    {
        $courier = $this->courier();
        $awaiting = $this->delivered($courier);
        $other = Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Boshqa Odam',
            'phone' => '+998933334455',
            'status' => OrderStatus::Pending,
            'total_price' => '10.00',
        ]);

        $page = Livewire::actingAs(User::factory()->admin()->create())->test(Cashier::class)
            ->call('setTab', 'awaiting');
        $this->assertSame([$awaiting->id], $page->instance()->orders->pluck('id')->all());

        $page->call('setTab', 'active')->set('search', 'Boshqa');
        $this->assertSame([$other->id], $page->instance()->orders->pluck('id')->all());

        $page->set('search', (string) $awaiting->id);
        $this->assertSame([$awaiting->id], $page->instance()->orders->pluck('id')->all());
    }

    public function test_confirm_action_completes_the_order(): void
    {
        $courier = $this->courier();
        $order = $this->delivered($courier);
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)->test(Cashier::class)
            ->callAction('confirm', arguments: ['order' => $order->id]);

        $this->assertSame(OrderStatus::Completed, $order->fresh()->status);
        $this->assertSame('60.00', app(CourierLedger::class)->cashDebt($courier));
    }

    public function test_handover_action_reduces_the_debt(): void
    {
        $courier = $this->courier();
        app(CourierLedger::class)->record($courier, Type::Collect, '90.00');

        Livewire::actingAs(User::factory()->moderator()->create())->test(Cashier::class)
            ->callAction('handover', data: ['amount' => '50.00', 'note' => null], arguments: ['courier' => $courier->id]);

        $this->assertSame('40.00', app(CourierLedger::class)->cashDebt($courier));
    }

    public function test_settle_action_closes_the_shift(): void
    {
        $courier = $this->courier();
        $shift = CourierShift::query()->where('courier_id', $courier->id)->firstOrFail();
        $shift->forceFill(['ended_at' => now(), 'cash_collected' => '30.00'])->save();

        Livewire::actingAs(User::factory()->moderator()->create())->test(Cashier::class)
            ->callAction('settle', data: ['amount' => '30.00', 'note' => null], arguments: ['shift' => $shift->id, 'courier' => $courier->id]);

        $this->assertNotNull($shift->fresh()->closed_by);
    }

    public function test_admin_can_add_a_bonus_but_a_moderator_cannot(): void
    {
        $courier = $this->courier();

        Livewire::actingAs(User::factory()->admin()->create())->test(CourierAccounts::class)
            ->assertOk()
            ->callAction('bonus', data: ['amount' => '12.00', 'note' => 'Reja'], arguments: ['courier' => $courier->id]);

        $this->assertSame(1, CourierTransaction::query()->where('type', 'bonus')->count());

        try {
            Livewire::actingAs(User::factory()->moderator()->create())->test(CourierAccounts::class)
                ->callAction('penalty', data: ['amount' => '3.00', 'note' => 'Kechikdi'], arguments: ['courier' => $courier->id]);
        } catch (\Throwable) {
        }

        $this->assertSame(0, CourierTransaction::query()->where('type', 'penalty')->count());
    }

    public function test_only_admin_and_moderator_open_the_accounts_page(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get(CourierAccounts::getUrl())->assertOk();
        $this->actingAs(User::factory()->moderator()->create())->get(CourierAccounts::getUrl())->assertOk();
        $this->actingAs(User::factory()->operator()->create())->get(CourierAccounts::getUrl())->assertForbidden();
    }
}
