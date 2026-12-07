<?php

namespace Tests\Feature;

use App\Filament\Pages\SiteSettings;
use App\Http\Middleware\SetLocale;
use App\Models\User;
use App\Services\Api\ApiTokenService;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SiteLocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_setting_is_the_default_language_and_falls_back_to_the_config(): void
    {
        config(['app.default_locale' => 'en']);
        $this->assertSame('en', Settings::locale());

        Settings::set(Settings::LOCALE, 'ru');
        $this->assertSame('ru', Settings::locale());

        Settings::set(Settings::LOCALE, 'xx');
        $this->assertSame('en', Settings::locale());
    }

    public function test_the_users_own_language_wins_over_the_site_setting(): void
    {
        Settings::set(Settings::LOCALE, 'ru');

        $this->assertSame('uz', SetLocale::resolve('uz'));
        $this->assertSame('ru', SetLocale::resolve(null));
        $this->assertSame('ru', SetLocale::resolve('de'));
    }

    public function test_requests_use_the_site_language(): void
    {
        Settings::set(Settings::LOCALE, 'ru');
        $this->get('/')->assertOk();
        $this->assertSame('ru', app()->getLocale());

        $user = User::factory()->create(['locale' => 'en']);
        $this->actingAs($user)->get('/')->assertOk();
        $this->assertSame('en', app()->getLocale());
    }

    public function test_only_admins_can_change_the_language(): void
    {
        $this->actingAs(User::factory()->operator()->create())->get('/admin/settings')->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        Livewire::test(SiteSettings::class)->fillForm(['locale' => 'en'])->call('save')->assertHasNoFormErrors();

        $this->assertSame('en', Settings::get(Settings::LOCALE));
    }

    public function test_a_guest_picks_a_language_for_the_session(): void
    {
        Settings::set(Settings::LOCALE, 'uz');

        $this->from('/catalog')->post('/locale', ['locale' => 'ru'])->assertRedirect('/catalog');
        $this->get('/')->assertOk();
        $this->assertSame('ru', app()->getLocale());
    }

    public function test_every_role_saves_its_own_language_to_the_profile(): void
    {
        foreach (['admin', 'moderator', 'partner', 'operator'] as $role) {
            $user = User::factory()->{$role}()->create();
            $this->actingAs($user)->post('/locale', ['locale' => 'en'])->assertRedirect();
            $this->assertSame('en', $user->fresh()->locale);
        }

        $customer = User::factory()->create();
        $this->actingAs($customer)->post('/locale', ['locale' => 'ru'])->assertRedirect();
        $this->assertSame('ru', $customer->fresh()->locale);
    }

    public function test_an_unknown_language_is_rejected(): void
    {
        $user = User::factory()->create(['locale' => 'uz']);

        $this->actingAs($user)->post('/locale', ['locale' => 'de'])->assertSessionHasErrors('locale');
        $this->assertSame('uz', $user->fresh()->locale);
    }

    public function test_the_site_shows_the_language_switcher(): void
    {
        $this->get('/')->assertOk()->assertSee(route('locale.update'), false);
    }

    public function test_the_admin_panel_shows_the_language_switcher(): void
    {
        $this->actingAs(User::factory()->moderator()->create())->get('/admin')->assertOk()->assertSee('name="locale"', false);
    }

    public function test_the_partner_panel_shows_the_language_switcher(): void
    {
        $this->actingAs(User::factory()->partner()->create())->get('/partner')->assertOk()->assertSee('name="locale"', false);
    }

    public function test_the_api_uses_the_user_language_then_the_site_setting(): void
    {
        Settings::set(Settings::LOCALE, 'ru');
        $user = User::factory()->create(['locale' => null]);
        $token = app(ApiTokenService::class)->issue($user)['token'] ?? null;

        $this->assertNotNull($token);
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$token])->assertOk();
        $this->assertSame('ru', app()->getLocale());

        $user->forceFill(['locale' => 'en'])->save();
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$token])->assertOk();
        $this->assertSame('en', app()->getLocale());
    }
}
