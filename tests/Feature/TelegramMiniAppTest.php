<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Mail\LoginCodeMail;
use App\Models\Comment;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TelegramMiniAppTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        // Mini App matnlari inglizcha tekshiriladi: saytning standart tili shu testlarda en.
        Settings::set(Settings::LOCALE, 'en');
        $this->user = User::factory()->create(['name' => 'Mini Buyer']);
        $this->user->forceFill(['telegram_id' => 556])->save();
    }

    public function test_home_uses_the_site_theme_and_shows_deals_only_without_filters(): void
    {
        ProductVariant::factory()
            ->for(Product::factory()->create(['name' => 'Sale Melon', 'slug' => 'sale-melon']))
            ->create(['price' => '10.00', 'discount_percentage' => 20, 'stock' => 5]);

        $this->actingAs($this->user)->get('/tma')
            ->assertOk()
            ->assertSee('css/themes.css', false)
            ->assertSee('js/prefs.js', false)
            ->assertSee('Hi, Mini Buyer')
            ->assertSee('Hot deals')
            ->assertSee('-20%');

        $this->get('/tma?q=melon')->assertOk()->assertSee('Sale Melon')->assertDontSee('Hot deals');
    }

    public function test_favorites_and_reviews_work_inside_the_mini_app(): void
    {
        $variant = ProductVariant::factory()
            ->for(Product::factory()->create(['name' => 'Kiwi', 'slug' => 'kiwi']))
            ->create(['price' => '10.00', 'discount_percentage' => null, 'stock' => 5]);
        $this->actingAs($this->user);

        $this->postJson('/wishlist/'.$variant->product_id)->assertOk()->assertJsonPath('added', true);
        $this->get('/tma/favorites')->assertOk()->assertSee('Kiwi');
        $this->post('/tma/favorites/move')->assertRedirect(route('tma.cart'));
        $this->get('/tma/favorites')->assertSee('No favorites yet.');

        $this->from('/tma/products/kiwi')->post('/tma/products/kiwi/reviews', ['rating' => 5, 'body' => 'Sweet'])
            ->assertRedirect('/tma/products/kiwi')->assertSessionHasNoErrors();
        $this->get('/tma/products/kiwi')->assertOk()->assertSee('Sweet')->assertDontSee('Send review');

        $review = Comment::query()->sole();
        $other = User::factory()->create();
        $other->forceFill(['telegram_id' => 557])->save();
        $this->actingAs($other)->delete('/tma/reviews/'.$review->id)->assertNotFound();
        $this->actingAs($this->user)->delete('/tma/reviews/'.$review->id)->assertRedirect();
        $this->assertSame(0, Comment::query()->count());
    }

    public function test_orders_can_be_repeated_and_edited(): void
    {
        $variant = ProductVariant::factory()->create(['price' => '10.00', 'discount_percentage' => null, 'stock' => 5]);
        $order = Order::query()->create([
            'user_id' => $this->user->id, 'customer_name' => 'Mini Buyer', 'status' => OrderStatus::Pending,
            'total_price' => '10.00', 'phone' => '+998901234567', 'address' => 'Old, Tashkent',
        ]);
        $order->items()->create([
            'product_variant_id' => $variant->id, 'product_name' => 'Kiwi', 'variant_name' => '1 kg',
            'price' => '10.00', 'quantity' => 1,
        ]);
        $this->actingAs($this->user);

        $this->get('/tma/orders/'.$order->id)->assertOk()->assertSee('Order again')->assertSee('Edit delivery details');
        $this->from('/tma/orders/'.$order->id)->put('/orders/'.$order->id, ['phone' => '+998 93 111 22 33'])
            ->assertRedirect('/tma/orders/'.$order->id);
        $this->assertSame('+998 93 111 22 33', $order->refresh()->phone);

        $this->post('/tma/orders/'.$order->id.'/reorder')->assertRedirect(route('tma.cart'));
        $this->getJson('/cart/summary')->assertJsonPath('cart.count', 1);
    }

    public function test_profile_settings_and_photo_are_managed_inside_the_mini_app(): void
    {
        Storage::fake('public');
        $this->actingAs($this->user);

        $this->get('/tma/profile')->assertOk()->assertSee('Appearance')->assertDontSee('Connect my account');

        $this->put('/tma/profile/telegram', ['locale' => 'ru'])->assertRedirect(route('tma.profile'));
        $this->assertSame('ru', $this->user->refresh()->locale);
        $this->assertFalse($this->user->telegram_notifications);

        $this->post('/tma/profile/avatar', ['avatar' => UploadedFile::fake()->image('me.png', 300, 300)])
            ->assertRedirect(route('tma.profile'))->assertSessionHasNoErrors();
        $this->assertNotNull($this->user->refresh()->avatar_path);
        $this->delete('/tma/profile/avatar')->assertRedirect(route('tma.profile'));
        $this->assertNull($this->user->refresh()->avatar_path);

        $this->from('/tma/profile')->put('/profile', ['name' => 'New Name', 'email' => $this->user->email])
            ->assertRedirect('/tma/profile');
        $this->assertSame('New Name', $this->user->refresh()->name);
    }

    public function test_a_telegram_account_can_join_a_website_account_with_its_password(): void
    {
        $placeholder = User::factory()->create(['email' => null]);
        $placeholder->forceFill(['telegram_id' => 900, 'has_password' => false])->save();
        $account = User::factory()->create(['email' => 'site@example.com']);
        $staff = User::factory()->admin()->create(['email' => 'boss@example.com']);
        $busy = User::factory()->create(['email' => 'busy@example.com']);
        $busy->forceFill(['telegram_id' => 901])->save();
        $this->actingAs($placeholder);

        $this->get('/tma/profile')->assertOk()->assertSee('Connect my account');
        $this->post('/tma/profile/link', ['email' => 'site@example.com', 'password' => 'wrong'])
            ->assertSessionHasErrors('link');
        $this->post('/tma/profile/link', ['email' => 'boss@example.com', 'password' => 'password'])
            ->assertSessionHasErrors('telegram');
        $this->post('/tma/profile/link', ['email' => 'busy@example.com', 'password' => 'password'])
            ->assertSessionHasErrors('link');
        $this->assertAuthenticatedAs($placeholder);
        $this->assertNull($staff->refresh()->telegram_id);

        $this->post('/tma/profile/link', ['email' => 'site@example.com', 'password' => 'password'])
            ->assertRedirect(route('tma.profile'))->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($account);
        $this->assertSame(900, (int) $account->refresh()->telegram_id);
        $this->assertNull(User::query()->find($placeholder->id));
    }

    public function test_telegram_can_be_disconnected_and_support_is_available(): void
    {
        $this->actingAs($this->user);

        $this->get('/tma/support')->assertOk()->assertSee('id="tma-support"', false);
        $this->postJson('/support/chat/messages', ['body' => 'Where is my order?'])->assertCreated();

        $this->delete('/tma/profile/telegram')->assertRedirect(route('tma.disconnected'));
        $this->assertGuest();
        $this->assertNull($this->user->refresh()->telegram_id);
        $this->get('/tma/disconnected')->assertOk()->assertSee('Telegram disconnected');
    }

    public function test_email_is_added_with_a_code_inside_the_mini_app(): void
    {
        Mail::fake();
        $this->user->forceFill(['email' => null, 'email_verified_at' => null])->save();
        $this->actingAs($this->user);

        $this->post('/tma/profile/email', ['email' => 'mini@example.test'])->assertRedirect(route('tma.profile.email.verify'));
        $this->assertNull($this->user->refresh()->email);

        $code = null;
        Mail::assertSent(LoginCodeMail::class, function (LoginCodeMail $mail) use (&$code): bool {
            $code = $mail->code;

            return true;
        });

        $this->get('/tma/profile/email/verify')->assertOk()->assertSee('mini@example.test');
        $this->post('/tma/profile/email/verify', ['code' => $code])->assertRedirect(route('tma.profile'));
        $this->assertSame('mini@example.test', $this->user->refresh()->email);
    }
}
