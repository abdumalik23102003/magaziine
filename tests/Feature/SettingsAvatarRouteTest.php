<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsAvatarRouteTest extends TestCase
{
    use RefreshDatabase;

    public function test_opening_the_upload_address_redirects_to_settings(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/settings/avatar')
            ->assertRedirect(route('settings'));
    }

    public function test_guest_is_sent_to_login(): void
    {
        $this->get('/settings/avatar')->assertRedirect(route('login'));
    }
}
