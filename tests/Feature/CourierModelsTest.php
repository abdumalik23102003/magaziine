<?php

namespace Tests\Feature;

use App\Enums\CourierStatus;
use App\Enums\CourierVehicle;
use App\Enums\UserRole;
use App\Models\Courier;
use App\Models\CourierInvite;
use App\Models\CourierShift;
use App\Models\Order;
use App\Models\User;
use App\Services\Accounts\AccountMerger;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourierModelsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_courier_is_a_profile_on_a_customer_account(): void
    {
        $user = User::factory()->create();
        $courier = Courier::factory()->for($user)->create();

        $this->assertTrue($user->courier->is($courier));
        $this->assertTrue($courier->user->is($user));
        // Rol o'zgarmaydi: kuryer ham mijoz.
        $this->assertSame(UserRole::Customer, $user->fresh()->role);
        $this->assertTrue($user->fresh()->isCourier());
        $this->assertFalse($user->fresh()->isStaff());
    }

    public function test_defaults_and_casts(): void
    {
        $courier = Courier::factory()->create();

        $this->assertSame(CourierStatus::Active, $courier->status);
        $this->assertSame(CourierVehicle::None, $courier->vehicle);
        $this->assertFalse($courier->on_shift);
        $this->assertFalse($courier->on_pause);
        $this->assertSame('0.00', $courier->delivery_rate);
    }

    public function test_a_blocked_courier_is_not_an_active_courier(): void
    {
        $courier = Courier::factory()->blocked()->create();

        $this->assertFalse($courier->isActive());
        $this->assertFalse($courier->user->fresh()->isCourier());
        $this->assertSame(0, Courier::query()->active()->count());
    }

    public function test_one_user_cannot_have_two_courier_profiles(): void
    {
        $user = User::factory()->create();
        Courier::factory()->for($user)->create();

        $this->expectException(QueryException::class);

        Courier::factory()->for($user)->create();
    }

    public function test_orders_can_reference_a_courier(): void
    {
        $courier = Courier::factory()->create();
        $order = Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => 'pending',
            'total_price' => '10.00',
            'courier_id' => $courier->id,
        ]);

        $this->assertTrue($order->courier->is($courier));
        $this->assertTrue($courier->orders->first()->is($order));
    }

    public function test_soft_deleting_a_courier_keeps_the_account(): void
    {
        $courier = Courier::factory()->create();
        $user = $courier->user;

        $courier->delete();

        $this->assertNull($user->fresh()->courier);
        $this->assertNotNull(User::query()->find($user->id));
        $this->assertNotNull(Courier::withTrashed()->find($courier->id));
    }

    public function test_open_shift_lookup(): void
    {
        $courier = Courier::factory()->create();
        CourierShift::create(['courier_id' => $courier->id, 'started_at' => now()->subDay(), 'ended_at' => now()->subDay()->addHours(8)]);
        $open = CourierShift::create(['courier_id' => $courier->id, 'started_at' => now()]);

        $this->assertTrue($courier->openShift()->is($open));
        $this->assertTrue($open->isOpen());
        $this->assertSame(0, $open->orders_count);
    }

    public function test_invite_usability(): void
    {
        $fresh = CourierInvite::create(['token_hash' => hash('sha256', 'a'), 'expires_at' => now()->addHours(24)]);
        $expired = CourierInvite::create(['token_hash' => hash('sha256', 'b'), 'expires_at' => now()->subMinute()]);
        $used = CourierInvite::create(['token_hash' => hash('sha256', 'c'), 'expires_at' => now()->addHour(), 'used_at' => now()]);

        $this->assertTrue($fresh->isUsable());
        $this->assertFalse($expired->isUsable());
        $this->assertFalse($used->isUsable());
        $this->assertSame([$fresh->id], CourierInvite::query()->usable()->pluck('id')->all());
    }

    public function test_merging_a_courier_placeholder_moves_the_courier_profile(): void
    {
        $from = User::factory()->create(['email' => null]);
        $from->forceFill(['telegram_id' => 777, 'has_password' => false])->save();
        $into = User::factory()->create();
        $courier = Courier::factory()->for($from)->create();

        app(AccountMerger::class)->merge($from, $into);

        $this->assertSame($into->id, $courier->fresh()->user_id);
        $this->assertNull(User::query()->find($from->id));
    }

    public function test_two_couriers_cannot_be_merged(): void
    {
        $from = User::factory()->create();
        $into = User::factory()->create();
        Courier::factory()->for($from)->create();
        Courier::factory()->for($into)->create();

        $this->assertNotNull(app(AccountMerger::class)->refusal($from, $into));
    }
}
