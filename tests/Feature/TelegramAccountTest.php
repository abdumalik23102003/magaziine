<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\SenderType;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\TelegramToken;
use App\Models\User;
use App\Models\WishlistItem;
use App\Services\Accounts\TelegramLinkService;
use App\Services\Catalog\CommentService;
use App\Services\Helpdesk\SupportChatService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TelegramAccountTest extends TestCase
{
    use RefreshDatabase;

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

    private function linked(int $telegramId = 700, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->forceFill(['telegram_id' => $telegramId, 'locale' => 'en'])->save();

        return $user;
    }

    private function order(User $user, array $attributes = []): Order
    {
        return Order::query()->create($attributes + [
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

    private function assertSentTo(int $chatId, string $needle): void
    {
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/sendMessage')
            && $request['chat_id'] === $chatId
            && str_contains($request['text'], $needle));
    }

    public function test_link_token_is_single_use_and_expires(): void
    {
        $links = app(TelegramLinkService::class);
        $user = User::factory()->create();

        $token = $links->issue($user, TelegramLinkService::LINK);

        $this->assertDatabaseMissing('telegram_tokens', ['token_hash' => $token]);
        $this->assertNull($links->consume($token, TelegramLinkService::LOGIN));
        $this->assertTrue($user->is($links->consume($token, TelegramLinkService::LINK)));
        $this->assertNull($links->consume($token, TelegramLinkService::LINK));

        $second = $links->issue($user, TelegramLinkService::LINK);
        $this->travel(11)->minutes();
        $this->assertNull($links->consume($second, TelegramLinkService::LINK));
    }

    public function test_linking_moves_everything_from_the_telegram_account(): void
    {
        $account = User::factory()->create(['phone' => null]);
        $temp = $this->placeholder(900);
        $temp->update(['phone' => '+998900000000']);
        $variant = ProductVariant::factory()->create(['stock' => 20]);
        $product = Product::factory()->create();

        $temp->carts()->create()->items()->create(['product_variant_id' => $variant->id, 'quantity' => 2]);
        $account->carts()->create()->items()->create(['product_variant_id' => $variant->id, 'quantity' => 1]);
        WishlistItem::query()->create(['user_id' => $temp->id, 'product_id' => $product->id]);
        $order = $this->order($temp);
        app(CommentService::class)->add($account, $product, 'Good', 5);
        app(CommentService::class)->add($temp, $product, 'Bad', 1);
        $chat = app(SupportChatService::class);
        $conversation = $chat->openOrCreate($temp, null);
        $chat->send($conversation, 'Hello', SenderType::Customer, $temp->id);

        app(TelegramLinkService::class)->link($account, 900, 'person');

        $this->assertModelMissing($temp);
        $account->refresh();
        $this->assertSame(900, (int) $account->telegram_id);
        $this->assertSame('person', $account->telegram_username);
        $this->assertSame('+998900000000', $account->phone);
        $this->assertSame(1, $account->carts()->count());
        $this->assertSame(3, (int) $account->carts()->firstOrFail()->items()->firstOrFail()->quantity);
        $this->assertDatabaseHas('wishlist_items', ['user_id' => $account->id, 'product_id' => $product->id]);
        $this->assertSame($account->id, $order->refresh()->user_id);
        $this->assertSame(2, $product->comments()->where('user_id', $account->id)->count());
        $this->assertSame(1, $product->refresh()->rating_count);
        $this->assertSame($account->id, $conversation->refresh()->user_id);
    }

    public function test_a_real_account_is_never_removed_by_linking(): void
    {
        $owner = $this->linked(700);
        $other = User::factory()->create();

        try {
            app(TelegramLinkService::class)->link($other, 700);
            $this->fail('Linking must be refused.');
        } catch (ValidationException) {
            $this->assertModelExists($owner);
            $this->assertNull($other->refresh()->telegram_id);
        }
    }

    public function test_settings_offers_a_connect_link(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/settings')->assertOk()->assertSee(__('account.telegram.connect'));

        $this->post('/settings/telegram')->assertRedirect(route('settings').'#telegram')
            ->assertSessionHas('telegram_link', fn (string $link) => str_starts_with($link, 'https://t.me/foodmart_test_bot?start=link_'));

        $this->assertSame(1, TelegramToken::query()->where('user_id', $user->id)->count());
        $this->get('/settings')->assertSee(__('account.telegram.open'));
    }

    public function test_connect_reports_a_missing_bot(): void
    {
        config(['telegram.bot_token' => null]);

        $this->actingAs(User::factory()->create())->from('/settings')->post('/settings/telegram')
            ->assertSessionHasErrors('telegram');
    }

    public function test_language_notifications_and_disconnect_settings(): void
    {
        $user = $this->linked();

        $this->actingAs($user)->put('/settings/telegram', ['locale' => 'ru'])->assertRedirect();
        $this->assertSame('ru', $user->refresh()->locale);
        $this->assertFalse($user->telegram_notifications);

        $this->put('/settings/telegram', ['locale' => 'de'])->assertSessionHasErrors('locale');

        $this->delete('/settings/telegram')->assertRedirect();
        $this->assertNull($user->refresh()->telegram_id);

        $temp = $this->placeholder(901);
        $this->actingAs($temp)->delete('/settings/telegram')->assertSessionHasErrors('telegram');
        $this->assertSame(901, (int) $temp->refresh()->telegram_id);
    }

    public function test_login_link_needs_a_button_press_and_works_once(): void
    {
        $user = $this->linked();
        $token = app(TelegramLinkService::class)->issue($user, TelegramLinkService::LOGIN);

        $this->get("/telegram/login/{$token}")->assertOk()->assertSee(Str::before(__('account.telegram.continue_as'), ':name'));
        $this->get("/telegram/login/{$token}")->assertOk()->assertSee(Str::before(__('account.telegram.continue_as'), ':name'));
        $this->assertGuest();

        $this->post("/telegram/login/{$token}")->assertRedirect(route('profile'));
        $this->assertAuthenticatedAs($user);

        $this->post('/logout');
        $this->post("/telegram/login/{$token}")->assertRedirect(route('telegram.login', $token));
        $this->assertGuest();
        $this->get("/telegram/login/{$token}")->assertSee(__('account.telegram.expired'));
    }

    public function test_staff_accounts_never_use_telegram_sign_in(): void
    {
        $admin = User::factory()->admin()->create();
        $links = app(TelegramLinkService::class);

        $this->actingAs($admin)->get('/settings')->assertOk()->assertDontSee('Connect Telegram');
        $this->post('/settings/telegram')->assertSessionHasErrors('telegram');
        $this->post('/logout');

        try {
            $links->link($admin, 555);
            $this->fail('Staff accounts must not be linked.');
        } catch (ValidationException) {
            $this->assertNull($admin->refresh()->telegram_id);
        }

        $token = $links->issue($admin, TelegramLinkService::LOGIN);
        $this->post("/telegram/login/{$token}");
        $this->assertGuest();
    }

    public function test_orders_are_announced_in_telegram(): void
    {
        $user = $this->linked(700);
        $variant = ProductVariant::factory()->create(['stock' => 5, 'discount_percentage' => null]);

        $this->actingAs($user)->postJson('/cart/items', ['variant_id' => $variant->id])->assertOk();
        $this->post('/checkout', [
            'name' => 'Ali', 'phone' => '+998901234567', 'city' => 'Tashkent', 'address' => 'Navoi 1',
            'delivery_method' => 'express', 'payment_method' => 'cod',
        ])->assertRedirect();

        $order = Order::query()->firstOrFail();
        $this->assertSentTo(700, "Order {$order->number} received");

        $order->update(['status' => OrderStatus::Shipped]);
        $this->assertSentTo(700, 'is on the way');

        $order->cancel();
        $this->assertSentTo(700, 'was cancelled');
    }

    public function test_notifications_can_be_switched_off(): void
    {
        $user = $this->linked();
        $user->forceFill(['telegram_notifications' => false])->save();

        $this->order($user)->update(['status' => OrderStatus::Processing]);

        Http::assertNothingSent();
    }

    public function test_operator_replies_reach_telegram(): void
    {
        $user = $this->linked(700);
        $chat = app(SupportChatService::class);
        $conversation = $chat->openOrCreate($user, null);

        $chat->send($conversation, 'Question', SenderType::Customer, $user->id);
        Http::assertNothingSent();

        $chat->send($conversation, 'The courier is <near>', SenderType::Operator);
        $this->assertSentTo(700, 'The courier is &lt;near&gt;');
    }

    public function test_telegram_account_can_add_email_and_password_later(): void
    {
        $user = $this->placeholder();

        $this->actingAs($user)->get('/profile')->assertOk()->assertSee(__('account.profile.set_password'))->assertSee(__('account.profile.no_email'));
        $this->put('/profile', ['name' => 'New', 'email' => 'typed@example.test'])->assertSessionHasNoErrors();
        $this->assertTrue($user->refresh()->isTelegramPlaceholder());
        $user->forceFill(['email' => 'real@example.test', 'email_verified_at' => now()])->save();
        $this->put('/profile/password', ['password' => 'a-new-password', 'password_confirmation' => 'a-new-password'])
            ->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertTrue($user->has_password);
        $this->assertSame('real@example.test', $user->email);
        $this->assertTrue(Hash::check('a-new-password', $user->password));
    }

    public function test_pending_orders_can_be_edited_by_their_owner(): void
    {
        $user = User::factory()->create();
        $order = $this->order($user);

        $this->actingAs($user)->put("/orders/{$order->id}", [
            'phone' => '+998 90 999 99 99', 'city' => 'Tashkent', 'address' => 'Old street', 'note' => 'Ring twice',
        ])->assertSessionHasNoErrors();

        $order->refresh();
        $this->assertSame('Ring twice', $order->note);
        $this->assertNotNull($order->delivery_lat);

        $this->put("/orders/{$order->id}", ['city' => 'Samarkand', 'address' => 'Registan 1'])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame('Registan 1, Samarkand', $order->address);
        $this->assertNull($order->delivery_lat);

        $this->actingAs(User::factory()->create())->put("/orders/{$order->id}", ['note' => 'x'])->assertNotFound();

        $order->update(['status' => OrderStatus::Shipped]);
        $this->actingAs($user)->put("/orders/{$order->id}", ['note' => 'late'])->assertSessionHasErrors('order');
        $this->assertSame('Ring twice', $order->refresh()->note);
    }
}
