#!/usr/bin/env bash
# FAZA B / B3 + B4 + B5: chat sinxroni, kuryer hayot sikli, xabar tugmalari, Mini App rejim endpointlari, testlar.
# Loyiha ildizida ishga tushiring. Qayta ishga tushirsa ham xavfsiz.
set -euo pipefail
test -f artisan || { echo "artisan topilmadi: loyiha ildizida ishga tushiring"; exit 1; }
test -f app/Services/Telegram/Bot/CourierScreen.php || { echo "Avval B2 ni bajaring (f-b2-courier-screen.sh)"; exit 1; }

BK="storage/app/script-backups/$(date +%Y%m%d-%H%M%S)"
mkdir -p "$BK" app/Observers app/Http/Controllers/Courier app/Http/Controllers/Tma docs
backup() { if [ -f "$1" ]; then mkdir -p "$BK/$(dirname "$1")"; cp "$1" "$BK/$1"; fi; }
need() { grep -qF -- "$2" "$1" || { echo "XATO: $1 da '$2' topilmadi (zaxira: $BK)"; exit 1; }; }

# ---------------------------------------------------------------- B3
# 1) BotChatSync: chatga xos buyruqlar va menyu tugmasi
cat > app/Services/Telegram/BotChatSync.php <<'PHP'
<?php

namespace App\Services\Telegram;

use App\Models\User;
use App\Support\BotMode;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Foydalanuvchining shaxsiy chati uchun rejimga mos buyruqlar ro'yxati va pastdagi menyu tugmasi.
 * Kuryer: kuryer buyruqlari va tugma kuryer ilovasiga olib boradi. Boshqalar: umumiy ro'yxat va do'kon ilovasi.
 * Xato bo'lsa jarayon to'xtamaydi (faqat log).
 */
class BotChatSync
{
    /** Umumiy buyruqlar (TelegramBotCommand::COMMANDS bilan bir xil). */
    private const BASE_COMMANDS = ['start', 'catalog', 'search', 'cart', 'favorites', 'orders', 'profile', 'settings', 'support', 'website', 'help', 'cancel'];

    public function __construct(
        private BotApi $api,
        private TelegramUrls $urls,
        private TelegramNotifier $notifier,
    ) {}

    public function apply(User $user): void
    {
        if ($user->telegram_id === null || ! $this->api->canSend()) {
            return;
        }

        $chat = (int) $user->telegram_id;
        $locale = $this->notifier->locale($user);
        $isCourier = $user->isCourier();
        $courierMode = BotMode::for($user) === BotMode::COURIER;

        $this->safely(fn () => $this->commands($chat, $locale, $isCourier));
        $this->safely(fn () => $this->menuButton($chat, $locale, $courierMode));
    }

    private function commands(int $chat, string $locale, bool $isCourier): void
    {
        $scope = ['type' => 'chat', 'chat_id' => $chat];

        if (! $isCourier) {
            // Chatga xos ro'yxat olib tashlanadi: umumiy ro'yxat (kuryer buyruqlarisiz) ko'rinadi.
            $this->api->call('deleteMyCommands', ['scope' => $scope]);

            return;
        }

        $keys = array_merge(['start', 'courier', 'customer', 'mode'], array_slice(self::BASE_COMMANDS, 1));

        $this->api->call('setMyCommands', [
            'commands' => array_map(fn (string $key): array => [
                'command' => $key,
                'description' => (string) __('bot.commands.'.$key, [], $locale),
            ], $keys),
            'scope' => $scope,
        ]);
    }

    private function menuButton(int $chat, string $locale, bool $courierMode): void
    {
        $url = $courierMode ? $this->urls->courierApp() : $this->urls->app();

        // Telegram web_app tugmasi faqat HTTPS manzilni qabul qiladi (lokalda ngrok kerak).
        if (! $this->urls->isPublic($url)) {
            return;
        }

        $this->api->call('setChatMenuButton', [
            'chat_id' => $chat,
            'menu_button' => [
                'type' => 'web_app',
                'text' => $courierMode ? (string) __('bot.menu.courier_button', [], $locale) : (string) config('telegram.menu_button_text'),
                'web_app' => ['url' => $url],
            ],
        ]);
    }

    private function safely(callable $callback): void
    {
        try {
            $callback();
        } catch (Throwable $e) {
            Log::warning('Bot chat sync failed: '.$e::class);
        }
    }
}
PHP

# 2) Kuryer hayot sikli observeri: yaratildi/tiklandi/blokdan chiqdi -> kuryer rejimi; blok/olib tashlash -> mijoz menyusi
cat > app/Observers/CourierBotObserver.php <<'PHP'
<?php

namespace App\Observers;

use App\Models\Courier;
use App\Models\User;
use App\Services\Telegram\BotChatSync;
use App\Support\BotMode;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Kuryer qayerdan qo'shilsa, bloklansa yoki olib tashlansa ham (panel, QA, taklif, bot) botdagi menyu mos o'zgaradi. */
class CourierBotObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(private BotChatSync $sync) {}

    public function created(Courier $courier): void
    {
        $this->refresh($courier, BotMode::COURIER);
    }

    public function restored(Courier $courier): void
    {
        $this->refresh($courier, BotMode::COURIER);
    }

    public function updated(Courier $courier): void
    {
        if ($courier->wasChanged('status')) {
            $this->refresh($courier, $courier->isActive() ? BotMode::COURIER : null);
        }
    }

    public function deleted(Courier $courier): void
    {
        $this->refresh($courier, null);
    }

    private function refresh(Courier $courier, ?string $mode): void
    {
        try {
            // Observer va audit ishga tushmasligi uchun to'g'ridan-to'g'ri so'rov.
            User::query()->whereKey($courier->user_id)->update(['bot_mode' => $mode]);

            $user = User::query()->find($courier->user_id);

            if ($user !== null) {
                $this->sync->apply($user);
            }
        } catch (Throwable $e) {
            Log::warning('Courier bot sync failed: '.$e::class);
        }
    }
}
PHP

P=app/Providers/AppServiceProvider.php
if ! grep -q 'CourierBotObserver' "$P"; then
  backup "$P"
  perl -0pi -e 's/(        Order::observe\(OrderLiveObserver::class\);\n)/$1        \\App\\Models\\Courier::observe(\\App\\Observers\\CourierBotObserver::class);\n/' "$P"
fi
need "$P" 'CourierBotObserver'

# 3) Kuryer menyu tugmasi matni (uz, ru, en)
patch_btn() {
  local f="lang/$1/bot.php"
  test -f "$f" || { echo "$f topilmadi"; exit 1; }
  if grep -q "'courier_button'" "$f"; then return 0; fi
  backup "$f"
  export BTN="        'courier_button' => '$2',"
  perl -0pi -e 's/(\n    \x27menu\x27 => \[\n(?:        [^\n]*\n)*?)(    \],\n)/$1$ENV{BTN}\n$2/' "$f"
  need "$f" "'courier_button'"
}
patch_btn uz 'Kuryer'
patch_btn ru 'Курьер'
patch_btn en 'Courier'

# 4) CourierScreen: rejim almashganda va kuryer paneli ochilganda sinxron
S=app/Services/Telegram/Bot/CourierScreen.php
if ! grep -q 'BotChatSync' "$S"; then
  backup "$S"
  perl -0pi -e '
    s/(use App\\Services\\CourierShiftService;\n)/$1use App\\Services\\Telegram\\BotChatSync;\n/;
    s/public function __construct\(private CourierShiftService \$shifts\) \{\}/public function __construct(private CourierShiftService \$shifts, private BotChatSync \$sync) {}/;
    s/(        \$c->send\(\$greeting\."\\n\\n"\.\$c->t\(\x27help_courier\x27\), \$c->mainKeyboard\(\)\);\n)/$1        \$this->sync->apply(\$c->user);\n/;
    s/(        \$result = BotMode::set\(\$c->user, \$mode\);\n)/$1\n        if (\$c->user->isCourier()) {\n            \$this->sync->apply(\$c->user);\n        }\n\n/;
  ' "$S"
fi
need "$S" 'private BotChatSync $sync'
need "$S" '$this->sync->apply($c->user);'

# 5) CourierJoinScreen: qo'shilgach foydalanuvchi qayta o'qiladi (kuryer menyusi darhol chiqadi)
J=app/Services/Telegram/Bot/CourierJoinScreen.php
if ! grep -q 'user->refresh()' "$J"; then
  backup "$J"
  perl -0pi -e 's/(        \$c->clearState\(\);\n)(        \$c->send\(\$c->t\(\x27courier\.joined\x27)/$1        \$c->user->refresh();\n$2/' "$J"
fi
need "$J" '$c->user->refresh();'

# 6) CourierOrderNotifier: xabarlarda kuryer ilovasiga web_app tugmasi
N=app/Services/Telegram/CourierOrderNotifier.php
if ! grep -q 'appButton' "$N"; then
  backup "$N"
  cat > "$N" <<'PHP'
<?php

namespace App\Services\Telegram;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Support\CourierText;
use Illuminate\Support\Facades\Cache;

/** Kuryerga botdan xabar: biriktirilgan buyurtma o'zgardi. Xabarlarda kuryer ilovasini ochadigan tugma bor (HTTPS bo'lsa). */
class CourierOrderNotifier
{
    /** Kuryer qo'lida bo'lgan holatlar. */
    private const ACTIVE = [OrderStatus::Assigned, OrderStatus::OnTheWay, OrderStatus::Arrived];

    public function __construct(private BotApi $api, private TelegramNotifier $notifier, private TelegramUrls $urls) {}

    public function assigned(Order $order, Courier $courier): void
    {
        $this->tell($courier, 'notify.courier_assigned', $order, 'orders/'.$order->id);
    }

    public function removed(Order $order, Courier $courier): void
    {
        $this->tell($courier, 'notify.courier_unassigned', $order);
    }

    private function tell(Courier $courier, string $key, Order $order, ?string $path = null): void
    {
        $user = $courier->user()->first();

        if ($user === null || $user->telegram_id === null) {
            return;
        }

        $locale = $this->notifier->locale($user);

        $this->api->sendMessage((int) $user->telegram_id, (string) __($key, [
            'number' => $order->number,
            'address' => e((string) $order->address),
            'total' => CourierText::money($order->cash_due),
        ], $locale), $this->appButton($path, $locale));
    }

    public function orderChanged(Order $order): void
    {
        if ($order->courier_id === null || ! in_array($order->status, self::ACTIVE, true)) {
            return;
        }

        $user = $order->courier()->with('user')->first()?->user;

        // Operatsion xabar: mijozning "xabarnomalar" sozlamasiga bog'liq emas.
        if ($user === null || $user->telegram_id === null) {
            return;
        }

        // Bitta tahrir bir nechta jurnal qatori yozishi mumkin: xabar bitta ketsin.
        if (! Cache::add('courier-order-changed:'.$order->id, true, now()->addSeconds(5))) {
            return;
        }

        $order->refresh();
        $locale = $this->notifier->locale($user);

        $this->api->sendMessage((int) $user->telegram_id, (string) __('notify.courier_order_changed', [
            'number' => $order->number,
            'total' => CourierText::money($order->cash_due),
        ], $locale), $this->appButton('orders/'.$order->id, $locale));
    }

    /** Yangi tayyor buyurtma: smenadagi (pauzada emas) barcha faol kuryerlarga xabar. */
    public function orderAvailable(Order $order): void
    {
        if ($order->status !== OrderStatus::Ready || $order->courier_id !== null) {
            return;
        }

        $couriers = Courier::query()
            ->where('status', \App\Enums\CourierStatus::Active->value)
            ->where('on_shift', true)
            ->where('on_pause', false)
            ->with('user')
            ->get();

        foreach ($couriers as $courier) {
            $user = $courier->user;
            if ($user === null || $user->telegram_id === null) {
                continue;
            }

            $locale = $this->notifier->locale($user);

            $this->api->sendMessage((int) $user->telegram_id, (string) __('notify.courier_order_available', [
                'number' => $order->number,
                'total' => CourierText::money($order->cash_due),
                'address' => e((string) $order->address),
            ], $locale), $this->appButton('open', $locale));
        }
    }

    /** Kuryer qo'lidagi buyurtma bekor qilindi. */
    public function orderCancelled(Order $order): void
    {
        if ($order->courier_id === null) {
            return;
        }

        $user = $order->courier()->with('user')->first()?->user;
        if ($user === null || $user->telegram_id === null) {
            return;
        }

        $this->api->sendMessage((int) $user->telegram_id, (string) __('notify.courier_order_cancelled', [
            'number' => $order->number,
        ], $this->notifier->locale($user)));
    }

    /**
     * Kuryer ilovasining sahifasini ochadigan tugma. HTTPS bo'lmasa (lokal) tugmasiz yuboriladi.
     *
     * @return array<string, mixed>
     */
    private function appButton(?string $path, string $locale): array
    {
        if ($path === null) {
            return [];
        }

        $url = $this->urls->courierApp($path);

        if (! $this->urls->isPublic($url)) {
            return [];
        }

        return ['inline_keyboard' => [[[
            'text' => (string) __('bot.menu.courier_app', [], $locale),
            'web_app' => ['url' => $url],
        ]]]];
    }
}
PHP
fi
need "$N" 'private TelegramUrls $urls'

# ---------------------------------------------------------------- B4
cat > app/Http/Controllers/Courier/ModeController.php <<'PHP'
<?php

namespace App\Http\Controllers\Courier;

use App\Http\Controllers\Controller;
use App\Services\Telegram\BotChatSync;
use App\Support\BotMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Kuryer ilovasidan mijoz rejimiga o'tish (bot menyusi va menyu tugmasi ham mos o'zgaradi). */
class ModeController extends Controller
{
    public function update(Request $request, BotChatSync $sync): RedirectResponse
    {
        $user = $request->user();

        BotMode::set($user, BotMode::CUSTOMER);
        $sync->apply($user->refresh());

        return redirect()->route('tma.home')->with('status', __('bot.courier.mode_customer'));
    }
}
PHP

cat > app/Http/Controllers/Tma/ModeController.php <<'PHP'
<?php

namespace App\Http\Controllers\Tma;

use App\Http\Controllers\Controller;
use App\Services\Telegram\BotChatSync;
use App\Support\BotMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Mijoz ilovasidan kuryer rejimiga qaytish (faqat faol kuryerga). */
class ModeController extends Controller
{
    public function update(Request $request, BotChatSync $sync): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user->isCourier(), 403);

        BotMode::set($user, BotMode::COURIER);
        $sync->apply($user->refresh());

        return redirect()->route('courier.home')->with('status', __('bot.courier.mode_courier'));
    }
}
PHP

R=routes/courier.php
if ! grep -q 'ModeController' "$R"; then
  backup "$R"
  perl -0pi -e 's/(    \/\/ \[courier-routes\])/    Route::post(\x27mode\x27, [\\App\\Http\\Controllers\\Courier\\ModeController::class, \x27update\x27])->name(\x27mode\x27);\n\n$1/' "$R"
fi
need "$R" 'ModeController'

T=routes/tma.php
if ! grep -q 'ModeController' "$T"; then
  backup "$T"
  perl -0pi -e 's/(        Route::view\(\x27support\x27, \x27tma\.support\x27\)->name\(\x27support\x27\);\n)/$1        Route::post(\x27mode\x27, [\\App\\Http\\Controllers\\Tma\\ModeController::class, \x27update\x27])->name(\x27mode\x27);\n/' "$T"
fi
need "$T" 'ModeController'

V=resources/views/courier/account.blade.php
if ! grep -q "route('courier.mode')" "$V"; then
  backup "$V"
  export FORM=$(cat <<'EOT'

<form method="POST" action="{{ route('courier.mode') }}" data-once style="margin-top: 1.25rem">
    @csrf
    <button type="submit" class="btn btn-soft btn-block">{{ __('bot.menu.to_customer') }}</button>
</form>
EOT
)
  perl -0pi -e 's/(\@endsection[ \t]*\n*)\z/$ENV{FORM}\n$1/' "$V"
fi
need "$V" "route('courier.mode')"

V2=resources/views/tma/profile.blade.php
if ! grep -q "route('tma.mode')" "$V2"; then
  backup "$V2"
  export FORM2=$(cat <<'EOT'
@if ($user->isCourier())
<form method="POST" action="{{ route('tma.mode') }}" data-once>
    @csrf
    <button type="submit" class="btn btn-soft btn-block">{{ __('bot.menu.to_courier') }}</button>
</form>
@endif
EOT
)
  perl -0pi -e 's/(<a href="\{\{ route\(\x27tma\.support\x27\) \}\}" class="btn btn-soft btn-block">[^\n]*<\/a>\n)/$1$ENV{FORM2}\n/' "$V2"
fi
need "$V2" "route('tma.mode')"

# ---------------------------------------------------------------- B5
cat > tests/Feature/TelegramBot/CourierModeTest.php <<'PHP'
<?php

declare(strict_types=1);

namespace Tests\Feature\TelegramBot;

use App\Models\Courier;
use App\Models\User;
use App\Services\CourierService;
use App\Services\Telegram\Bot\BotKernel;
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
        $notifier = app(\App\Services\Telegram\CourierOrderNotifier::class);
        $order = \App\Models\Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => \App\Enums\OrderStatus::Assigned,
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
PHP

# ---------------------------------------------------------------- progress
cat > docs/progress.md <<'MD'
# Magaziine: TZ v2 bo'yicha progress

Hujjat: `Magaziine Test rejimi, Apartments, API va servislarga ajratish (TZ v2).md`. Tartib (6-bo'lim):
1-guruh S -> F1 -> B -> U -> F0; 2-guruh M -> F3 -> G + F4 -> F2 -> L; 3-guruh D -> R -> F5 -> F6 -> F7.
Har sessiya: umumiy qoidalar (1-bo'lim) + kerakli faza/topshirish yozuvi. Kod `cat`/idempotent `.sh` ko'rinishida.

## Holat (oxirgi yangilanish: FAZA B tugadi)

| Faza | Holat | Izoh |
| --- | --- | --- |
| S (so'm) | tayyor | `s1-t1..t5` |
| F1 (test rejimi) | tayyor | `f1-a..f`, QA markazi |
| **B (botda rollar)** | **tayyor** | B1 `f-b1-botmode.sh`, B2 `f-b2-courier-screen.sh`, B3-B5 `f-b3-b5-finish.sh` (`BotChatSync`, `CourierBotObserver`, xabar tugmalari, `/courier/mode` va `/tma/mode`, `CourierModeTest`) |
| **U (kassa/kuryer UX)** | **keyingi** | TZ 7-bo'lim, FAZA U (TU.1-TU.5) |
| F0 (xarita, demo) | boshlanmagan | U dan keyin |
| M, F3, G, F4, L | boshlanmagan | |
| F2 (jonli panel) | qisman | T2.1, T2.3, T2.6 tayyor; T2.2 da `OrderPlaced`, `OrderStatusChanged` bor, `CourierShiftChanged` va `PaymentCollected` yo'q; T2.4 kanban va T2.5 kuryerlar ro'yxati yo'q. F2 qoldig'i F3 va G dan keyin |
| D, R, F5, F6, F7 | boshlanmagan | |

TZ dan tashqari bajarilgan: jonli support chat (`f2-d`), production tayyorgarligi, `php artisan live:check`, `docs/live.md`.

## Faza B natijasi

- `users.bot_mode`, `App\Support\BotMode` (default: faol kuryer -> courier, boshqalar -> customer; bloklangan kuryerda saqlangan qiymat e'tiborga olinmaydi).
- Bot: kuryer menyusi, `/courier /customer /mode`, smena tugmalari (`cs:*`), rejim (`cm:*`), chatga xos buyruqlar va pastdagi menyu tugmasi (`BotChatSync`).
- `CourierBotObserver` (`Courier` modeli): qo'shildi/tiklandi/blokdan chiqdi -> kuryer rejimi; bloklandi/olib tashlandi -> mijoz menyusi.
- Kuryerga xabarlarda ilovani ochadigan `web_app` tugma (HTTPS bo'lsa).
- Mini App: kuryer ilovasi hisobida "Mijoz rejimi", mijoz profilida (faqat kuryerga) "Kuryer rejimi".
- Eslatma: `web_app` tugmalari faqat HTTPS manzilda ishlaydi (lokalda ngrok/cloudflared).
MD

echo "Tayyor. Endi: ./vendor/bin/sail artisan test"
