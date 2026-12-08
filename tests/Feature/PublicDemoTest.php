<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Internetga ochiq demo (DEMO_PUBLIC): demo hisoblarning kirish ma'lumotlari qulf, banner va login sahifasidagi hisoblar. */
class PublicDemoTest extends TestCase
{
    use RefreshDatabase;

    private function demoAdmin(): User
    {
        return User::factory()->admin()->create(['email' => 'admin@demo.test']);
    }

    public function test_demo_accounts_are_editable_when_public_demo_is_off(): void
    {
        $admin = $this->demoAdmin();

        $admin->forceFill(['password' => 'new-password'])->save();

        $this->assertTrue(password_verify('new-password', $admin->fresh()->password));
    }

    public function test_demo_account_login_details_are_locked_in_public_demo(): void
    {
        config(['demo.public' => true]);
        $admin = $this->demoAdmin();

        foreach (['password' => 'new-password', 'email' => 'me@example.com', 'role' => UserRole::Customer, 'is_active' => false] as $column => $value) {
            try {
                $admin->fresh()->forceFill([$column => $value])->save();
                $this->fail("{$column} o'zgarmasligi kerak edi.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($column, $e->errors());
            }
        }

        $fresh = $admin->fresh();
        $this->assertSame('admin@demo.test', $fresh->email);
        $this->assertTrue(password_verify('password', $fresh->password));
        $this->assertTrue($fresh->is_active);
    }

    public function test_other_demo_account_fields_and_real_accounts_stay_editable(): void
    {
        config(['demo.public' => true]);
        $admin = $this->demoAdmin();
        $real = User::factory()->create(['email' => 'someone@example.com']);

        $admin->update(['name' => 'Yangi ism']);
        $real->forceFill(['password' => 'new-password'])->save();
        $real->delete();

        $this->assertSame('Yangi ism', $admin->fresh()->name);
        $this->assertNull(User::find($real->id));
    }

    public function test_demo_account_cannot_be_deleted_in_public_demo(): void
    {
        config(['demo.public' => true]);
        $admin = $this->demoAdmin();

        $this->expectException(ValidationException::class);

        try {
            $admin->delete();
        } finally {
            $this->assertNotNull(User::find($admin->id));
        }
    }

    public function test_profile_password_form_shows_an_error_instead_of_changing_it(): void
    {
        config(['demo.public' => true]);
        $customer = User::factory()->create(['email' => 'customer1@demo.test']);

        $this->actingAs($customer)
            ->from('/profile')
            ->put('/profile/password', [
                'current_password' => 'password',
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])
            ->assertRedirect('/profile')
            ->assertSessionHasErrors('password');

        $this->assertTrue(password_verify('password', $customer->fresh()->password));
    }

    public function test_public_demo_never_turns_on_in_production(): void
    {
        config(['demo.public' => true]);
        $this->app->detectEnvironment(fn () => 'production');
        $admin = $this->demoAdmin();

        $admin->forceFill(['password' => 'new-password'])->save();

        $this->assertTrue(password_verify('new-password', $admin->fresh()->password));
    }

    public function test_login_pages_list_demo_accounts_and_show_the_banner_only_in_public_demo(): void
    {
        $this->get('/login')->assertOk()->assertDontSee('admin@demo.test')->assertDontSee(__('demo.banner'));

        config(['demo.public' => true]);

        $this->get('/login')
            ->assertOk()
            ->assertSee(__('demo.banner'))
            ->assertSee(__('demo.accounts.title'))
            ->assertSee('admin@demo.test')
            ->assertSee('courier1@demo.test');

        $this->get('/admin/login')->assertOk()->assertSee('admin@demo.test')->assertSee(__('demo.banner'));
        $this->get('/partner/login')->assertOk()->assertSee('partner@demo.test');
    }
}
