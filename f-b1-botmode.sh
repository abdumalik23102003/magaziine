#!/usr/bin/env bash
# FAZA B / B1: bot rejimi poydevori. Loyiha ildizida ishga tushiring. Qayta ishga tushirsa ham xavfsiz.
set -euo pipefail
test -f artisan || { echo "artisan topilmadi: loyiha ildizida ishga tushiring"; exit 1; }

BK="storage/app/script-backups/$(date +%Y%m%d-%H%M%S)"
mkdir -p "$BK" app/Support tests/Feature/TelegramBot
backup() { if [ -f "$1" ]; then mkdir -p "$BK/$(dirname "$1")"; cp "$1" "$BK/$1"; fi; }

# 1) Migratsiya: users.bot_mode
M=database/migrations/2026_12_12_100000_add_bot_mode_to_users_table.php
if [ ! -f "$M" ]; then
cat > "$M" <<'PHP'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Bot rejimi: customer | courier (bo'sh bo'lsa faol kuryer uchun courier, boshqalar uchun customer). */
    public function up(): void
    {
        if (Schema::hasColumn('users', 'bot_mode')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->string('bot_mode', 16)->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'bot_mode')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('bot_mode');
            });
        }
    }
};
PHP
fi

# 2) BotMode
cat > app/Support/BotMode.php <<'PHP'
<?php

namespace App\Support;

use App\Models\User;

/** Botdagi rejim: kuryer yoki mijoz. Faol kuryer bo'lmagan hisobda har doim mijoz rejimi. */
final class BotMode
{
    public const CUSTOMER = 'customer';

    public const COURIER = 'courier';

    /** Saqlangan qiymat to'g'ri bo'lsa o'sha; bo'sh bo'lsa faol kuryer uchun courier, boshqalar uchun customer. */
    public static function for(User $user): string
    {
        if (! $user->isCourier()) {
            return self::CUSTOMER;
        }

        $saved = (string) $user->getAttribute('bot_mode');

        return in_array($saved, [self::CUSTOMER, self::COURIER], true) ? $saved : self::COURIER;
    }

    /** Rejimni saqlaydi. Kuryer bo'lmagan hisob uchun hech narsa yozilmaydi va mijoz rejimi qaytadi. */
    public static function set(User $user, string $mode): string
    {
        if (! $user->isCourier()) {
            return self::CUSTOMER;
        }

        $mode = $mode === self::COURIER ? self::COURIER : self::CUSTOMER;
        $user->forceFill(['bot_mode' => $mode])->save();

        return $mode;
    }
}
PHP

# 3) TelegramUrls::courierApp
U=app/Services/Telegram/TelegramUrls.php
if ! grep -q 'function courierApp' "$U"; then
  backup "$U"
  export B=$(cat <<'EOT'
    /** Kuryer Mini App manzili (/tma ostida emas): courierApp('open') -> SAYT/courier/open. */
    public function courierApp(string $path = ''): string
    {
        return $this->site().'/courier'.($path === '' ? '' : '/'.ltrim($path, '/'));
    }

EOT
)
  perl -0pi -e 's/(    \/\*\* Telegram tugmalari faqat HTTPS)/$ENV{B}\n$1/' "$U"
fi
grep -q 'function courierApp' "$U" || { echo "XATO: $U o'zgarmadi (zaxira: $BK)"; exit 1; }

# 4) BotContext: mode(), courierAppRow(), rejimga qarab mainKeyboard()
C=app/Services/Telegram/Bot/BotContext.php
if ! grep -q 'courierAppRow' "$C"; then
  backup "$C"
  export NEWKB=$(cat <<'EOT'
    /** Joriy bot rejimi: customer | courier (BotMode). */
    public function mode(): string
    {
        return BotMode::for($this->user);
    }

    /** Kuryer Mini App tugmasi (faqat HTTPS manzil bo'lsa). @return array<int, array<string, mixed>> */
    public function courierAppRow(string $path = '', ?string $label = null): array
    {
        $url = $this->urls->courierApp($path);

        return $this->urls->isPublic($url)
            ? [['text' => $label ?? $this->t('menu.courier_app'), 'web_app' => ['url' => $url]]]
            : [];
    }

    /** Pastdagi doimiy menyu: kuryer rejimida kuryer menyusi, aks holda mijoz menyusi. @return array<string, mixed> */
    public function mainKeyboard(): array
    {
        if ($this->mode() === BotMode::COURIER) {
            $app = $this->courierAppRow();

            return ['keyboard' => [
                [$app !== [] ? $app[0] : ['text' => $this->t('menu.courier_app')]],
                [['text' => $this->t('menu.courier_shift')], ['text' => $this->t('menu.courier_orders')]],
                [['text' => $this->t('menu.courier_account')], ['text' => $this->t('menu.to_customer')]],
            ], 'resize_keyboard' => true, 'is_persistent' => true];
        }

        $rows = [];
        foreach ([['catalog', 'search'], ['cart', 'favorites'], ['orders', 'support'], ['profile', 'settings']] as $pair) {
            $rows[] = array_map(fn (string $key): array => ['text' => $this->t('menu.'.$key)], $pair);
        }

        // Kuryer mijoz rejimida bo'lsa, kuryer rejimiga qaytish tugmasi.
        if ($this->user->isCourier()) {
            $rows[] = [['text' => $this->t('menu.to_courier')]];
        }

        return ['keyboard' => $rows, 'resize_keyboard' => true, 'is_persistent' => true];
    }
EOT
)
  perl -0pi -e 's/    \/\*\* Pastdagi doimiy menyu\. \@return array<string, mixed> \*\/\n    public function mainKeyboard\(\): array\n    \{\n.*?\n    \}\n/$ENV{NEWKB}\n/s; s/(use App\\Models\\User;\n)/$1use App\\Support\\BotMode;\n/' "$C"
fi
grep -q 'courierAppRow' "$C" && grep -q 'use App\\Support\\BotMode;' "$C" || { echo "XATO: $C o'zgarmadi (zaxira: $BK)"; exit 1; }

# 5) Matnlar (uz, ru, en)
patch_lang() {
  local f="lang/$1/bot.php"
  test -f "$f" || { echo "$f topilmadi"; exit 1; }
  if grep -q "'courier_app'" "$f"; then return 0; fi
  backup "$f"
  export MENU="$2" CMDS="$3" COUR="$4" HELP="$5"
  perl -0pi -e '
    s/(\n    \x27menu\x27 => \[\n(?:        [^\n]*\n)*?)(    \],\n)/$1$ENV{MENU}\n$2/;
    s/(\n    \x27commands\x27 => \[\n(?:        [^\n]*\n)*?)(    \],\n)/$1$ENV{CMDS}\n$2/;
    s/(\n    \x27courier\x27 => \[\n(?:        [^\n]*\n)*?)(    \],\n)/$1$ENV{COUR}\n$2/;
    s/(\n    \x27commands\x27 => \[)/\n$ENV{HELP}$1/;
  ' "$f"
  for k in "'courier_app'" "'to_customer'" "'not_courier'" "'help_courier'" "'mode' =>"; do
    grep -qF "$k" "$f" || { echo "XATO: $f da $k topilmadi (zaxira: $BK)"; exit 1; }
  done
}

patch_lang uz "$(cat <<'EOT'
        'courier_app' => '🚴 Kuryer ilovasi',
        'courier_shift' => '🟢 Smena',
        'courier_orders' => '🚚 Yetkazmalarim',
        'courier_account' => '💰 Hisobim',
        'to_customer' => '🛍 Mijoz rejimiga o‘tish',
        'to_courier' => '🚴 Kuryer rejimiga o‘tish',
EOT
)" "$(cat <<'EOT'
        'courier' => 'Kuryer ilovasi',
        'customer' => 'Mijoz rejimi',
        'mode' => 'Rejimni almashtirish',
EOT
)" "$(cat <<'EOT'
        'not_courier' => 'Siz kuryer emassiz.',
        'mode_courier' => '🚴 Kuryer rejimi yoqildi.',
        'mode_customer' => '🛍 Mijoz rejimi yoqildi.',
EOT
)" "$(cat <<'EOT'
    'help_courier' => "🚴 Kuryer rejimi\n\n/courier: kuryer ilovasi\n/customer: mijoz rejimi (katalog, savat)\n/mode: rejimni almashtirish",
EOT
)"

patch_lang ru "$(cat <<'EOT'
        'courier_app' => '🚴 Приложение курьера',
        'courier_shift' => '🟢 Смена',
        'courier_orders' => '🚚 Мои доставки',
        'courier_account' => '💰 Мой счёт',
        'to_customer' => '🛍 Режим клиента',
        'to_courier' => '🚴 Режим курьера',
EOT
)" "$(cat <<'EOT'
        'courier' => 'Приложение курьера',
        'customer' => 'Режим клиента',
        'mode' => 'Сменить режим',
EOT
)" "$(cat <<'EOT'
        'not_courier' => 'Вы не курьер.',
        'mode_courier' => '🚴 Включён режим курьера.',
        'mode_customer' => '🛍 Включён режим клиента.',
EOT
)" "$(cat <<'EOT'
    'help_courier' => "🚴 Режим курьера\n\n/courier: приложение курьера\n/customer: режим клиента (каталог, корзина)\n/mode: сменить режим",
EOT
)"

patch_lang en "$(cat <<'EOT'
        'courier_app' => '🚴 Courier app',
        'courier_shift' => '🟢 Shift',
        'courier_orders' => '🚚 My deliveries',
        'courier_account' => '💰 My balance',
        'to_customer' => '🛍 Switch to customer',
        'to_courier' => '🚴 Switch to courier',
EOT
)" "$(cat <<'EOT'
        'courier' => 'Courier app',
        'customer' => 'Customer mode',
        'mode' => 'Switch mode',
EOT
)" "$(cat <<'EOT'
        'not_courier' => 'You are not a courier.',
        'mode_courier' => '🚴 Courier mode is on.',
        'mode_customer' => '🛍 Customer mode is on.',
EOT
)" "$(cat <<'EOT'
    'help_courier' => "🚴 Courier mode\n\n/courier: courier app\n/customer: customer mode (catalog, cart)\n/mode: switch mode",
EOT
)"

# 6) Test
cat > tests/Feature/TelegramBot/BotModeTest.php <<'PHP'
<?php

declare(strict_types=1);

namespace Tests\Feature\TelegramBot;

use App\Models\Courier;
use App\Models\User;
use App\Services\Telegram\Bot\BotContext;
use App\Services\Telegram\BotApi;
use App\Services\Telegram\TelegramUrls;
use App\Support\BotMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Lang;
use Tests\TestCase;

class BotModeTest extends TestCase
{
    use RefreshDatabase;

    private function context(User $user): BotContext
    {
        return new BotContext(app(BotApi::class), app(TelegramUrls::class), $user, 1001);
    }

    public function test_default_mode_depends_on_courier_status(): void
    {
        $this->assertSame(BotMode::CUSTOMER, BotMode::for(User::factory()->create()));
        $this->assertSame(BotMode::COURIER, BotMode::for(Courier::factory()->create()->user->fresh()));
        $this->assertSame(BotMode::CUSTOMER, BotMode::for(Courier::factory()->blocked()->create()->user->fresh()));
    }

    public function test_a_courier_can_save_a_mode_and_a_non_courier_cannot(): void
    {
        $courier = Courier::factory()->create()->user->fresh();

        $this->assertSame(BotMode::CUSTOMER, BotMode::set($courier, BotMode::CUSTOMER));
        $this->assertSame(BotMode::CUSTOMER, BotMode::for($courier->fresh()));
        $this->assertSame(BotMode::COURIER, BotMode::set($courier, BotMode::COURIER));
        $this->assertSame(BotMode::COURIER, BotMode::for($courier->fresh()));

        $plain = User::factory()->create();

        $this->assertSame(BotMode::CUSTOMER, BotMode::set($plain, BotMode::COURIER));
        $this->assertNull($plain->fresh()->bot_mode);
    }

    public function test_a_saved_courier_mode_is_ignored_once_the_courier_is_blocked(): void
    {
        $courier = Courier::factory()->create();
        $user = $courier->user->fresh();
        BotMode::set($user, BotMode::COURIER);

        $courier->update(['status' => 'blocked']);

        $this->assertSame(BotMode::CUSTOMER, BotMode::for($user->fresh()));
    }

    public function test_courier_app_url_is_not_under_tma(): void
    {
        config(['telegram.public_url' => 'https://shop.example.com']);
        $urls = app(TelegramUrls::class);

        $this->assertSame('https://shop.example.com/courier', $urls->courierApp());
        $this->assertSame('https://shop.example.com/courier/open', $urls->courierApp('/open'));
    }

    public function test_keyboard_follows_the_mode(): void
    {
        config(['telegram.public_url' => 'https://shop.example.com']);

        $this->assertCount(4, $this->context(User::factory()->create())->mainKeyboard()['keyboard']);

        $courier = Courier::factory()->create()->user->fresh();
        $keyboard = $this->context($courier)->mainKeyboard()['keyboard'];

        $this->assertCount(3, $keyboard);
        $this->assertSame('https://shop.example.com/courier', $keyboard[0][0]['web_app']['url']);

        BotMode::set($courier, BotMode::CUSTOMER);
        $keyboard = $this->context($courier->fresh())->mainKeyboard()['keyboard'];

        $this->assertCount(5, $keyboard);
        $this->assertSame(__('bot.menu.to_courier'), $keyboard[4][0]['text']);
    }

    public function test_new_texts_exist_in_all_languages_and_do_not_clash_with_customer_buttons(): void
    {
        $keys = [
            'menu.courier_app', 'menu.courier_shift', 'menu.courier_orders', 'menu.courier_account',
            'menu.to_customer', 'menu.to_courier', 'commands.courier', 'commands.customer', 'commands.mode',
            'courier.not_courier', 'courier.mode_courier', 'courier.mode_customer', 'help_courier',
        ];

        foreach (['uz', 'ru', 'en'] as $locale) {
            foreach ($keys as $key) {
                $this->assertTrue(Lang::has('bot.'.$key, $locale, false), "$locale: bot.$key yo'q");
            }

            $this->assertNotSame(__('bot.menu.orders', [], $locale), __('bot.menu.courier_orders', [], $locale));
        }
    }
}
PHP

echo "Tayyor. Endi: ./vendor/bin/sail artisan migrate && ./vendor/bin/sail artisan test tests/Feature/TelegramBot"
