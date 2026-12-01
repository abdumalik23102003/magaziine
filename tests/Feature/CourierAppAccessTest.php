<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class CourierAppAccessTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    public function test_an_active_courier_opens_the_app(): void
    {
        $courier = $this->makeCourier(name: 'Jasur');

        $this->actingAs($courier)->get('/courier')->assertOk()->assertSee('Jasur');
    }

    public function test_a_guest_is_sent_to_the_telegram_sign_in_and_returns_afterwards(): void
    {
        $this->get('/courier')->assertRedirect(route('tma.login'));

        $this->assertSame(url('/courier'), session('tma.intended'));
    }

    public function test_an_account_without_telegram_is_sent_to_sign_in(): void
    {
        $this->actingAs(User::factory()->create())->get('/courier')->assertRedirect(route('tma.login'));
    }

    public function test_an_ordinary_customer_is_refused(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['telegram_id' => 123456])->save();

        $this->actingAs($user)->get('/courier')->assertForbidden();
    }

    public function test_a_blocked_courier_is_refused_with_a_clear_message(): void
    {
        $courier = $this->makeCourier('blocked');

        $this->actingAs($courier)->get('/courier')->assertForbidden()->assertSee('blocked');
    }

    public function test_the_courier_is_still_an_ordinary_customer(): void
    {
        $courier = $this->makeCourier();

        $this->assertSame('customer', $courier->role->value);
        $this->actingAs($courier)->get('/tma')->assertOk();
    }
}
