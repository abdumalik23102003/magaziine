<?php

namespace Tests\Feature;

use App\Mail\EmailChangedMail;
use App\Mail\LoginCodeMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ProfileEmailChangeTest extends TestCase
{
    use RefreshDatabase;

    /** Foydalanuvchi sifatida kodni so'raydi va emailga ketgan ochiq kodni qaytaradi. */
    private function requestCode(User $user, string $email): string
    {
        Mail::fake();

        $this->actingAs($user)->post('/profile/email', ['email' => $email])->assertRedirect(route('profile.email.verify'));

        $code = null;
        Mail::assertSent(LoginCodeMail::class, function (LoginCodeMail $mail) use (&$code, $email): bool {
            $code = $mail->code;

            return $mail->hasTo(strtolower($email));
        });

        return (string) $code;
    }

    private function wrongCode(string $real): string
    {
        return $real === '000000' ? '111111' : '000000';
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->post('/profile/email', ['email' => 'a@example.test'])->assertRedirect(route('login'));
        $this->get('/profile/email/verify')->assertRedirect(route('login'));
        $this->post('/profile/email/verify', ['code' => '123456'])->assertRedirect(route('login'));
    }

    public function test_requesting_a_code_does_not_change_the_email(): void
    {
        $user = User::factory()->create(['email' => 'old@example.test']);

        $this->requestCode($user, 'New@Example.test');

        $user->refresh();
        $this->assertSame('old@example.test', $user->email);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_the_correct_code_changes_and_verifies_the_email(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'old@example.test']);
        $code = $this->requestCode($user, 'new@example.test');

        $this->actingAs($user)->post('/profile/email/verify', ['code' => $code])
            ->assertRedirect(route('profile'))
            ->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('new@example.test', $user->email);
        $this->assertNotNull($user->email_verified_at);

        Mail::assertSent(EmailChangedMail::class, fn (EmailChangedMail $mail): bool => $mail->hasTo('old@example.test') && $mail->newEmail === 'new@example.test');
    }

    public function test_a_wrong_code_changes_nothing(): void
    {
        $user = User::factory()->create(['email' => 'old@example.test']);
        $code = $this->requestCode($user, 'new@example.test');

        $this->actingAs($user)->post('/profile/email/verify', ['code' => $this->wrongCode($code)])
            ->assertSessionHasErrors('code');

        $this->assertSame('old@example.test', $user->fresh()->email);
        Mail::assertNotSent(EmailChangedMail::class);
    }

    public function test_a_user_without_an_email_can_add_one(): void
    {
        $user = User::factory()->create(['email' => null, 'email_verified_at' => null, 'telegram_id' => 777001]);
        $code = $this->requestCode($user, 'added@example.test');

        $this->actingAs($user)->post('/profile/email/verify', ['code' => $code])->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('added@example.test', $user->email);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame(777001, (int) $user->telegram_id);
        Mail::assertNotSent(EmailChangedMail::class);
    }

    public function test_an_unverified_email_can_be_verified_with_a_code(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'mine@example.test']);
        $code = $this->requestCode($user, 'mine@example.test');

        $this->actingAs($user)->post('/profile/email/verify', ['code' => $code])->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('mine@example.test', $user->email);
        $this->assertNotNull($user->email_verified_at);
        Mail::assertNotSent(EmailChangedMail::class);
    }

    public function test_the_same_verified_email_is_rejected(): void
    {
        $user = User::factory()->create(['email' => 'same@example.test']);

        Mail::fake();
        $this->actingAs($user)->post('/profile/email', ['email' => 'SAME@example.test'])->assertSessionHasErrors('email');
        Mail::assertNothingSent();
    }

    public function test_an_email_of_another_account_is_not_taken_until_the_merge_is_confirmed(): void
    {
        $other = User::factory()->create(['email' => 'taken@example.test']);
        $user = User::factory()->create(['email' => 'mine@example.test']);

        // Kod yuboriladi (hisob bor-yo'qligi oshkor bo'lmaydi). Kod to'g'ri bo'lsa ham email o'z-o'zidan berilmaydi:
        // hisoblarni birlashtirish taklif qilinadi va faqat tasdiqdan keyin bajariladi (AccountMergeTest).
        $code = $this->requestCode($user, 'taken@example.test');

        $this->actingAs($user)->post('/profile/email/verify', ['code' => $code])
            ->assertRedirect(route('profile.email.merge'));

        $this->assertSame('mine@example.test', $user->fresh()->email);
        $this->assertSame('taken@example.test', $other->fresh()->email);
    }

    public function test_the_verify_page_needs_a_pending_request(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/profile/email/verify')->assertRedirect(route('profile'));
        $this->actingAs($user)->post('/profile/email/verify', ['code' => '123456'])->assertRedirect(route('profile'));
    }

    public function test_a_pending_request_cannot_be_used_by_another_user(): void
    {
        $owner = User::factory()->create(['email' => 'owner@example.test']);
        $intruder = User::factory()->create(['email' => 'intruder@example.test']);

        $code = $this->requestCode($owner, 'new-owner@example.test');

        $this->actingAs($intruder)->post('/profile/email/verify', ['code' => $code])->assertRedirect(route('profile'));

        $this->assertSame('intruder@example.test', $intruder->fresh()->email);
        $this->assertSame('owner@example.test', $owner->fresh()->email);
    }

    public function test_the_profile_page_offers_the_email_form(): void
    {
        $withEmail = User::factory()->create(['email' => 'has@example.test']);
        $this->actingAs($withEmail)->get('/profile')->assertOk()->assertSee(__('account.profile.change_email'));

        $without = User::factory()->create(['email' => null, 'email_verified_at' => null]);
        $this->actingAs($without)->get('/profile')->assertOk()->assertSee(__('account.profile.add_email'));
    }

    public function test_the_verify_page_renders_with_a_pending_request(): void
    {
        $user = User::factory()->create(['email' => 'old@example.test']);
        $this->requestCode($user, 'new@example.test');

        $this->actingAs($user)->get('/profile/email/verify')->assertOk()->assertSee('new@example.test');
    }
}
