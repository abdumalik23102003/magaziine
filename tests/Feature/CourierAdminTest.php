<?php

namespace Tests\Feature;

use App\Enums\CourierStatus;
use App\Enums\CourierVehicle;
use App\Enums\OrderStatus;
use App\Filament\Resources\Couriers\Pages\EditCourier;
use App\Filament\Resources\Couriers\Pages\ListCouriers;
use App\Models\AuditLog;
use App\Models\Courier;
use App\Models\CourierShift;
use App\Models\Order;
use App\Models\User;
use App\Services\Couriers\CourierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class CourierAdminTest extends TestCase
{
    use RefreshDatabase;

    private function staff(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();

        return $user;
    }

    private function service(): CourierService
    {
        return app(CourierService::class);
    }

    private function customerWithPhone(string $phone): User
    {
        return User::factory()->create(['phone' => $phone]);
    }

    // ---- Ruxsatlar ----

    public function test_only_admin_and_moderator_manage_couriers(): void
    {
        foreach (['admin', 'moderator'] as $role) {
            $user = $this->staff($role);
            $this->assertTrue($user->can('viewAny', Courier::class), $role);
            $this->assertTrue($user->can('create', Courier::class), $role);
        }

        foreach (['operator', 'partner'] as $role) {
            $user = $this->staff($role);
            $this->assertFalse($user->can('viewAny', Courier::class), $role);
            $this->assertFalse($user->can('create', Courier::class), $role);
        }

        $this->assertFalse(User::factory()->create()->can('viewAny', Courier::class));
    }

    public function test_a_disabled_moderator_has_no_access(): void
    {
        $moderator = $this->staff('moderator');
        $moderator->forceFill(['is_active' => false])->save();

        $this->assertFalse($moderator->can('viewAny', Courier::class));
    }

    public function test_admin_and_moderator_open_the_pages_operator_does_not(): void
    {
        $courier = Courier::factory()->create();

        foreach (['admin', 'moderator'] as $role) {
            $this->actingAs($this->staff($role));
            $this->get('/admin/couriers')->assertOk();
            $this->get("/admin/couriers/{$courier->id}/edit")->assertOk();
        }

        $this->actingAs($this->staff('operator'));
        $this->get('/admin/couriers')->assertForbidden();

        $this->actingAs(User::factory()->create());
        $this->get('/admin/couriers')->assertForbidden();
    }

    // ---- Servis ----

    public function test_a_customer_is_found_by_phone_in_any_format(): void
    {
        $user = $this->customerWithPhone('+998 90 123-45-67');

        $this->assertTrue($this->service()->findCustomerByPhone('998901234567')->is($user));
        $this->assertTrue($this->service()->findCustomerByPhone('(90) 123 45 67')->is($user));
    }

    public function test_an_unknown_or_ambiguous_phone_is_refused(): void
    {
        $this->customerWithPhone('+998901111111');
        $this->customerWithPhone('+998902222222');
        // Boshqa davlat kodi, oxirgi 9 raqami bir xil.
        $this->customerWithPhone('+7 902 222 222');

        try {
            $this->service()->findCustomerByPhone('+998909999999');
            $this->fail('Telefon topilmasligi kerak edi.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('phone', $e->errors());
        }

        try {
            $this->service()->findCustomerByPhone('902222222');
            $this->fail('Ikkita mijoz bo\'lgani uchun rad etilishi kerak edi.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('phone', $e->errors());
        }
    }

    public function test_staff_and_partner_phones_are_never_matched(): void
    {
        $admin = $this->staff('admin');
        $admin->forceFill(['phone' => '+998903333333'])->save();

        $this->expectException(ValidationException::class);

        $this->service()->findCustomerByPhone('+998903333333');
    }

    public function test_adding_a_courier_keeps_the_customer_role_and_writes_audit(): void
    {
        $by = $this->staff('moderator');
        $user = User::factory()->create(['phone' => null]);

        $courier = $this->service()->add($user, ' +998 90 555 66 77 ', $by, CourierVehicle::Moto, '1.5');

        $this->assertSame('+998 90 555 66 77', $courier->phone);
        $this->assertSame(CourierVehicle::Moto, $courier->vehicle);
        $this->assertSame('1.50', $courier->delivery_rate);
        $this->assertSame($by->id, $courier->added_by);
        $this->assertSame('customer', $user->fresh()->role->value);
        // Mijoz profilida telefon bo'lmasa, to'ldiriladi.
        $this->assertSame('+998 90 555 66 77', $user->fresh()->phone);
        $this->assertSame(1, AuditLog::query()->where('action', 'courier.created')->where('actor_id', $by->id)->count());
    }

    public function test_one_user_cannot_be_added_twice(): void
    {
        $user = User::factory()->create();
        $this->service()->add($user, '+998901234567');

        $this->expectException(ValidationException::class);

        $this->service()->add($user, '+998901234567');
    }

    public function test_staff_disabled_and_partner_accounts_cannot_become_couriers(): void
    {
        foreach (['admin', 'moderator', 'operator', 'partner'] as $role) {
            try {
                $this->service()->add($this->staff($role), '+998901234567');
                $this->fail("{$role} kuryer bo'lmasligi kerak edi.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('user', $e->errors(), $role);
            }
        }

        $disabled = User::factory()->inactive()->create();
        $this->expectException(ValidationException::class);
        $this->service()->add($disabled, '+998901234567');
    }

    public function test_a_bad_phone_or_rate_is_refused(): void
    {
        $user = User::factory()->create();

        foreach ([['abc', 0], ['123', 0], ['+998901234567', -1], ['+998901234567', 'x']] as [$phone, $rate]) {
            try {
                $this->service()->add($user, $phone, null, CourierVehicle::None, $rate);
                $this->fail('Rad etilishi kerak edi: '.$phone.' / '.$rate);
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }

        $this->assertSame(0, Courier::query()->count());
    }

    public function test_update_changes_only_given_fields_and_audits_the_difference(): void
    {
        $by = $this->staff('admin');
        $courier = Courier::factory()->create(['delivery_rate' => '1.00', 'phone' => '+998900000001']);

        $this->service()->update($courier, ['delivery_rate' => '2.5', 'vehicle' => 'car'], $by);

        $fresh = $courier->fresh();
        $this->assertSame('2.50', $fresh->delivery_rate);
        $this->assertSame(CourierVehicle::Car, $fresh->vehicle);
        $this->assertSame('+998900000001', $fresh->phone);

        $log = AuditLog::query()->where('action', 'courier.updated')->firstOrFail();
        $this->assertSame('1.00', $log->old_values['delivery_rate']);
        $this->assertSame('2.50', $log->new_values['delivery_rate']);

        // O'zgarish yo'q bo'lsa, qayta audit yozilmaydi.
        $this->service()->update($fresh, ['delivery_rate' => '2.50'], $by);
        $this->assertSame(1, AuditLog::query()->where('action', 'courier.updated')->count());
    }

    public function test_blocking_closes_the_open_shift_and_unblocking_restores_access(): void
    {
        $by = $this->staff('moderator');
        $courier = Courier::factory()->onShift()->create();
        $shift = CourierShift::create(['courier_id' => $courier->id, 'started_at' => now()->subHour()]);

        $this->service()->block($courier, $by);

        $fresh = $courier->fresh();
        $this->assertSame(CourierStatus::Blocked, $fresh->status);
        $this->assertFalse($fresh->on_shift);
        $this->assertNull($fresh->shift_started_at);
        $this->assertNotNull($shift->fresh()->ended_at);
        $this->assertSame($by->id, $shift->fresh()->closed_by);

        $this->service()->unblock($fresh, $by);

        $this->assertSame(CourierStatus::Active, $courier->fresh()->status);
        $this->assertSame(1, AuditLog::query()->where('action', 'courier.blocked')->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'courier.unblocked')->count());
    }

    public function test_blocking_twice_writes_one_audit_record(): void
    {
        $courier = Courier::factory()->create();

        $this->service()->block($courier);
        $this->service()->block($courier);

        $this->assertSame(1, AuditLog::query()->where('action', 'courier.blocked')->count());
    }

    public function test_removing_is_refused_while_the_courier_has_active_orders(): void
    {
        $courier = Courier::factory()->create();
        Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => OrderStatus::OnTheWay,
            'total_price' => '10.00',
            'courier_id' => $courier->id,
        ]);

        try {
            $this->service()->remove($courier);
            $this->fail('Faol buyurtmasi bor kuryer olib tashlanmasligi kerak edi.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('courier', $e->errors());
        }

        $this->assertNotNull(Courier::query()->find($courier->id));
    }

    public function test_a_removed_courier_can_be_added_again_with_the_same_profile(): void
    {
        $courier = Courier::factory()->create();
        $user = $courier->user;
        $this->service()->remove($courier);

        $this->assertNull(Courier::query()->find($courier->id));

        $again = $this->service()->add($user, '+998907777777', null, CourierVehicle::Bike, 3);

        $this->assertSame($courier->id, $again->id);
        $this->assertSame(CourierStatus::Active, $again->fresh()->status);
        $this->assertSame(1, Courier::query()->count());
    }

    // ---- Filament ----

    public function test_admin_adds_a_courier_by_phone_from_the_list_page(): void
    {
        $user = $this->customerWithPhone('+998 91 000-11-22');
        $this->actingAs($this->staff('admin'));

        Livewire::test(ListCouriers::class)
            ->callAction('addByPhone', ['phone' => '910001122', 'vehicle' => 'bike', 'delivery_rate' => 2]);

        $courier = Courier::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame(CourierVehicle::Bike, $courier->vehicle);
        $this->assertSame('2.00', $courier->delivery_rate);
    }

    public function test_the_list_page_blocks_and_unblocks(): void
    {
        $courier = Courier::factory()->create();
        $this->actingAs($this->staff('moderator'));

        Livewire::test(ListCouriers::class)->callTableAction('block', $courier);
        $this->assertSame(CourierStatus::Blocked, $courier->fresh()->status);

        Livewire::test(ListCouriers::class)->callTableAction('unblock', $courier);
        $this->assertSame(CourierStatus::Active, $courier->fresh()->status);
    }

    public function test_the_edit_page_saves_through_the_service(): void
    {
        $courier = Courier::factory()->create();
        $this->actingAs($this->staff('admin'));

        Livewire::test(EditCourier::class, ['record' => $courier->getRouteKey()])
            ->fillForm(['phone' => '+998 90 111 22 33', 'vehicle' => 'moto', 'delivery_rate' => 4])
            ->call('save')
            ->assertHasNoFormErrors();

        $fresh = $courier->fresh();
        $this->assertSame('+998 90 111 22 33', $fresh->phone);
        $this->assertSame(CourierVehicle::Moto, $fresh->vehicle);
        $this->assertSame('4.00', $fresh->delivery_rate);
        $this->assertSame(1, AuditLog::query()->where('action', 'courier.updated')->count());
    }
}
