<?php

namespace Tests\Feature;

use App\Enums\CourierTransactionType as Type;
use App\Models\Courier;
use App\Models\User;
use App\Services\Couriers\CourierLedger;
use App\Support\CourierText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class CourierAccountPageTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    public function test_the_courier_sees_debt_pay_balance_and_history(): void
    {
        $user = $this->makeCourier();
        $courier = Courier::query()->where('user_id', $user->id)->firstOrFail();
        $ledger = app(CourierLedger::class);
        $ledger->record($courier, Type::Collect, '120.00');
        $ledger->record($courier, Type::Handover, '90.00');
        $ledger->record($courier, Type::Earning, '20.00');
        $ledger->record($courier, Type::Bonus, '5.00', 'Reja bajarildi');

        $this->actingAs($user)->get('/courier/account')
            ->assertOk()
            ->assertSee(CourierText::money('30.00'))
            ->assertSee(CourierText::money('25.00'))
            ->assertSee('Reja bajarildi');
    }

    public function test_the_page_shows_only_the_own_entries(): void
    {
        $mine = $this->makeCourier(name: 'Men');
        $other = $this->makeCourier(name: 'Boshqa');
        $otherCourier = Courier::query()->where('user_id', $other->id)->firstOrFail();
        app(CourierLedger::class)->record($otherCourier, Type::Bonus, '77.00', 'Begona yozuv');

        $this->actingAs($mine)->get('/courier/account')->assertOk()->assertDontSee('Begona yozuv');
    }

    public function test_an_empty_account_renders(): void
    {
        $this->actingAs($this->makeCourier())->get('/courier/account')->assertOk();
    }

    public function test_a_customer_is_refused(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['telegram_id' => 555111])->save();

        $this->actingAs($user)->get('/courier/account')->assertForbidden();
    }

    public function test_the_tab_bar_links_to_the_account(): void
    {
        $this->actingAs($this->makeCourier())->get('/courier/open')->assertOk()->assertSee('/courier/account');
    }
}
