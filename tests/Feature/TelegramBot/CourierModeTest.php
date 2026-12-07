<?php

declare(strict_types=1);

namespace Tests\Feature\TelegramBot;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Services\Couriers\CourierService;
use App\Services\Telegram\Bot\BotKernel;
use App\Services\Telegram\CourierOrderNotifier;
use App\Support\BotMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Botda rollar (FAZA B): kuryer menyusi, rejim almashtirish, sinxron, Mini App tugmalari. */
class CourierModeTest extends TestCase
{
    use RefreshDatabase;

    private int $update = 0;

    private Courier $courier;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['telegram.bot_token' => '123456:TEST', 'telegram.public_url' => 'https://shop.example.com']);

        Http::preventStrayRequests();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);

        $this->courier = Courier::factory()->create();
        $this->user = $this->courier->user;
        $this->user->forceFill(['telegram_id' => 777, 'locale' => 'en'])->save();
    }

    private function say(string $text, int $from = 777): void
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

    private function press(string $data, int $from = 777): void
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

    private function t(string $key): string
    {
        return (string) __('bot.'.$key, [], 'en');
    }

    private function assertReplied(string $needle): void
    {
        Http::assertSent(fn (Request $r) => str_contains((string) ($r->data()['text'] ?? ''), $needle));
    }

    private function assertKeyboardHas(string $needle): void
    {
        Http::assertSent(fn (Request $r) => str_contains(
            json_encode($r->data()['reply_markup'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '',
            $needle,
        ));
    }

    private function mode(): string
    {
        return BotMode::for($this->user->fresh());
    }

    public function test_a_courier_sees_the_courier_menu_by_default(): void
    {
        $this->say('/start');

        $this->assertKeyboardHas($this->t('menu.courier_shift'));
        $this->assertKeyboardHas('https://shop.example.com/courier');
    }

    public function test_courier_command_switches_to_courier_mode_and_a_non_courier_is_refused(): void
    {
        BotMode::set($this->user, BotMode::CUSTOMER);

        $this->say('/courier');

        $this->assertSame(BotMode::COURIER, $this->mode());
        $this->assertKeyboardHas($this->t('menu.courier_app'));

        $plain = User::factory()->create();
        $plain->forceFill(['telegram_id' => 888, 'locale' => 'en'])->save();

        $this->say('/courier', 888);

        $this->assertReplied($this->t('courier.not_courier'));
        $this->assertNull($plain->fresh()->bot_mode);
    }

    public function test_customer_mode_keeps_the_shop_and_offers_a_way_back(): void
    {
        $this->say('/customer');

        $this->assertSame(BotMode::CUSTOMER, $this->mode());
        $this->assertKeyboardHas($this->t('menu.catalog'));
        $this->assertKeyboardHas($this->t('menu.to_courier'));

        $this->say($this->t('menu.to_courier'));

        $this->assertSame(BotMode::COURIER, $this->mode());
        $this->assertKeyboardHas($this->t('menu.courier_shift'));
    }

    public function test_shift_buttons_work_from_the_bot(): void
    {
        $this->press('cs:start');
        $this->assertTrue((bool) $this->courier->fresh()->on_shift);

        $this->press('cs:pause');
        $this->assertTrue((bool) $this->courier->fresh()->on_pause);

        $this->press('cs:resume');
        $this->assertFalse((bool) $this->courier->fresh()->on_pause);

        $this->press('cs:endy');
        $this->assertFalse((bool) $this->courier->fresh()->on_shift);
    }

    public function test_a_blocked_courier_gets_the_customer_menu_and_the_chat_is_reset(): void
    {
        app(CourierService::class)->block($this->courier);

        $this->assertSame(BotMode::CUSTOMER, $this->mode());
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'deleteMyCommands') && ($r->data()['scope']['chat_id'] ?? null) === 777);

        $this->say('/start');

        $this->assertKeyboardHas($this->t('menu.catalog'));
    }

    public function test_adding_a_courier_syncs_commands_and_the_menu_button(): void
    {
        $plain = User::factory()->create();
        $plain->forceFill(['telegram_id' => 778, 'locale' => 'en'])->save();

        app(CourierService::class)->add($plain, '+998901234567');

        $this->assertSame(BotMode::COURIER, BotMode::for($plain->fresh()));

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'setChatMenuButton')
            && ($r->data()['chat_id'] ?? null) === 778
            && ($r->data()['menu_button']['web_app']['url'] ?? null) === 'https://shop.example.com/courier');

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'setMyCommands')
            && collect($r->data()['commands'] ?? [])->pluck('command')->contains('courier'));
    }

    public function test_order_messages_carry_the_courier_app_button(): void
    {
        $notifier = app(CourierOrderNotifier::class);
        $order = Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => OrderStatus::Assigned,
            'total_price' => '12.00',
            'cash_due' => '12.00',
            'courier_id' => $this->courier->id,
        ]);

        $notifier->assigned($order, $this->courier);

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'sendMessage')
            && ($r->data()['reply_markup']['inline_keyboard'][0][0]['web_app']['url'] ?? null) === 'https://shop.example.com/courier/orders/'.$order->id);
    }

    public function test_staff_accounts_are_still_refused(): void
    {
        $staff = User::factory()->admin()->create();
        $staff->forceFill(['telegram_id' => 999])->save();

        $this->say('/start', 999);

        $this->assertReplied((string) __('bot.staff', [], (string) config('telegram.default_locale')));
    }

    public function test_the_mini_apps_switch_the_mode(): void
    {
        $this->actingAs($this->user)->post(route('courier.mode'))->assertRedirect(route('tma.home'));
        $this->assertSame(BotMode::CUSTOMER, $this->mode());

        $this->actingAs($this->user->fresh())->post(route('tma.mode'))->assertRedirect(route('courier.home'));
        $this->assertSame(BotMode::COURIER, $this->mode());

        $plain = User::factory()->create();
        $plain->forceFill(['telegram_id' => 779])->save();

        $this->actingAs($plain)->post(route('tma.mode'))->assertForbidden();
    }
}
