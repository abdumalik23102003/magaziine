<?php

namespace Tests\Feature\Api;

use App\Mail\LoginCodeMail;
use App\Models\Apartment;
use App\Models\ApiToken;
use App\Models\User;
use App\Services\Api\ApiTokenService;
use App\Support\ApiSummaries;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;

class ApiFoundationTest extends ApiTestCase
{
    public function test_health_is_public_and_wrapped_in_data(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('data.status', 'ok')
            ->assertJsonPath('data.version', 'v1');
    }

    public function test_missing_or_bad_token_gets_the_unauthenticated_error_shape(): void
    {
        $this->getJson('/api/v1/me')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated')
            ->assertJsonStructure(['error' => ['code', 'message']]);

        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer 1|nonsense'])->assertUnauthorized();
    }

    public function test_unknown_routes_and_models_use_the_not_found_shape(): void
    {
        $this->getJson('/api/v1/nope')->assertNotFound()->assertJsonPath('error.code', 'not_found');
        $this->getJson('/api/v1/products/no-such-product')->assertNotFound()->assertJsonPath('error.code', 'not_found');
    }

    public function test_validation_errors_list_fields(): void
    {
        $this->postJson('/api/v1/auth/login', [])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonStructure(['error' => ['fields' => ['email', 'password']]]);
    }

    public function test_password_login_issues_a_token_that_opens_me_and_logout_revokes_it(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'boss@example.com', 'password' => 'secret-pass-1']);

        $login = $this->postJson('/api/v1/auth/login', ['email' => 'boss@example.com', 'password' => 'secret-pass-1'])
            ->assertCreated()
            ->assertJsonStructure(['data' => ['token', 'token_type', 'expires_at', 'user' => ['id', 'role']]])
            ->assertJsonPath('data.user.role', 'admin');

        $headers = ['Authorization' => 'Bearer '.$login->json('data.token')];

        $this->getJson('/api/v1/me', $headers)->assertOk()->assertJsonPath('data.id', $admin->id)->assertJsonPath('data.abilities.0', 'staff');
        $this->postJson('/api/v1/auth/logout', [], $headers)->assertOk();
        $this->getJson('/api/v1/me', $headers)->assertUnauthorized();
    }

    public function test_wrong_password_and_inactive_users_cannot_sign_in(): void
    {
        User::factory()->create(['email' => 'a@example.com', 'password' => 'right-pass-1']);
        User::factory()->inactive()->create(['email' => 'b@example.com', 'password' => 'right-pass-1']);

        $this->postJson('/api/v1/auth/login', ['email' => 'a@example.com', 'password' => 'wrong'])->assertStatus(422);
        $this->postJson('/api/v1/auth/login', ['email' => 'b@example.com', 'password' => 'right-pass-1'])->assertStatus(422);
    }

    public function test_email_code_flow_returns_a_token(): void
    {
        Mail::fake();

        $this->postJson('/api/v1/auth/email/request', ['email' => 'new@example.com'])->assertStatus(202)->assertJsonPath('data.sent', true);

        $code = null;
        Mail::assertSent(LoginCodeMail::class, function (LoginCodeMail $mail) use (&$code): bool {
            $code = $mail->code;

            return true;
        });

        $this->postJson('/api/v1/auth/email/verify', ['email' => 'new@example.com', 'code' => '000000'])->assertStatus(422);
        $this->postJson('/api/v1/auth/email/verify', ['email' => 'new@example.com', 'code' => (string) $code])
            ->assertCreated()
            ->assertJsonPath('data.user.email', 'new@example.com');
    }

    public function test_expired_tokens_and_deactivated_users_are_rejected(): void
    {
        $user = User::factory()->create();
        $issued = app(ApiTokenService::class)->issue($user);
        $headers = ['Authorization' => 'Bearer '.$issued['token']];

        $issued['model']->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->getJson('/api/v1/me', $headers)->assertUnauthorized();

        $issued['model']->forceFill(['expires_at' => now()->addDay()])->save();
        $this->getJson('/api/v1/me', $headers)->assertOk();

        $user->forceFill(['is_active' => false])->save();
        $this->getJson('/api/v1/me', $headers)->assertUnauthorized();
    }

    public function test_only_a_hash_of_the_token_is_stored(): void
    {
        $issued = app(ApiTokenService::class)->issue(User::factory()->create());

        $this->assertStringNotContainsString(explode('|', $issued['token'])[1], (string) ApiToken::query()->value('token_hash'));
    }

    public function test_abilities_gate_the_role_areas(): void
    {
        $customer = User::factory()->create();

        $this->getJson('/api/v1/staff/orders', $this->as($customer))->assertForbidden()->assertJsonPath('error.code', 'forbidden');
        $this->getJson('/api/v1/courier/shift', $this->as($customer))->assertForbidden();
        $this->getJson('/api/v1/admin/users', $this->as(User::factory()->operator()->create()))->assertForbidden();
        $this->getJson('/api/v1/admin/users', $this->as(User::factory()->admin()->create()))->assertOk();
    }

    public function test_staff_tokens_carry_their_apartment_abilities(): void
    {
        $operator = User::factory()->operator()->create();
        $apartment = Apartment::factory()->create(['lat' => 41.2, 'lng' => 69.1]);
        $operator->apartments()->attach($apartment->id);

        $abilities = $this->getJson('/api/v1/me', $this->as($operator))->assertOk()->json('data.abilities');

        $this->assertEqualsCanonicalizing(['staff', 'operator', 'apartment:'.$apartment->id, 'apartment:'.Apartment::main()->id], $abilities);
    }

    public function test_every_api_route_is_documented_and_the_generated_files_are_current(): void
    {
        $summaries = ApiSummaries::all();

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/v1/') && str_starts_with((string) $route->getName(), 'api.')) {
                $this->assertArrayHasKey($route->getName(), $summaries, 'Tavsif yo\'q: '.$route->getName());
            }
        }

        $this->artisan('api:docs --check')->assertSuccessful();
    }

    public function test_live_channels_can_be_authorised_with_a_token(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'k',
            'broadcasting.connections.reverb.secret' => 's',
            'broadcasting.connections.reverb.app_id' => '1',
        ]);

        // Kanallar ilova yuklanganda standart (null) drayverga yozilgan; bu yerda reverb drayveriga qayta ulanadi.
        require base_path('routes/channels.php');

        $staff = $this->as(User::factory()->operator()->create());
        $payload = ['socket_id' => '123.456', 'channel_name' => 'private-orders.staff'];

        $this->postJson('/api/v1/broadcasting/auth', $payload, $staff)->assertOk()->assertJsonStructure(['auth']);
        $this->postJson('/api/v1/broadcasting/auth', $payload, $this->as(User::factory()->create()))->assertForbidden();
        $this->postJson('/api/v1/broadcasting/auth', $payload)->assertUnauthorized();
    }
}
