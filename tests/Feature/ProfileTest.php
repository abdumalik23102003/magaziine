<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_renders(): void
    {
        $user = User::factory()->create(['name' => 'Zafar Karimov']);

        $this->actingAs($user)->get('/profile')->assertOk()->assertSee('Zafar Karimov');
    }

    public function test_profile_can_be_updated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put('/profile', [
            'name' => 'New Name',
            'email' => 'new@example.test',
            'phone' => '+998 90 111 22 33',
            'address' => 'Navoi 5',
        ])->assertRedirect();

        $user->refresh();
        $this->assertSame('New Name', $user->name);
        $this->assertSame('+998 90 111 22 33', $user->phone);
        $this->assertSame('Navoi 5', $user->address);
    }

    public function test_profile_update_cannot_grant_admin(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put('/profile', [
            'name' => $user->name,
            'email' => $user->email,
            'role' => 'admin',
        ]);

        $this->assertFalse($user->fresh()->isAdmin());
    }

    public function test_profile_update_does_not_change_the_email(): void
    {
        // Email faqat kod bilan almashadi (ProfileEmailChangeTest); band emailni olish ham shu yerda tekshiriladi.
        User::factory()->create(['email' => 'taken@example.test']);
        $user = User::factory()->create(['email' => 'mine@example.test']);

        $this->actingAs($user)->put('/profile', ['name' => 'X', 'email' => 'taken@example.test'])
            ->assertSessionHasNoErrors();

        $this->assertSame('mine@example.test', $user->fresh()->email);
    }

    public function test_password_change_requires_the_current_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put('/profile/password', [
            'current_password' => 'wrong',
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ])->assertSessionHasErrors('current_password');

        $this->actingAs($user)->put('/profile/password', [
            'current_password' => 'password',
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('brand-new-pass', $user->fresh()->password));
    }
}
