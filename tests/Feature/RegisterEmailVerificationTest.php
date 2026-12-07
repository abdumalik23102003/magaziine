<?php

namespace Tests\Feature;

use App\Mail\LoginCodeMail;
use App\Models\LoginCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

class RegisterEmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function register(string $email = 'ali@example.test'): TestResponse
    {
        return $this->post('/register', [
            'name' => 'Ali Valiyev',
            'email' => $email,
            'password' => 'secret-pass-1',
            'password_confirmation' => 'secret-pass-1',
        ]);
    }

    /** Emailga ketgan ochiq kodni qaytaradi (Mail::fake() oldindan chaqirilgan bo'lishi kerak). */
    private function sentCode(string $email): string
    {
        $code = null;

        Mail::assertSent(LoginCodeMail::class, function (LoginCodeMail $mail) use (&$code, $email): bool {
            $code = $mail->code;

            return $mail->hasTo($email);
        });

        return (string) $code;
    }

    public function test_register_sends_a_code_and_leaves_the_email_unverified(): void
    {
        Mail::fake();

        $this->register('Ali@Example.test')->assertRedirect(route('profile.email.verify'));

        $user = User::query()->where('email', 'ali@example.test')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->email_verified_at);
        $this->sentCode('ali@example.test');
    }

    public function test_the_emailed_code_verifies_the_new_account(): void
    {
        Mail::fake();
        $this->register();
        $code = $this->sentCode('ali@example.test');

        $this->post('/profile/email/verify', ['code' => $code])
            ->assertRedirect(route('profile'))
            ->assertSessionHasNoErrors();

        $this->assertNotNull(User::query()->where('email', 'ali@example.test')->firstOrFail()->email_verified_at);
    }

    public function test_a_wrong_code_leaves_the_account_unverified(): void
    {
        Mail::fake();
        $this->register();
        $code = $this->sentCode('ali@example.test');

        $this->post('/profile/email/verify', ['code' => $code === '000000' ? '111111' : '000000'])
            ->assertSessionHasErrors('code');

        $this->assertNull(User::query()->where('email', 'ali@example.test')->firstOrFail()->email_verified_at);
    }

    public function test_a_mail_failure_does_not_undo_the_registration(): void
    {
        Mail::shouldReceive('to')->andThrow(new RuntimeException('smtp down'));

        $this->register()->assertRedirect(route('home'))->assertSessionHas('status');

        $user = User::query()->where('email', 'ali@example.test')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->email_verified_at);
        $this->assertSame(0, LoginCode::query()->count());
    }

    public function test_unverified_users_see_a_banner_and_verified_users_do_not(): void
    {
        $unverified = User::factory()->unverified()->create(['email' => 'u@example.test']);

        $this->actingAs($unverified)->get('/')->assertOk()->assertSee(Str::after(__('site.banner.email_unverified'), ':email'));
        $this->actingAs($unverified)->get('/profile')->assertOk()->assertDontSee('is not verified yet');

        $this->actingAs(User::factory()->create())->get('/')->assertOk()->assertDontSee('is not verified yet');
    }

    public function test_users_without_an_email_see_no_banner(): void
    {
        $user = User::factory()->create(['email' => null, 'email_verified_at' => null]);

        $this->actingAs($user)->get('/')->assertOk()->assertDontSee('is not verified yet');
    }
}
