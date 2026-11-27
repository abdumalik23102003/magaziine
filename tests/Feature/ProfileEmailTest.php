<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** PUT /profile emailni o'zgartirmaydi: email faqat ProfileEmailController (kod bilan) orqali almashadi. */
class ProfileEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_without_email_can_update_the_profile(): void
    {
        $user = User::factory()->create(['email' => null]);

        $this->actingAs($user)
            ->put('/profile', ['name' => 'Telegram Person', 'phone' => '+998 90 111 22 33'])
            ->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('Telegram Person', $user->name);
        $this->assertNull($user->email);
    }

    public function test_profile_update_ignores_an_email_in_the_request(): void
    {
        $user = User::factory()->create(['email' => 'keep@example.test']);

        $this->actingAs($user)
            ->put('/profile', ['name' => $user->name, 'email' => 'other@example.test'])
            ->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('keep@example.test', $user->email);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_profile_update_cannot_set_an_email_for_a_user_without_one(): void
    {
        $user = User::factory()->create(['email' => null, 'email_verified_at' => null]);

        $this->actingAs($user)->put('/profile', ['name' => $user->name, 'email' => 'sneaky@example.test']);

        $this->assertNull($user->fresh()->email);
    }
}
