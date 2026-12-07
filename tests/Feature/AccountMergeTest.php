<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Mail\EmailChangedMail;
use App\Mail\LoginCodeMail;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\WishlistItem;
use App\Services\Accounts\AccountMerger;
use App\Services\Accounts\TelegramLinkService;
use App\Services\Telegram\Bot\BotKernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Tests\TestCase;

class AccountMergeTest extends TestCase
{
    use RefreshDatabase;

    private int $update = 0;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'telegram.bot_token' => '123456:TEST-bot-token',
            'telegram.bot_username' => 'foodmart_test_bot',
            'geocoding.require_pin' => false,
        ]);

        Http::preventStrayRequests();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
    }

    private function placeholder(int $telegramId = 900): User
    {
        $user = User::factory()->create(['name' => 'Tg Person', 'email' => null]);
        $user->forceFill(['telegram_id' => $telegramId, 'has_password' => false])->save();

        return $user;
    }

    private function order(User $user): Order
    {
        return Order::query()->create([
            'user_id' => $user->id,
            'customer_name' => $user->name,
            'status' => OrderStatus::Pending,
            'total_price' => '10.00',
            'phone' => '+998901234567',
            'address' => 'Old street, Tashkent',
            'delivery_city' => 'Tashkent',
            'delivery_street' => 'Old street',
            'delivery_lat' => 41.3,
            'delivery_lng' => 69.2,
        ]);
    }

    private function social(User $user, string $provider, string $providerUserId): SocialAccount
    {
        return SocialAccount::query()->create([
            'user_id' => $user->id,
            'provider' => $provider,
            'provider_user_id' => $providerUserId,
            'email' => $user->email,
            'name' => $user->name,
        ]);
    }

    /** Email kodini so'raydi va kiritadi (isbot). $base: '/profile' yoki '/tma/profile'. */
    private function proveEmail(User $user, string $email, string $base = '/profile'): TestResponse
    {
        Mail::fake();

        $this->actingAs($user)->post($base.'/email', ['email' => $email])->assertRedirect();

        $code = null;
        Mail::assertSent(LoginCodeMail::class, function (LoginCodeMail $mail) use (&$code, $email): bool {
            $code = $mail->code;

            return $mail->hasTo($email);
        });

        return $this->actingAs($user)->post($base.'/email/verify', ['code' => (string) $code]);
    }

    // ------------------------------------------------------------ AccountMerger

    public function test_two_real_accounts_merge_into_one(): void
    {
        $from = User::factory()->create(['email' => 'old@example.test']);
        $into = User::factory()->create(['email' => 'main@example.test']);
        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->create(['stock' => 20]);

        $order = $this->order($from);
        $this->order($into);
        $from->carts()->create()->items()->create(['product_variant_id' => $variant->id, 'quantity' => 2]);
        $into->carts()->create()->items()->create(['product_variant_id' => $variant->id, 'quantity' => 1]);
        WishlistItem::query()->create(['user_id' => $from->id, 'product_id' => $product->id]);
        $this->social($from, 'google', 'g-1');
        $this->social($into, 'github', 'h-1');

        app(AccountMerger::class)->merge($from, $into, true);

        $this->assertModelMissing($from);
        $this->assertSame($into->id, $order->refresh()->user_id);
        $this->assertSame(2, $into->orders()->count());
        $this->assertSame(1, $into->carts()->count());
        $this->assertSame(3, (int) $into->carts()->firstOrFail()->items()->firstOrFail()->quantity);
        $this->assertDatabaseHas('wishlist_items', ['user_id' => $into->id, 'product_id' => $product->id]);
        $this->assertSame(['github', 'google'], $into->socialAccounts()->pluck('provider')->sort()->values()->all());
        $this->assertSame('main@example.test', $into->refresh()->email);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.merged', 'subject_id' => $into->id]);
    }

    public function test_the_same_provider_of_the_absorbed_account_is_dropped(): void
    {
        $from = User::factory()->create();
        $into = User::factory()->create();
        $this->social($from, 'google', 'g-from');
        $this->social($into, 'google', 'g-into');

        app(AccountMerger::class)->merge($from, $into, true);

        $this->assertSame(1, SocialAccount::query()->where('user_id', $into->id)->count());
        $this->assertDatabaseHas('social_accounts', ['user_id' => $into->id, 'provider_user_id' => 'g-into']);
        $this->assertDatabaseMissing('social_accounts', ['provider_user_id' => 'g-from']);
    }

    public function test_a_missing_email_and_password_are_taken_from_the_absorbed_account(): void
    {
        $into = $this->placeholder(910);
        $from = User::factory()->create(['email' => 'real@example.test', 'password' => 'secret-pass-1']);

        app(AccountMerger::class)->merge($from, $into, true);

        $into->refresh();
        $this->assertSame('real@example.test', $into->email);
        $this->assertNotNull($into->email_verified_at);
        $this->assertTrue($into->has_password);
        $this->assertTrue(Hash::check('secret-pass-1', $into->password));
        $this->assertSame(910, (int) $into->telegram_id);
    }

    public function test_staff_disabled_and_identical_accounts_are_refused(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $off = User::factory()->inactive()->create();
        $merger = app(AccountMerger::class);

        $this->assertNull($merger->refusal($a, $b));
        $this->assertNotNull($merger->refusal($a, $a));
        $this->assertNotNull($merger->refusal($admin, $a));
        $this->assertNotNull($merger->refusal($a, $admin));
        $this->assertNotNull($merger->refusal($off, $a));
        $this->assertNotNull($merger->refusal($a, $off));

        try {
            $merger->merge($admin, $a, true);
            $this->fail('A staff account must never be merged.');
        } catch (InvalidArgumentException) {
            $this->assertModelExists($admin);
        }
    }

    public function test_a_real_account_needs_explicit_permission_to_be_merged(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();

        $this->expectException(InvalidArgumentException::class);
        app(AccountMerger::class)->merge($a, $b);
    }

    // ------------------------------------------------------- TelegramLinkService

    public function test_linking_merges_a_real_telegram_account_only_when_confirmed(): void
    {
        $holder = User::factory()->create(['email' => 'tg@example.test']);
        $holder->forceFill(['telegram_id' => 700, 'locale' => 'en'])->save();
        $account = User::factory()->create();
        $order = $this->order($holder);
        $links = app(TelegramLinkService::class);

        try {
            $links->link($account, 700);
            $this->fail('Linking must be refused without confirmation.');
        } catch (ValidationException) {
            $this->assertModelExists($holder);
            $this->assertNull($account->refresh()->telegram_id);
        }

        $links->link($account, 700, 'tgname', true);

        $this->assertModelMissing($holder);
        $account->refresh();
        $this->assertSame(700, (int) $account->telegram_id);
        $this->assertSame('tgname', $account->telegram_username);
        $this->assertSame($account->id, $order->refresh()->user_id);
    }

    public function test_linking_never_merges_a_staff_account(): void
    {
        $staff = User::factory()->admin()->create();
        $staff->forceFill(['telegram_id' => 701])->save();
        $account = User::factory()->create();

        try {
            app(TelegramLinkService::class)->link($account, 701, null, true);
            $this->fail('A staff account must never be merged.');
        } catch (ValidationException) {
            $this->assertModelExists($staff);
            $this->assertNull($account->refresh()->telegram_id);
        }
    }

    // --------------------------------------------------------- email proof (web)

    public function test_a_telegram_account_is_merged_into_the_email_account_after_confirmation(): void
    {
        $placeholder = $this->placeholder(900);
        $owner = User::factory()->create(['email' => 'owner@example.test']);
        $order = $this->order($placeholder);

        $this->proveEmail($placeholder, 'owner@example.test')->assertRedirect(route('profile.email.merge'));

        // Kod isbotladi, lekin tasdiqlanmaguncha hech narsa birlashmaydi.
        $this->assertModelExists($placeholder);
        $this->assertModelExists($owner);
        $this->actingAs($placeholder)->get('/profile/email/merge')->assertOk()->assertSee(__('account.merge.submit'));

        $this->actingAs($placeholder)->post('/profile/email/merge')->assertRedirect(route('profile'));

        $this->assertModelMissing($placeholder);
        $this->assertAuthenticatedAs($owner);
        $owner->refresh();
        $this->assertSame(900, (int) $owner->telegram_id);
        $this->assertSame('owner@example.test', $owner->email);
        $this->assertNotNull($owner->email_verified_at);
        $this->assertSame($owner->id, $order->refresh()->user_id);
    }

    public function test_the_signed_in_real_account_survives_and_takes_the_proven_email(): void
    {
        $user = User::factory()->create(['email' => 'mine@example.test']);
        $owner = User::factory()->create(['email' => 'other@example.test']);
        $order = $this->order($owner);

        $this->proveEmail($user, 'other@example.test')->assertRedirect(route('profile.email.merge'));
        $this->actingAs($user)->post('/profile/email/merge')->assertRedirect(route('profile'));

        $this->assertModelMissing($owner);
        $user->refresh();
        $this->assertSame('other@example.test', $user->email);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame($user->id, $order->refresh()->user_id);
        Mail::assertSent(EmailChangedMail::class, fn (EmailChangedMail $mail): bool => $mail->hasTo('mine@example.test'));
    }

    public function test_the_merge_page_and_confirmation_need_a_proven_request(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($user)->get('/profile/email/merge')->assertRedirect(route('profile'));
        $this->actingAs($user)->post('/profile/email/merge')->assertRedirect(route('profile'));

        $this->assertModelExists($user);
        $this->assertModelExists($other);
    }

    public function test_a_pending_merge_cannot_be_confirmed_by_another_user(): void
    {
        $user = User::factory()->create(['email' => 'mine@example.test']);
        $owner = User::factory()->create(['email' => 'other@example.test']);
        $intruder = User::factory()->create();

        $this->proveEmail($user, 'other@example.test')->assertRedirect(route('profile.email.merge'));
        $this->actingAs($intruder)->post('/profile/email/merge')->assertRedirect(route('profile'));

        $this->assertModelExists($user);
        $this->assertModelExists($owner);
        $this->assertModelExists($intruder);
    }

    public function test_a_merge_confirmation_is_single_use_and_expires(): void
    {
        $user = User::factory()->create(['email' => 'mine@example.test']);
        $owner = User::factory()->create(['email' => 'other@example.test']);

        $this->proveEmail($user, 'other@example.test')->assertRedirect(route('profile.email.merge'));
        $this->travel(16)->minutes();
        $this->actingAs($user)->post('/profile/email/merge')->assertRedirect(route('profile'));

        $this->assertModelExists($user);
        $this->assertModelExists($owner);
        $this->assertSame('mine@example.test', $user->refresh()->email);
    }

    public function test_a_staff_owner_of_the_email_is_never_merged(): void
    {
        $user = User::factory()->create(['email' => 'mine@example.test']);
        $boss = User::factory()->admin()->create(['email' => 'boss@example.test']);

        $this->proveEmail($user, 'boss@example.test')
            ->assertRedirect(route('profile'))
            ->assertSessionHasErrors('email');

        $this->assertModelExists($boss);
        $this->assertSame('mine@example.test', $user->refresh()->email);
    }

    public function test_accounts_on_different_telegrams_are_not_merged(): void
    {
        $placeholder = $this->placeholder(900);
        $owner = User::factory()->create(['email' => 'owner@example.test']);
        $owner->forceFill(['telegram_id' => 901])->save();

        $this->proveEmail($placeholder, 'owner@example.test')
            ->assertRedirect(route('profile'))
            ->assertSessionHasErrors('email');

        $this->assertModelExists($placeholder);
        $this->assertModelExists($owner);
        $this->assertSame(901, (int) $owner->refresh()->telegram_id);
    }

    // ------------------------------------------------------------ email proof (Mini App)

    public function test_the_mini_app_merges_a_telegram_account_into_the_email_account(): void
    {
        $placeholder = $this->placeholder(900);
        $owner = User::factory()->create(['email' => 'owner@example.test']);

        $this->proveEmail($placeholder, 'owner@example.test', '/tma/profile')->assertRedirect(route('tma.profile.email.merge'));
        $this->actingAs($placeholder)->get('/tma/profile/email/merge')->assertOk()->assertSee('Merge');
        $this->actingAs($placeholder)->post('/tma/profile/email/merge')->assertRedirect(route('tma.profile'));

        $this->assertModelMissing($placeholder);
        $this->assertSame(900, (int) $owner->refresh()->telegram_id);
    }

    // ---------------------------------------------------------------------- bot

    private function botSay(string $text, int $from): void
    {
        app(BotKernel::class)->handle([
            'update_id' => ++$this->update,
            'message' => [
                'message_id' => 1,
                'from' => ['id' => $from, 'is_bot' => false, 'first_name' => 'Bot'],
                'chat' => ['id' => $from, 'type' => 'private'],
                'text' => $text,
            ],
        ]);
    }

    private function botPress(string $data, int $from): void
    {
        app(BotKernel::class)->handle([
            'update_id' => ++$this->update,
            'callback_query' => [
                'id' => 'cb'.$this->update,
                'from' => ['id' => $from, 'is_bot' => false, 'first_name' => 'Bot'],
                'data' => $data,
                'message' => ['message_id' => 1, 'chat' => ['id' => $from, 'type' => 'private'], 'text' => 'screen'],
            ],
        ]);
    }

    public function test_the_bot_warns_about_a_merge_and_merges_only_after_yes(): void
    {
        $holder = User::factory()->create(['email' => 'tg@example.test']);
        $holder->forceFill(['telegram_id' => 555, 'locale' => 'en'])->save();
        $order = $this->order($holder);
        $account = User::factory()->create();
        $token = app(TelegramLinkService::class)->issue($account, TelegramLinkService::LINK);

        $this->botSay('/start link_'.$token, 555);

        Http::assertSent(fn (Request $r) => str_contains((string) ($r->data()['text'] ?? ''), 'MERGED'));
        $this->assertModelExists($holder);
        $this->assertNull($account->refresh()->telegram_id);

        $this->botPress('link:y', 555);

        $this->assertModelMissing($holder);
        $this->assertSame(555, (int) $account->refresh()->telegram_id);
        $this->assertSame($account->id, $order->refresh()->user_id);
    }

    public function test_the_bot_does_not_merge_when_the_answer_is_no(): void
    {
        $holder = User::factory()->create(['email' => 'tg@example.test']);
        $holder->forceFill(['telegram_id' => 556, 'locale' => 'en'])->save();
        $account = User::factory()->create();
        $token = app(TelegramLinkService::class)->issue($account, TelegramLinkService::LINK);

        $this->botSay('/start link_'.$token, 556);
        $this->botPress('link:n', 556);

        $this->assertModelExists($holder);
        $this->assertModelExists($account);
        $this->assertSame(556, (int) $holder->refresh()->telegram_id);
        $this->assertNull($account->refresh()->telegram_id);
    }
}
