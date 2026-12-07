<?php

declare(strict_types=1);

namespace Tests\Feature\TelegramBot;

use App\Enums\OrderStatus;
use App\Enums\SenderType;
use App\Models\Apartment;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SupportMessage;
use App\Models\User;
use App\Services\Accounts\TelegramLinkService;
use App\Services\Telegram\Bot\BotKernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ShopFlowTest extends TestCase
{
    use RefreshDatabase;

    private int $update = 0;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['telegram.bot_token' => '123456:TEST', 'geocoding.require_pin' => false]);

        Http::preventStrayRequests();
        Http::fake([
            'api.telegram.org/*/getUpdates' => Http::response(['ok' => true, 'result' => []]),
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);

        $this->user = User::factory()->create(['name' => 'Bot Buyer']);
        $this->user->forceFill(['telegram_id' => 555, 'locale' => 'en'])->save();
    }

    /** @param  array<string, mixed>  $extra */
    private function say(string $text, array $extra = [], int $from = 555): void
    {
        app(BotKernel::class)->handle([
            'update_id' => ++$this->update,
            'message' => $extra + [
                'message_id' => 1,
                'from' => ['id' => $from, 'is_bot' => false, 'first_name' => 'Bot'],
                'chat' => ['id' => $from, 'type' => 'private'],
                'text' => $text,
            ],
        ]);
    }

    private function press(string $data, int $from = 555): void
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

    private function assertReplied(string $needle): void
    {
        Http::assertSent(fn (Request $r) => str_contains((string) ($r->data()['text'] ?? ''), $needle));
    }

    private function variant(int $stock = 5): ProductVariant
    {
        return ProductVariant::factory()
            ->for(Product::factory()->create(['name' => 'Green apple']))
            ->create(['name' => '1 kg', 'price' => '10.00', 'discount_percentage' => null, 'stock' => $stock]);
    }

    public function test_greeting_catalog_and_search(): void
    {
        $variant = $this->variant();

        $this->say('salom');
        $this->assertReplied('Bot Buyer');

        $this->say('/catalog');
        $this->assertReplied('Choose a category');

        $this->say('apple');
        $this->assertReplied('apple');

        $this->press('p:'.$variant->product_id);
        $this->assertReplied('Green apple');
    }

    public function test_cart_and_checkout_create_an_order_visible_on_the_website(): void
    {
        $variant = $this->variant();

        $this->press('add:'.$variant->id);
        $this->press('ci:'.$variant->id.':2');
        $this->assertSame(2, (int) CartItem::query()->sum('quantity'));

        $this->press('co:start');
        $this->press('co:name');
        $this->say('+998 90 123 45 67');
        $this->say('Tashkent');
        $this->say('Amir Temur 1');
        $this->say('⏭ Skip');
        $this->press('co:method:express');
        $this->press('co:pay:cod');
        $this->press('co:skip');
        $this->press('co:place');
        $this->press('co:place');

        $order = Order::query()->sole();
        $this->assertSame($this->user->id, $order->user_id);
        $this->assertSame('Tashkent', $order->delivery_city);
        $this->assertSame(3, (int) $variant->refresh()->stock);
        $this->assertSame(0, CartItem::query()->count());
        $this->assertReplied($order->number);

        $this->actingAs($this->user)->get(route('orders.show', $order))->assertOk()->assertSee($order->number);
    }

    public function test_orders_can_be_edited_cancelled_and_repeated(): void
    {
        $variant = $this->variant();
        $order = Order::query()->create([
            'user_id' => $this->user->id, 'customer_name' => 'Bot Buyer', 'status' => OrderStatus::Pending,
            'total_price' => '10.00', 'phone' => '+998901234567', 'address' => 'Old, Tashkent',
        ]);
        $order->items()->create([
            'product_variant_id' => $variant->id, 'product_name' => 'Green apple', 'variant_name' => '1 kg',
            'price' => '10.00', 'quantity' => 1,
        ]);

        $this->press('oe:'.$order->id.':address');
        $this->say('Samarkand, Registan 1');
        $this->assertSame('Samarkand', $order->refresh()->delivery_city);

        $this->press('ocy:'.$order->id);
        $this->assertSame(OrderStatus::Cancelled, $order->refresh()->status);

        $this->press('or:'.$order->id);
        $this->assertSame(1, CartItem::query()->count());
    }

    public function test_other_peoples_orders_stay_hidden(): void
    {
        $order = Order::query()->create([
            'user_id' => User::factory()->create()->id, 'customer_name' => 'Someone', 'status' => OrderStatus::Pending,
            'total_price' => '10.00', 'phone' => '+998901234567', 'address' => 'Secret street',
        ]);

        $this->press('o:'.$order->id);
        $this->press('ocy:'.$order->id);

        $this->assertSame(OrderStatus::Pending, $order->refresh()->status);
        Http::assertNotSent(fn (Request $r) => str_contains((string) ($r->data()['text'] ?? ''), 'Secret street'));
    }

    public function test_profile_settings_and_support(): void
    {
        $this->press('pe:phone');
        $this->say('+998 93 000 11 22');
        $this->assertSame('+998 93 000 11 22', $this->user->refresh()->phone);

        $this->press('pd:phone');
        $this->assertNull($this->user->refresh()->phone);

        $this->press('notif');
        $this->assertFalse($this->user->refresh()->telegram_notifications);

        $this->press('lang:ru');
        $this->assertSame('ru', $this->user->refresh()->locale);

        $this->press('support');
        $this->say('Where is my parcel?');
        $this->assertSame(1, SupportMessage::query()->where('sender_type', SenderType::Customer->value)->count());
    }

    public function test_deep_link_connects_the_website_account_after_confirmation(): void
    {
        $account = User::factory()->create();
        $token = app(TelegramLinkService::class)->issue($account, TelegramLinkService::LINK);

        $this->say('/start link_'.$token, [], 999);
        $this->assertNull($account->refresh()->telegram_id);

        $this->press('link:y', 999);

        $this->assertSame(999, (int) $account->refresh()->telegram_id);
        $this->assertSame(1, User::query()->where('telegram_id', 999)->count());
    }

    public function test_mini_app_buttons_point_to_existing_pages(): void
    {
        config(['telegram.webapp_url' => 'https://shop.example.test/tma']);

        $this->press('prof');
        $this->press('set');

        $sent = fn (Request $r): string => stripslashes((string) json_encode($r->data()));
        Http::assertSent(fn (Request $r) => str_contains($sent($r), 'https://shop.example.test/tma/profile'));
        Http::assertNotSent(fn (Request $r) => str_contains($sent($r), '/tma/settings'));
    }

    public function test_bot_commands_and_polling(): void
    {
        $this->artisan('telegram:bot', ['action' => 'commands'])->assertSuccessful();
        $this->artisan('telegram:bot', ['action' => 'poll', '--once' => true])->assertSuccessful();

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/setMyDescription'));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/getUpdates'));
    }

    public function test_customer_picks_a_point_and_the_catalog_shows_only_its_products(): void
    {
        $here = Apartment::factory()->create(['name' => 'Chilonzor', 'lat' => 41.27, 'lng' => 69.20]);
        $there = Apartment::factory()->create(['name' => 'Yunusobod', 'lat' => 41.36, 'lng' => 69.29]);
        $variant = $this->variant();
        $variant->product->apartments()->attach($there->id, ['stock' => 5]);

        $this->say('/punkt');
        $this->assertReplied('Which point');

        $this->press('ap:'.$here->id);
        $this->assertSame($here->id, $this->user->refresh()->apartment_id);

        $this->say('/catalog');
        $this->press('c:a:1');
        Http::assertNotSent(fn (Request $r) => str_contains(json_encode($r->data()), 'Green apple'));

        $this->press('ap:'.$there->id);
        $this->press('c:a:1');
        Http::assertSent(fn (Request $r) => str_contains(json_encode($r->data()), 'Green apple'));

        $this->press('ap:auto');
        $this->assertNull($this->user->refresh()->apartment_id);
    }
}
