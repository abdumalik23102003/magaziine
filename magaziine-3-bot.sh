set -euo pipefail

fail() { echo "XATO: $1" >&2; echo "Hech narsa o'zgartirilmadi yoki skript to'xtadi: 3-bosqich (Telegram bot)" >&2; exit 1; }
has() { [ -f "$1" ] || fail "$1 topilmadi"; NEEDLE="$2" perl -0777 -e 'open my $f, "<", $ARGV[0] or exit 2; my $c = <$f>; exit(index($c, $ENV{NEEDLE}) >= 0 ? 0 : 1)' "$1" || fail "$1: kutilgan joy topilmadi (fayl boshqacha)"; }
same() { [ -f "$1" ] || fail "$1 topilmadi"; [ "$(shasum -a 256 "$1" | cut -d' ' -f1)" = "$2" ] || fail "$1 o'zgargan, ustidan yozilmaydi"; }
swap() { OLD="$2" NEW="$3" perl -0pi -e '$found ||= s/\Q$ENV{OLD}\E/$ENV{NEW}/; END { die "Anchor topilmadi\n" unless $found }' "$1" || fail "$1"; }

[ -f artisan ] && [ -f composer.json ] || fail "Skriptni loyiha ildizida yurgizing (artisan turgan papka)"

if [ -f tests/Feature/TelegramBot/ShopFlowTest.php ]; then echo "3-bosqich (Telegram bot): allaqachon qo'llangan."; exit 0; fi

same app/Console/Commands/TelegramBotCommand.php 45d25ddf1d26b3f1aa69de934a66139d273bf47533baf060296e4aa3166a2dde
IFS= read -r -d '' OLD1 <<'EOF' || true
use App\Services\CartService;
EOF
IFS= read -r -d '' NEW1 <<'EOF' || true
EOF
has app/Http/Controllers/OrderController.php "$OLD1"
IFS= read -r -d '' OLD2 <<'EOF' || true
use Illuminate\Validation\ValidationException;
EOF
IFS= read -r -d '' NEW2 <<'EOF' || true
EOF
has app/Http/Controllers/OrderController.php "$OLD2"
IFS= read -r -d '' OLD3 <<'EOF' || true
    public function reorder(Request $request, Order $order, CartService $cart): RedirectResponse
EOF
IFS= read -r -d '' NEW3 <<'EOF' || true
    public function reorder(Request $request, Order $order, OrderService $orders): RedirectResponse
EOF
has app/Http/Controllers/OrderController.php "$OLD3"
IFS= read -r -d '' OLD4 <<'EOF' || true
        $added = 0;

        foreach ($order->items()->get() as $item) {
            if (! $item->product_variant_id) {
                continue;
            }

            try {
                $cart->add($item->product_variant_id, max(1, (int) $item->quantity));
                $added++;
            } catch (ValidationException) {
                // mahsulot tugagan yoki o'chirilgan: o'tkazib yuboramiz
            }
        }
EOF
IFS= read -r -d '' NEW4 <<'EOF' || true
        $added = $orders->reorder($order);
EOF
has app/Http/Controllers/OrderController.php "$OLD4"
IFS= read -r -d '' OLD5 <<'EOF' || true
use App\Services\TelegramBot\BotRouter;
EOF
IFS= read -r -d '' NEW5 <<'EOF' || true
use App\Services\Telegram\Bot\BotKernel;
EOF
has app/Http/Controllers/TelegramBotWebhookController.php "$OLD5"
IFS= read -r -d '' OLD6 <<'EOF' || true
    public function __invoke(Request $request, BotRouter $router): JsonResponse
EOF
IFS= read -r -d '' NEW6 <<'EOF' || true
    public function __invoke(Request $request, BotKernel $bot): JsonResponse
EOF
has app/Http/Controllers/TelegramBotWebhookController.php "$OLD6"
IFS= read -r -d '' OLD7 <<'EOF' || true
            $router->dispatch($update);
EOF
IFS= read -r -d '' NEW7 <<'EOF' || true
            $bot->handle($update);
EOF
has app/Http/Controllers/TelegramBotWebhookController.php "$OLD7"
[ ! -e app/Models/TelegramSession.php ] || fail "app/Models/TelegramSession.php allaqachon mavjud"
IFS= read -r -d '' OLD8 <<'EOF' || true
    }

    /**
     * Mijoz hali tayyorlanmagan buyurtmaning telefoni, manzili yoki izohini o'zgartiradi
EOF
IFS= read -r -d '' NEW8 <<'EOF' || true
    }

    /** Eski buyurtmadagi mahsulotlarni yana savatga qo'shadi; qo'shilgan qatorlar soni qaytadi. */
    public function reorder(Order $order): int
    {
        $added = 0;

        foreach ($order->items()->get() as $item) {
            if (! $item->product_variant_id) {
                continue;
            }

            try {
                $this->cart->add($item->product_variant_id, max(1, (int) $item->quantity));
                $added++;
            } catch (ValidationException) {
                // mahsulot tugagan yoki o'chirilgan: o'tkazib yuboramiz
            }
        }

        return $added;
    }

    /**
     * Mijoz hali tayyorlanmagan buyurtmaning telefoni, manzili yoki izohini o'zgartiradi
EOF
has app/Services/OrderService.php "$OLD8"
[ ! -e app/Services/Telegram/Bot/AccountScreen.php ] || fail "app/Services/Telegram/Bot/AccountScreen.php allaqachon mavjud"
[ ! -e app/Services/Telegram/Bot/BotContext.php ] || fail "app/Services/Telegram/Bot/BotContext.php allaqachon mavjud"
[ ! -e app/Services/Telegram/Bot/BotKernel.php ] || fail "app/Services/Telegram/Bot/BotKernel.php allaqachon mavjud"
[ ! -e app/Services/Telegram/Bot/CartScreen.php ] || fail "app/Services/Telegram/Bot/CartScreen.php allaqachon mavjud"
[ ! -e app/Services/Telegram/Bot/CatalogScreen.php ] || fail "app/Services/Telegram/Bot/CatalogScreen.php allaqachon mavjud"
[ ! -e app/Services/Telegram/Bot/CheckoutFlow.php ] || fail "app/Services/Telegram/Bot/CheckoutFlow.php allaqachon mavjud"
[ ! -e app/Services/Telegram/Bot/Labels.php ] || fail "app/Services/Telegram/Bot/Labels.php allaqachon mavjud"
[ ! -e app/Services/Telegram/Bot/MenuScreen.php ] || fail "app/Services/Telegram/Bot/MenuScreen.php allaqachon mavjud"
[ ! -e app/Services/Telegram/Bot/OrderScreen.php ] || fail "app/Services/Telegram/Bot/OrderScreen.php allaqachon mavjud"
[ ! -e app/Services/Telegram/Bot/SupportScreen.php ] || fail "app/Services/Telegram/Bot/SupportScreen.php allaqachon mavjud"
same app/Services/TelegramBot/BotContext.php d783ef6b6ef1229eedb85fdd56b45edbf5067a5491d48e7857f43169ba959c32
same app/Services/TelegramBot/BotHandler.php 5c23c6080bb8dbc45b9e14a4d2f2acec8b0edc2c9c8561ee3291cfc18e4f87f9
same app/Services/TelegramBot/BotRouter.php f4848dc4c36a8dc4870241d6f5e06049a845e962c1921240faa68305dfe8a1aa
same app/Services/TelegramBot/Handlers/SettingsHandler.php 9b7649ff78868eba121496d34396887378bcccb4a1c16fd08ccd54fb60f8f5a6
same app/Services/TelegramBot/Handlers/StartHandler.php 2428cb25d00a5883a2ecaa2f2d0df83fa7cc78215bebd489e58c72aa4b24ff74
same app/Services/TelegramBot/HandlesText.php 786b1e5fc0838d0d39f75476d8fd65c1d834d15c4b22b623031a67c36e76211e
same app/Services/TelegramBot/Kb.php ea9bff2cd20f83e00ee122fa1568414fd2a0c2a1b4f9e43ca6b2bcfbf594c4f0
same app/Services/TelegramBot/TelegramBotClient.php c566ff702aaf50d56813295a3654461980dcd3f3cfad4da22f27c1c48bb309ca
[ ! -e database/migrations/2026_12_05_100001_create_telegram_sessions_table.php ] || fail "database/migrations/2026_12_05_100001_create_telegram_sessions_table.php allaqachon mavjud"
[ ! -e lang/en/bot.php ] || fail "lang/en/bot.php allaqachon mavjud"
[ ! -e lang/ru/bot.php ] || fail "lang/ru/bot.php allaqachon mavjud"
[ ! -e lang/uz/bot.php ] || fail "lang/uz/bot.php allaqachon mavjud"
[ ! -e tests/Feature/TelegramBot/ShopFlowTest.php ] || fail "tests/Feature/TelegramBot/ShopFlowTest.php allaqachon mavjud"
IFS= read -r -d '' OLD9 <<'EOF' || true

use Illuminate\Http\Client\Request;
EOF
IFS= read -r -d '' NEW9 <<'EOF' || true

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
EOF
has tests/Feature/TelegramBot/WebhookTest.php "$OLD9"
IFS= read -r -d '' OLD10 <<'EOF' || true
{
    private const SECRET = 's3cret_test-123';
EOF
IFS= read -r -d '' NEW10 <<'EOF' || true
{
    use RefreshDatabase;

    private const SECRET = 's3cret_test-123';
EOF
has tests/Feature/TelegramBot/WebhookTest.php "$OLD10"
IFS= read -r -d '' OLD11 <<'EOF' || true
            'telegram_bot.token' => '123456:TEST',
EOF
IFS= read -r -d '' NEW11 <<'EOF' || true
            'telegram.bot_token' => '123456:TEST',
EOF
has tests/Feature/TelegramBot/WebhookTest.php "$OLD11"
IFS= read -r -d '' OLD12 <<'EOF' || true

        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []])]);
EOF
IFS= read -r -d '' NEW12 <<'EOF' || true

        Http::preventStrayRequests();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []])]);
EOF
has tests/Feature/TelegramBot/WebhookTest.php "$OLD12"
IFS= read -r -d '' OLD13 <<'EOF' || true
                'message_id' => 10,
                'from' => ['id' => 777, 'is_bot' => false, 'first_name' => 'Ali'],
                'chat' => ['id' => 777, 'type' => $chatType],
EOF
IFS= read -r -d '' NEW13 <<'EOF' || true
                'message_id' => 10,
                'from' => ['id' => 777, 'is_bot' => false, 'first_name' => 'Ali', 'language_code' => 'uz'],
                'chat' => ['id' => 777, 'type' => $chatType],
EOF
has tests/Feature/TelegramBot/WebhookTest.php "$OLD13"
IFS= read -r -d '' OLD14 <<'EOF' || true
    public function test_start_sends_greeting_with_menu(): void
EOF
IFS= read -r -d '' NEW14 <<'EOF' || true
    public function test_start_greets_by_name_with_a_menu_and_creates_one_account(): void
EOF
has tests/Feature/TelegramBot/WebhookTest.php "$OLD14"
IFS= read -r -d '' OLD15 <<'EOF' || true
            && str_contains($r['text'], 'Assalomu alaykum')
            && isset($r['reply_markup']['inline_keyboard']));
EOF
IFS= read -r -d '' NEW15 <<'EOF' || true
            && str_contains($r['text'], 'Ali')
            && isset($r['reply_markup']['keyboard']));

        $this->assertSame(1, User::query()->where('telegram_id', 777)->whereNull('email')->count());
EOF
has tests/Feature/TelegramBot/WebhookTest.php "$OLD15"
IFS= read -r -d '' OLD16 <<'EOF' || true
    public function test_help_lists_registered_commands(): void
EOF
IFS= read -r -d '' NEW16 <<'EOF' || true
    public function test_help_lists_commands(): void
EOF
has tests/Feature/TelegramBot/WebhookTest.php "$OLD16"
IFS= read -r -d '' OLD17 <<'EOF' || true
        Http::assertSent(fn (Request $r) => str_contains($r['text'], '/settings') && str_contains($r['text'], '/start'));
EOF
IFS= read -r -d '' NEW17 <<'EOF' || true
        Http::assertSent(fn (Request $r) => str_contains($r['text'], '/settings') && str_contains($r['text'], '/orders'));
EOF
has tests/Feature/TelegramBot/WebhookTest.php "$OLD17"
IFS= read -r -d '' OLD18 <<'EOF' || true
        $update = $this->message(1005, '/start');
EOF
IFS= read -r -d '' NEW18 <<'EOF' || true
        $update = $this->message(1005, '/help');
EOF
has tests/Feature/TelegramBot/WebhookTest.php "$OLD18"
IFS= read -r -d '' OLD19 <<'EOF' || true
    public function test_unimplemented_callback_answers_coming_soon(): void
EOF
IFS= read -r -d '' NEW19 <<'EOF' || true
    public function test_unknown_callback_is_answered_quietly(): void
EOF
has tests/Feature/TelegramBot/WebhookTest.php "$OLD19"
IFS= read -r -d '' OLD20 <<'EOF' || true
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/answerCallbackQuery')
            && str_contains((string) ($r['text'] ?? ''), 'tez orada'));
EOF
IFS= read -r -d '' NEW20 <<'EOF' || true
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/answerCallbackQuery'));
        Http::assertSentCount(1);
EOF
has tests/Feature/TelegramBot/WebhookTest.php "$OLD20"

cat > app/Console/Commands/TelegramBotCommand.php <<'EOF'
<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Telegram\Bot\BotKernel;
use App\Services\Telegram\BotApi;
use App\Services\Telegram\TelegramUrls;
use Illuminate\Console\Command;
use Throwable;

final class TelegramBotCommand extends Command
{
    private const COMMANDS = ['start', 'catalog', 'search', 'cart', 'favorites', 'orders', 'profile', 'settings', 'support', 'website', 'help', 'cancel'];

    protected $signature = 'telegram:bot
        {action : set|info|delete|commands|poll}
        {--drop-pending : kutayotgan updatelarni tashlab yuborish}
        {--once : poll bitta so\'rovdan keyin to\'xtaydi}';

    protected $description = 'Telegram bot: webhook, buyruqlar menyusi va lokal polling';

    public function handle(BotApi $api, BotKernel $bot, TelegramUrls $urls): int
    {
        if (! $api->configured()) {
            $this->error('TELEGRAM_BOT_TOKEN .env da yo\'q.');

            return self::FAILURE;
        }

        return match ($this->argument('action')) {
            'set' => $this->set($api, $urls),
            'info' => $this->show($api->call('getWebhookInfo')),
            'delete' => $this->show($api->call('deleteWebhook', ['drop_pending_updates' => (bool) $this->option('drop-pending')])),
            'commands' => $this->describe($api),
            'poll' => $this->poll($api, $bot),
            default => $this->unknown(),
        };
    }

    private function set(BotApi $api, TelegramUrls $urls): int
    {
        $secret = (string) config('telegram_bot.webhook_secret');

        if (preg_match('/^[A-Za-z0-9_-]{1,256}$/', $secret) !== 1) {
            $this->error('TELEGRAM_BOT_WEBHOOK_SECRET noto\'g\'ri/bo\'sh (A-Z a-z 0-9 _ - ; 1..256). Masalan: openssl rand -hex 32');

            return self::FAILURE;
        }

        $url = (string) config('telegram_bot.webhook_url');

        if ($url === '') {
            // TELEGRAM_PUBLIC_URL / TELEGRAM_WEBAPP_URL ochiq HTTPS bo'lsa, shundan olinadi.
            $url = $urls->isPublic($urls->site())
                ? $urls->site().'/telegram/bot/webhook'
                : route('telegram.bot.webhook');
        }

        if (! str_starts_with($url, 'https://')) {
            $this->error("Telegram faqat HTTPS qabul qiladi. Hozirgi URL: {$url}");
            $this->line('Lokalda tunnel (ngrok/cloudflared) ishlating yoki: php artisan telegram:bot poll');

            return self::FAILURE;
        }

        $this->info("Webhook: {$url}");

        $result = $this->show($api->call('setWebhook', [
            'url' => $url,
            'secret_token' => $secret,
            'allowed_updates' => ['message', 'callback_query'],
            'drop_pending_updates' => (bool) $this->option('drop-pending'),
        ]));

        return $result === self::SUCCESS ? $this->describe($api) : $result;
    }

    /** "/" menyusi va Start bosishdan oldingi salomlashuv matni, har bir tilda. */
    private function describe(BotApi $api): int
    {
        $default = (string) config('telegram.default_locale');

        foreach (array_merge([null], (array) config('telegram.locales')) as $locale) {
            $language = $locale === null ? [] : ['language_code' => $locale];
            $use = $locale ?? $default;

            $commands = array_map(fn (string $command): array => [
                'command' => $command,
                'description' => (string) __('bot.commands.'.$command, [], $use),
            ], self::COMMANDS);

            foreach ([
                'setMyCommands' => ['commands' => $commands],
                'setMyDescription' => ['description' => (string) __('bot.description', [], $use)],
            ] as $method => $params) {
                $response = $api->call($method, $params + $language);

                if (($response['ok'] ?? false) !== true) {
                    $this->error("Telegram rad etdi ({$method}): ".($response['description'] ?? 'unknown error'));

                    return self::FAILURE;
                }
            }
        }

        $this->info('Buyruqlar menyusi va salomlashuv matni o\'rnatildi (uz, ru, en).');

        return self::SUCCESS;
    }

    /** Webhooksiz ishlash (lokal ishlab chiqish uchun). */
    private function poll(BotApi $api, BotKernel $bot): int
    {
        // Webhook turgan bo'lsa getUpdates ishlamaydi.
        $deleted = $api->call('deleteWebhook', ['drop_pending_updates' => (bool) $this->option('drop-pending')]);

        if (($deleted['ok'] ?? false) !== true) {
            return $this->show($deleted);
        }

        $this->info('Webhook o\'chirildi. Bot xabarlarni kutyapti (to\'xtatish: Ctrl+C).');
        $offset = 0;
        $once = (bool) $this->option('once');

        do {
            $response = $api->call('getUpdates', [
                'offset' => $offset,
                'timeout' => $once ? 0 : 25,
                'allowed_updates' => ['message', 'callback_query'],
            ], 35);

            if (($response['ok'] ?? false) !== true) {
                $this->error('getUpdates: '.($response['description'] ?? 'unknown error'));

                if ($once) {
                    return self::FAILURE;
                }

                sleep(3);

                continue;
            }

            foreach ($response['result'] ?? [] as $update) {
                if (! is_array($update) || ! isset($update['update_id'])) {
                    continue;
                }

                $offset = (int) $update['update_id'] + 1;

                try {
                    $bot->handle($update);
                } catch (Throwable $e) {
                    report($e);
                    $this->error('Xato: '.class_basename($e).' (tafsilot storage/logs da)');
                }
            }

            // --once rejimida olingan xabarlar Telegramda "o'qildi" deb belgilanadi.
            if ($once && $offset > 0) {
                $api->call('getUpdates', ['offset' => $offset, 'timeout' => 0, 'limit' => 1]);
            }
        } while (! $once);

        return self::SUCCESS;
    }

    /** @param  array<string, mixed>  $result */
    private function show(array $result): int
    {
        $this->line((string) json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return ($result['ok'] ?? false) === true ? self::SUCCESS : self::FAILURE;
    }

    private function unknown(): int
    {
        $this->error('Noma\'lum action. set|info|delete|commands|poll');

        return self::FAILURE;
    }
}
EOF

swap app/Http/Controllers/OrderController.php "$OLD1" "$NEW1"
swap app/Http/Controllers/OrderController.php "$OLD2" "$NEW2"
swap app/Http/Controllers/OrderController.php "$OLD3" "$NEW3"
swap app/Http/Controllers/OrderController.php "$OLD4" "$NEW4"
swap app/Http/Controllers/TelegramBotWebhookController.php "$OLD5" "$NEW5"
swap app/Http/Controllers/TelegramBotWebhookController.php "$OLD6" "$NEW6"
swap app/Http/Controllers/TelegramBotWebhookController.php "$OLD7" "$NEW7"
mkdir -p app/Models
cat > app/Models/TelegramSession.php <<'EOF'
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TelegramSession extends Model
{
    protected $fillable = ['user_id', 'state'];

    protected function casts(): array
    {
        return ['state' => 'array'];
    }
}
EOF

swap app/Services/OrderService.php "$OLD8" "$NEW8"
mkdir -p app/Services/Telegram/Bot
cat > app/Services/Telegram/Bot/AccountScreen.php <<'EOF'
<?php

namespace App\Services\Telegram\Bot;

use App\Services\AvatarService;
use App\Services\Telegram\TelegramNotifier;
use App\Services\TelegramLinkService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Profil, sozlamalar, sayt hisobiga ulash va saytga kirish havolasi. */
class AccountScreen
{
    private const FIELDS = ['name' => 120, 'phone' => 32, 'address' => 255];

    public function __construct(
        private TelegramLinkService $links,
        private TelegramNotifier $notifier,
        private AvatarService $avatars,
    ) {}

    public function profile(BotContext $c): void
    {
        $user = $c->user;

        $text = $c->t('profile.card', [
            'name' => e($user->name),
            'phone' => e($user->phone ?: '—'),
            'address' => e($user->address ?: '—'),
            'email' => e($user->email ?? '—'),
            'photo' => $c->t($user->avatar_path ? 'yes' : 'no'),
        ]);

        $rows = [
            [$c->button($c->t('profile.edit.name'), 'pe:name'), $c->button($c->t('profile.edit.phone'), 'pe:phone')],
            [$c->button($c->t('profile.edit.address'), 'pe:address'), $c->button($c->t('profile.photo'), 'pp')],
        ];

        $erase = [];
        foreach (['phone', 'address'] as $field) {
            if (filled($user->{$field})) {
                $erase[] = $c->button($c->t('profile.erase.'.$field), 'pd:'.$field);
            }
        }
        if ($user->avatar_path) {
            $erase[] = $c->button($c->t('profile.erase.photo'), 'ppd');
        }
        if ($erase !== []) {
            $rows[] = $erase;
        }

        $rows[] = [$c->button($c->t('review.my_button'), 'rvl'), $c->button($c->t('menu.settings'), 'set')];
        if ($app = $c->appRow('settings')) {
            $rows[] = $app;
        }

        $c->show($text, $rows);
    }

    public function edit(BotContext $c, string $field): void
    {
        if (! array_key_exists($field, self::FIELDS)) {
            return;
        }

        $c->setState(['flow' => 'profile', 'field' => $field]);

        $rows = $field === 'phone' ? [[['text' => $c->t('share_phone'), 'request_contact' => true]]] : [];
        $c->send($c->t('profile.ask.'.$field), $c->replyKeyboard($rows));
    }

    /** @param  array<string, mixed>  $state */
    public function input(BotContext $c, array $state, string $text): void
    {
        $field = (string) ($state['field'] ?? '');
        if (! array_key_exists($field, self::FIELDS)) {
            $c->clearState();

            return;
        }

        $value = Str::squish($text);
        $bad = $value === '' || mb_strlen($value) > self::FIELDS[$field]
            || ($field === 'phone' && (mb_strlen($value) < 7 || ! preg_match('/^[0-9+()\-\s]+$/', $value)));

        if ($bad) {
            $c->send($c->t('profile.ask.'.$field));

            return;
        }

        $c->user->update([$field => $value]);
        $c->clearState();
        $c->send($c->t('saved'), $c->mainKeyboard());
        $this->profile($c);
    }

    public function erase(BotContext $c, string $field): void
    {
        if (in_array($field, ['phone', 'address'], true)) {
            $c->user->update([$field => null]);
            $c->toast($c->t('deleted'));
        }

        $this->profile($c);
    }

    public function askPhoto(BotContext $c): void
    {
        $c->setState(['flow' => 'photo']);
        $c->send($c->t('profile.ask.photo'), $c->replyKeyboard([]));
    }

    /** @param  array<int, array<string, mixed>>  $sizes */
    public function photo(BotContext $c, array $sizes): void
    {
        // Telegram o'lchamlarni kichikdan kattaga yuboradi.
        $largest = end($sizes);
        $contents = $largest ? $c->api->downloadFile((string) $largest['file_id'], AvatarService::MAX_KB * 1024) : null;
        $info = $contents !== null ? @getimagesizefromstring($contents) : false;

        if ($contents === null || $info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            $c->send($c->t('profile.bad_photo'));

            return;
        }

        $this->avatars->storeContents($c->user, $contents);
        $c->clearState();
        $c->send($c->t('saved'), $c->mainKeyboard());
    }

    public function removePhoto(BotContext $c): void
    {
        $this->avatars->remove($c->user);
        $c->toast($c->t('deleted'));
        $this->profile($c);
    }

    public function settings(BotContext $c): void
    {
        $user = $c->user;
        $locale = $this->notifier->locale($user);

        $languages = [];
        foreach (['uz' => "🇺🇿 O'zbekcha", 'ru' => '🇷🇺 Русский', 'en' => '🇬🇧 English'] as $code => $label) {
            $languages[] = $c->button(($code === $locale ? '✅ ' : '').$label, 'lang:'.$code);
        }

        $account = $user->isTelegramPlaceholder()
            ? $c->t('link_hint')
            : $c->t('settings.linked', ['account' => e($this->mask($user->email) ?? $user->name)]);

        $rows = [
            $languages,
            [$c->button($c->t($user->telegram_notifications ? 'settings.notifications_on' : 'settings.notifications_off'), 'notif')],
            [$c->button($c->t('website'), 'web')],
        ];
        if (! $user->isTelegramPlaceholder()) {
            $rows[] = [$c->button($c->t('settings.disconnect'), 'dc')];
        }
        $rows[] = [$c->button($c->t('menu.profile'), 'prof')];
        if ($app = $c->appRow('settings', $c->t('settings.app'))) {
            $rows[] = $app;
        }

        $c->show($c->t('settings.title')."\n\n".$account, $rows);
    }

    public function language(BotContext $c, string $locale): void
    {
        if (! in_array($locale, (array) config('telegram.locales'), true)) {
            return;
        }

        $c->user->forceFill(['locale' => $locale])->save();
        app()->setLocale($locale);

        // Pastdagi menyu yangi tilda qayta chiziladi.
        $c->send($c->t('settings.language_saved'), $c->mainKeyboard());
        $this->settings($c);
    }

    public function toggleNotifications(BotContext $c): void
    {
        $c->user->forceFill(['telegram_notifications' => ! $c->user->telegram_notifications])->save();
        $this->settings($c);
    }

    /** Parolsiz, bir martalik kirish havolasi. */
    public function website(BotContext $c): void
    {
        $token = $this->links->issue($c->user, TelegramLinkService::LOGIN);
        $url = $c->urls->site().'/telegram/login/'.$token;

        if ($c->urls->isPublic($url)) {
            $c->send($c->t('login_link'), ['inline_keyboard' => [[['text' => $c->t('website'), 'url' => $url]]]]);

            return;
        }

        // Lokal manzilga Telegram tugma qo'ymaydi: matn ko'rinishida yuboriladi.
        $c->send($c->t('login_link')."\n\n<code>".e($url).'</code>');
    }

    public function askLink(BotContext $c, string $token): void
    {
        $account = $this->links->peek($token, TelegramLinkService::LINK);

        if (! $account) {
            $c->send($c->t('link.expired'), $c->mainKeyboard());

            return;
        }

        if ($account->is($c->user)) {
            $c->send($c->t('link.already'), $c->mainKeyboard());

            return;
        }

        $c->setState(['flow' => 'link', 'token' => $token]);

        // Tasdiq so'raladi: birov yuborgan havola Telegramni begona hisobga ulab qo'ymasin.
        $c->send($c->t('link.confirm', [
            'name' => e($account->name),
            'email' => e($this->mask($account->email) ?? '—'),
        ]), ['inline_keyboard' => [[$c->button($c->t('yes'), 'link:y'), $c->button($c->t('no'), 'link:n')]]]);
    }

    public function confirmLink(BotContext $c, bool $yes): void
    {
        $state = $c->state();
        if (($state['flow'] ?? null) !== 'link') {
            $c->toast($c->t('outdated'), true);

            return;
        }

        $c->clearState();

        if (! $yes) {
            $c->show($c->t('cancelled'));

            return;
        }

        $account = $this->links->consume((string) $state['token'], TelegramLinkService::LINK);
        if (! $account) {
            $c->show($c->t('link.expired'));

            return;
        }

        try {
            $account = $this->links->link($account, (int) $c->user->telegram_id, $c->user->telegram_username);
        } catch (ValidationException) {
            $c->show($c->t('link.refused'));

            return;
        }

        $c->user = $account;
        Auth::setUser($account);

        if ($account->locale === null) {
            $account->forceFill(['locale' => app()->getLocale()])->save();
        }

        $c->show($c->t('link.done', ['name' => e($account->name)]));
        $c->send($c->t('welcome_choose'), $c->mainKeyboard());
    }

    public function disconnect(BotContext $c, bool $confirmed): void
    {
        if (! $confirmed) {
            $c->show($c->t('settings.confirm_disconnect'), [[$c->button($c->t('yes'), 'dc:y'), $c->button($c->t('no'), 'set')]]);

            return;
        }

        try {
            $c->clearState();
            $this->links->disconnect($c->user);
        } catch (ValidationException) {
            $c->show($c->t('link.refused'));

            return;
        }

        $c->show($c->t('settings.disconnected'));
    }

    /** "zafar@mail.uz" → "z***@mail.uz" */
    private function mask(?string $email): ?string
    {
        if ($email === null || ! str_contains($email, '@')) {
            return $email;
        }

        [$name, $domain] = explode('@', $email, 2);

        return mb_substr($name, 0, 1).'***@'.$domain;
    }
}
EOF

mkdir -p app/Services/Telegram/Bot
cat > app/Services/Telegram/Bot/BotContext.php <<'EOF'
<?php

namespace App\Services\Telegram\Bot;

use App\Models\TelegramSession;
use App\Models\User;
use App\Services\Telegram\BotApi;
use App\Services\Telegram\TelegramUrls;

/** Bitta update davomidagi holat va javob yuborish yordamchilari. */
class BotContext
{
    private bool $answered = false;

    public function __construct(
        public BotApi $api,
        public TelegramUrls $urls,
        public User $user,
        public int $chatId,
        public ?int $messageId = null,
        public ?string $callbackId = null,
        private bool $editable = false,
    ) {}

    /** @param  array<string, mixed>  $replace */
    public function t(string $key, array $replace = []): string
    {
        return (string) __('bot.'.$key, $replace);
    }

    /** @return array<string, mixed> */
    public function state(): array
    {
        return TelegramSession::query()->where('user_id', $this->user->id)->first()?->state ?? [];
    }

    /** @param  array<string, mixed>  $state */
    public function setState(array $state): void
    {
        TelegramSession::query()->updateOrCreate(['user_id' => $this->user->id], ['state' => $state]);
    }

    public function clearState(): void
    {
        TelegramSession::query()->where('user_id', $this->user->id)->delete();
    }

    /**
     * Ichki tugmali ekran: tugma bosilgan bo'lsa o'sha xabar yangilanadi, aks holda yangi xabar.
     *
     * @param  array<int, array<int, array<string, mixed>>>  $rows
     */
    public function show(string $text, array $rows = []): void
    {
        $markup = $rows === [] ? [] : ['inline_keyboard' => $rows];

        if ($this->editable && $this->messageId !== null) {
            $result = $this->api->editMessageText($this->chatId, $this->messageId, $text, $markup);
            if (($result['ok'] ?? false) || str_contains((string) ($result['description'] ?? ''), 'message is not modified')) {
                return;
            }
        }

        $this->api->sendMessage($this->chatId, $text, $markup);
    }

    /** @param  array<string, mixed>  $markup */
    public function send(string $text, array $markup = []): void
    {
        $this->api->sendMessage($this->chatId, $text, $markup);
    }

    /** @param  array<int, array<int, array<string, mixed>>>  $rows */
    public function photo(string $contents, string $filename, string $caption, array $rows): bool
    {
        return (bool) ($this->api->sendPhoto($this->chatId, $contents, $filename, $caption, ['inline_keyboard' => $rows])['ok'] ?? false);
    }

    /** @param  array<int, array<int, array<string, mixed>>>  $rows */
    public function updateButtons(array $rows): void
    {
        if ($this->messageId !== null && $this->callbackId !== null) {
            $this->api->call('editMessageReplyMarkup', [
                'chat_id' => $this->chatId,
                'message_id' => $this->messageId,
                'reply_markup' => ['inline_keyboard' => $rows],
            ]);
        }
    }

    /** Qisqa javob: tugma bosilganda tepada chiqadi, matnga javoban oddiy xabar. */
    public function toast(string $text, bool $alert = false): void
    {
        if ($this->callbackId !== null && ! $this->answered) {
            $this->answered = true;
            $this->api->answerCallback($this->callbackId, $text, $alert);

            return;
        }

        $this->send(e($text));
    }

    /** Telegram tugmadagi "soat" belgisini olib tashlash uchun har callback javobsiz qolmasin. */
    public function finish(): void
    {
        if ($this->callbackId !== null && ! $this->answered) {
            $this->answered = true;
            $this->api->answerCallback($this->callbackId);
        }
    }

    /** @return array<string, string> */
    public function button(string $text, string $data): array
    {
        return ['text' => $text, 'callback_data' => $data];
    }

    /** Mini App tugmasi (faqat HTTPS manzil bo'lsa). @return array<int, array<string, mixed>> */
    public function appRow(string $path = '', ?string $label = null): array
    {
        $url = $this->urls->app($path);

        return $this->urls->isPublic($url)
            ? [['text' => $label ?? $this->t('open_app'), 'web_app' => ['url' => $url]]]
            : [];
    }

    /** Pastdagi doimiy menyu. @return array<string, mixed> */
    public function mainKeyboard(): array
    {
        $rows = [];
        foreach ([['catalog', 'search'], ['cart', 'favorites'], ['orders', 'support'], ['profile', 'settings']] as $pair) {
            $rows[] = array_map(fn (string $key): array => ['text' => $this->t('menu.'.$key)], $pair);
        }

        return ['keyboard' => $rows, 'resize_keyboard' => true, 'is_persistent' => true];
    }

    /**
     * Vaqtinchalik klaviatura (telefon, joylashuv so'rash).
     *
     * @param  array<int, array<int, array<string, mixed>>>  $rows
     * @return array<string, mixed>
     */
    public function replyKeyboard(array $rows): array
    {
        $rows[] = [['text' => $this->t('cancel')]];

        return ['keyboard' => $rows, 'resize_keyboard' => true, 'one_time_keyboard' => true];
    }
}
EOF

mkdir -p app/Services/Telegram/Bot
cat > app/Services/Telegram/Bot/BotKernel.php <<'EOF'
<?php

namespace App\Services\Telegram\Bot;

use App\Models\User;
use App\Services\Telegram\BotApi;
use App\Services\Telegram\TelegramNotifier;
use App\Services\Telegram\TelegramUrls;
use App\Services\TelegramAuthService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Telegramdan kelgan har bir update shu yerdan tegishli ekranga yo'naltiriladi (webhook ham, polling ham). */
class BotKernel
{
    private const MENU = ['catalog', 'search', 'cart', 'favorites', 'orders', 'support', 'profile', 'settings'];

    public function __construct(
        private BotApi $api,
        private TelegramUrls $urls,
        private TelegramAuthService $telegram,
        private TelegramNotifier $notifier,
        private MenuScreen $menu,
        private CatalogScreen $catalog,
        private CartScreen $cart,
        private CheckoutFlow $checkout,
        private OrderScreen $orders,
        private AccountScreen $account,
        private SupportScreen $support,
    ) {}

    /** @param  array<string, mixed>  $update */
    public function handle(array $update): void
    {
        $callback = $update['callback_query'] ?? null;
        $message = $callback['message'] ?? $update['message'] ?? null;
        $from = $callback['from'] ?? $message['from'] ?? null;

        // Faqat shaxsiy chat: guruhda savat va buyurtmalar ko'rinib qolmasin.
        if (! is_array($message) || ! is_array($from) || ($message['chat']['type'] ?? '') !== 'private'
            || ! is_int($from['id'] ?? null) || ($from['is_bot'] ?? false)) {
            return;
        }

        // Telegram webhookni qayta yuborsa, ikkinchi marta bajarilmaydi.
        if (isset($update['update_id']) && ! Cache::add('tg:update:'.$update['update_id'], true, now()->addDay())) {
            return;
        }

        $chatId = (int) $message['chat']['id'];

        $language = substr((string) ($from['language_code'] ?? ''), 0, 2);

        try {
            $user = $this->telegram->userFor($from);
        } catch (ValidationException) {
            $this->refuse($chatId, (int) $from['id'], $language);

            return;
        }

        if ($user->locale === null && in_array($language, (array) config('telegram.locales'), true)) {
            $user->forceFill(['locale' => $language])->save();
        }

        $previous = app()->getLocale();
        app()->setLocale($this->notifier->locale($user));
        // Savat va sevimlilar servislari joriy foydalanuvchi bilan ishlaydi.
        Auth::setUser($user);

        $context = new BotContext(
            $this->api,
            $this->urls,
            $user,
            $chatId,
            $message['message_id'] ?? null,
            $callback['id'] ?? null,
            $callback !== null && isset($message['text']),
        );

        try {
            $callback !== null
                ? $this->callback($context, (string) ($callback['data'] ?? ''))
                : $this->message($context, $message);
        } catch (ValidationException $e) {
            $context->toast($this->errorText($context, $e), true);
        } catch (Throwable $e) {
            report($e);
            $context->send($context->t('error'));
        } finally {
            $context->finish();
            app()->setLocale($previous);
            Auth::forgetUser();
        }
    }

    /** O'chirilgan yoki xodim hisobi: bot orqali kirilmaydi. */
    private function refuse(int $chatId, int $telegramId, string $language): void
    {
        $locale = in_array($language, (array) config('telegram.locales'), true)
            ? $language
            : (string) config('telegram.default_locale');
        $active = User::query()->where('telegram_id', $telegramId)->where('is_active', true)->exists();

        $this->api->sendMessage($chatId, (string) __($active ? 'bot.staff' : 'bot.disabled', [], $locale));
    }

    /** @param  array<string, mixed>  $message */
    private function message(BotContext $c, array $message): void
    {
        $state = $c->state();
        $flow = $state['flow'] ?? null;

        if (isset($message['contact'])) {
            // Birovning kontaktini emas, faqat o'z raqamini qabul qilamiz.
            if ((int) ($message['contact']['user_id'] ?? 0) !== (int) $c->user->telegram_id) {
                $c->send($c->t('own_contact'));

                return;
            }
            $phone = '+'.ltrim((string) ($message['contact']['phone_number'] ?? ''), '+');
            match ($flow) {
                'checkout' => $this->checkout->input($c, $state, $phone),
                'profile' => $this->account->input($c, $state, $phone),
                'order' => $this->orders->input($c, $state, $phone),
                default => $this->menu->help($c),
            };

            return;
        }

        if (isset($message['location'])) {
            $flow === 'checkout'
                ? $this->checkout->location($c, $state, (float) $message['location']['latitude'], (float) $message['location']['longitude'])
                : $this->menu->help($c);

            return;
        }

        if (isset($message['photo'])) {
            $flow === 'photo'
                ? $this->account->photo($c, $message['photo'])
                : $c->send($c->t($flow === 'support' ? 'support.text_only' : 'help'));

            return;
        }

        $text = trim((string) ($message['text'] ?? ''));
        if ($text === '') {
            $this->menu->help($c);

            return;
        }

        if (str_starts_with($text, '/')) {
            $this->command($c, $text);

            return;
        }

        if ($this->isTranslation($text, 'cancel')) {
            $this->menu->cancel($c);

            return;
        }

        if ($flow === 'support' && $this->isTranslation($text, 'support.end')) {
            $this->support->close($c);

            return;
        }

        foreach (self::MENU as $key) {
            if ($this->isTranslation($text, 'menu.'.$key)) {
                $c->clearState();
                $this->open($c, $key);

                return;
            }
        }

        match ($flow) {
            'checkout' => $this->checkout->input($c, $state, $text),
            'profile' => $this->account->input($c, $state, $text),
            'order' => $this->orders->input($c, $state, $text),
            'review' => $this->catalog->reviewText($c, $state, $text),
            'support' => $this->support->message($c, $text),
            default => $this->menu->freeText($c, $text),
        };
    }

    private function command(BotContext $c, string $text): void
    {
        [$command, $argument] = array_pad(explode(' ', $text, 2), 2, '');
        $command = strtolower(explode('@', ltrim($command, '/'))[0]);
        $argument = trim($argument);

        if ($command === 'cancel') {
            $this->menu->cancel($c);

            return;
        }

        $c->clearState();

        match (true) {
            $command === 'start' && str_starts_with($argument, 'link_') => $this->account->askLink($c, substr($argument, 5)),
            $command === 'start' => $this->menu->start($c),
            $command === 'menu' => $this->menu->start($c),
            $command === 'search' && $argument !== '' => $this->catalog->search($c, $argument),
            in_array($command, self::MENU, true) => $this->open($c, $command),
            $command === 'website' => $this->account->website($c),
            default => $this->menu->help($c),
        };
    }

    private function open(BotContext $c, string $key): void
    {
        match ($key) {
            'catalog' => $this->catalog->categories($c),
            'search' => $this->catalog->askSearch($c),
            'cart' => $this->cart->cart($c),
            'favorites' => $this->cart->favorites($c),
            'orders' => $this->orders->index($c, 1),
            'support' => $this->support->open($c),
            'profile' => $this->account->profile($c),
            'settings' => $this->account->settings($c),
        };
    }

    /** callback_data: "amal:arg1:arg2" (64 baytgacha). */
    private function callback(BotContext $c, string $data): void
    {
        $parts = explode(':', $data);
        $action = array_shift($parts);
        $id = (int) ($parts[0] ?? 0);
        $arg = (string) ($parts[0] ?? '');
        $second = (string) ($parts[1] ?? '');

        match ($action) {
            'menu' => $this->menu->start($c),
            'cat' => $this->catalog->categories($c),
            'c' => $this->catalog->products($c, $arg, max(1, (int) $second)),
            'p' => $this->catalog->product($c, $id),
            'add' => $this->catalog->add($c, $id),
            'fav' => $this->catalog->toggleFavorite($c, $id),
            'soldout' => $c->toast($c->t('product.sold_out')),
            'rv' => $this->catalog->review($c, $id),
            'rvs' => $this->catalog->reviewStars($c, $id, (int) $second),
            'rvskip' => $this->catalog->reviewSkip($c),
            'rvl' => $this->catalog->myReviews($c),
            'rvd' => $this->catalog->deleteReview($c, $id),
            'cart' => $this->cart->cart($c),
            'ci' => $this->cart->quantity($c, $id, (int) $second),
            'cclr' => $this->cart->clear($c, $arg === 'y'),
            'favs' => $this->cart->favorites($c),
            'fa' => $this->cart->favoriteToCart($c, $id),
            'fd' => $this->cart->removeFavorite($c, $id),
            'fall' => $this->cart->moveAll($c),
            'co' => $this->checkout->button($c, $arg, $second),
            'orders' => $this->orders->index($c, max(1, $id)),
            'o' => $this->orders->show($c, $id),
            'oc' => $this->orders->askCancel($c, $id),
            'ocy' => $this->orders->cancel($c, $id),
            'or' => $this->orders->reorder($c, $id),
            'oe' => $this->orders->edit($c, $id, $second),
            'prof' => $this->account->profile($c),
            'pe' => $this->account->edit($c, $arg),
            'pd' => $this->account->erase($c, $arg),
            'pp' => $this->account->askPhoto($c),
            'ppd' => $this->account->removePhoto($c),
            'set' => $this->account->settings($c),
            'lang' => $this->account->language($c, $arg),
            'notif' => $this->account->toggleNotifications($c),
            'web' => $this->account->website($c),
            'link' => $this->account->confirmLink($c, $arg === 'y'),
            'dc' => $this->account->disconnect($c, $arg === 'y'),
            'support' => $this->support->open($c),
            'sx' => $this->support->close($c),
            default => null,
        };
    }

    /** Servislarning inglizcha xatolari botda foydalanuvchi tilida chiqadi. */
    private function errorText(BotContext $c, ValidationException $e): string
    {
        return $c->t(match ((string) array_key_first($e->errors())) {
            'variant_id', 'quantity' => 'product.no_stock',
            'cart' => 'cart.problem',
            'phone' => 'checkout.bad_phone',
            'city', 'address' => config('geocoding.require_pin') ? 'orders.address_pinned' : 'checkout.bad_address',
            'note' => 'checkout.long_note',
            'order' => 'orders.locked',
            'telegram' => 'link.refused',
            default => 'error',
        });
    }

    /** Matn shu kalitning istalgan tildagi tarjimasimi (eski klaviatura boshqa tilda qolishi mumkin). */
    private function isTranslation(string $text, string $key): bool
    {
        foreach ((array) config('telegram.locales') as $locale) {
            if ($text === __('bot.'.$key, [], $locale)) {
                return true;
            }
        }

        return false;
    }
}
EOF

mkdir -p app/Services/Telegram/Bot
cat > app/Services/Telegram/Bot/CartScreen.php <<'EOF'
<?php

namespace App\Services\Telegram\Bot;

use App\Services\CartService;
use App\Services\WishlistService;

/** Savat va sevimlilar (saytdagi bilan bir xil ma'lumot). */
class CartScreen
{
    public function __construct(private CartService $cartService, private WishlistService $wishlist) {}

    public function cart(BotContext $c): void
    {
        $cart = $this->cartService->summary();

        if ($cart['items'] === []) {
            $c->show($c->t('cart.empty'), [[$c->button($c->t('menu.catalog'), 'cat')]]);

            return;
        }

        $lines = [$c->t('cart.title')];
        $rows = [];

        // Telegram klaviaturasi cheklangan: bir ekranda 20 tagacha qator.
        foreach (array_slice($cart['items'], 0, 20) as $index => $item) {
            $number = $index + 1;
            $lines[] = "\n{$number}. <b>".e($item['name']).'</b> ('.e($item['variant']).")\n{$item['qty']} × \${$item['price']} = <b>\${$item['line_total']}</b>";
            $rows[] = [
                $c->button('➖', "ci:{$item['id']}:".($item['qty'] - 1)),
                $c->button("#{$number}: {$item['qty']}", 'p:'.$item['product_id']),
                $c->button('➕', "ci:{$item['id']}:".($item['qty'] + 1)),
                $c->button('🗑', "ci:{$item['id']}:0"),
            ];
        }

        $lines[] = "\n".$c->t('cart.subtotal', ['amount' => $cart['subtotal']]);
        if ($cart['tax_rate']) {
            $lines[] = $c->t('cart.tax', ['amount' => $cart['tax']]);
        }
        $lines[] = $cart['qualifies'] ? $c->t('cart.free') : $c->t('cart.remaining', ['amount' => $cart['remaining']]);
        $lines[] = $c->t('cart.total', ['amount' => $cart['total']]);

        $rows[] = [$c->button($c->t('cart.checkout'), 'co:start')];
        $rows[] = [$c->button($c->t('cart.clear'), 'cclr'), $c->button($c->t('menu.catalog'), 'cat')];
        if ($app = $c->appRow('cart')) {
            $rows[] = $app;
        }

        $c->show(implode("\n", $lines), $rows);
    }

    public function quantity(BotContext $c, int $variantId, int $qty): void
    {
        $this->cartService->set($variantId, $qty);
        $this->cart($c);
    }

    public function clear(BotContext $c, bool $confirmed): void
    {
        if (! $confirmed) {
            $c->show($c->t('cart.confirm_clear'), [[$c->button($c->t('yes'), 'cclr:y'), $c->button($c->t('no'), 'cart')]]);

            return;
        }

        $this->cartService->clear();
        $this->cart($c);
    }

    public function favorites(BotContext $c): void
    {
        $list = $this->wishlist->summary();

        if ($list['items'] === []) {
            $c->show($c->t('favorites.empty'), [[$c->button($c->t('menu.catalog'), 'cat')]]);

            return;
        }

        $lines = [$c->t('favorites.title')];
        $rows = [];
        foreach (array_slice($list['items'], 0, 20) as $index => $item) {
            $number = $index + 1;
            $lines[] = "\n{$number}. <b>".e($item['name']).'</b> ('.e($item['variant']).") — \${$item['price']}";
            $rows[] = [
                $c->button("#{$number} 👁", 'p:'.$item['id']),
                $item['variant_id'] ? $c->button('🛒', 'fa:'.$item['id']) : $c->button('⛔', 'soldout'),
                $c->button('🗑', 'fd:'.$item['id']),
            ];
        }

        $rows[] = [$c->button($c->t('favorites.move_all'), 'fall')];
        $rows[] = [$c->button($c->t('menu.cart'), 'cart'), $c->button($c->t('menu.catalog'), 'cat')];

        $c->show(implode("\n", $lines), $rows);
    }

    public function favoriteToCart(BotContext $c, int $productId): void
    {
        $item = collect($this->wishlist->summary()['items'])->firstWhere('id', $productId);

        if ($item && $item['variant_id']) {
            $this->cartService->add($item['variant_id'], 1);
            $c->toast($c->t('product.added', ['count' => $this->cartService->summary()['count']]));
        }
    }

    public function removeFavorite(BotContext $c, int $productId): void
    {
        $this->wishlist->remove($productId);
        $this->favorites($c);
    }

    public function moveAll(BotContext $c): void
    {
        $moved = $this->wishlist->moveAllToCart($this->cartService);
        $c->toast($c->t('favorites.moved', ['count' => $moved]));
        $this->cart($c);
    }
}
EOF

mkdir -p app/Services/Telegram/Bot
cat > app/Services/Telegram/Bot/CatalogScreen.php <<'EOF'
<?php

namespace App\Services\Telegram\Bot;

use App\Models\Category;
use App\Models\Comment;
use App\Models\Product;
use App\Models\WishlistItem;
use App\Services\CartService;
use App\Services\CommentService;
use App\Services\WishlistService;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Katalog, qidiruv, mahsulot kartasi va baholar. */
class CatalogScreen
{
    private const PER_PAGE = 6;

    public function __construct(
        private CartService $cart,
        private WishlistService $wishlist,
        private CommentService $comments,
    ) {}

    public function categories(BotContext $c): void
    {
        $rows = Category::query()->roots()->orderBy('name')->get(['id', 'name'])
            ->map(fn (Category $category) => $c->button($category->name, "c:{$category->id}:1"))
            ->chunk(2)
            ->map(fn ($chunk) => $chunk->values()->all())
            ->values()
            ->all();

        $rows[] = [$c->button($c->t('all_products'), 'c:a:1'), $c->button($c->t('deals'), 'c:d:1')];
        if ($app = $c->appRow()) {
            $rows[] = $app;
        }

        $c->show($c->t('choose_category'), $rows);
    }

    /** $filter: "a" hammasi, "d" chegirmalar, "s" qidiruv, raqam = kategoriya. */
    public function products(BotContext $c, string $filter, int $page): void
    {
        $query = Product::query()->active()->forCard()->has('activeVariants')->latest('id');
        $title = $c->t('all_products');

        if ($filter === 'd') {
            $query->whereHas('activeVariants', fn (Builder $q) => $q->where('discount_percentage', '>', 0));
            $title = $c->t('deals');
        } elseif ($filter === 's') {
            $search = (string) ($c->state()['query'] ?? '');
            if ($search === '') {
                $this->askSearch($c);

                return;
            }
            $query->where(fn (Builder $q) => $q->where('name', 'like', "%{$search}%")->orWhere('description', 'like', "%{$search}%"));
            $title = $c->t('search_results', ['query' => e($search)]);
        } elseif (ctype_digit($filter)) {
            $category = Category::query()->find((int) $filter);
            if (! $category) {
                $this->categories($c);

                return;
            }
            $query->whereIn('category_id', $category->branchIds());
            $title = e($category->name);
        }

        $total = (clone $query)->count();
        if ($total === 0) {
            $c->show($c->t('nothing_found'), [[$c->button($c->t('menu.catalog'), 'cat')]]);

            return;
        }

        $pages = (int) ceil($total / self::PER_PAGE);
        $page = min($page, $pages);

        $rows = $query->skip(($page - 1) * self::PER_PAGE)->take(self::PER_PAGE)->get()
            ->map(function (Product $product) use ($c) {
                $variant = $product->cardVariant();

                return [$c->button($product->name.' — $'.$variant->final_price.($variant->has_discount ? ' 🔥' : ''), 'p:'.$product->id)];
            })
            ->all();

        if ($pages > 1) {
            $rows[] = array_values(array_filter([
                $page > 1 ? $c->button('◀️', "c:{$filter}:".($page - 1)) : null,
                $c->button("{$page}/{$pages}", "c:{$filter}:{$page}"),
                $page < $pages ? $c->button('▶️', "c:{$filter}:".($page + 1)) : null,
            ]));
        }

        $rows[] = [$c->button($c->t('back_categories'), 'cat'), $c->button($c->t('menu.cart'), 'cart')];

        $c->show("<b>{$title}</b>", $rows);
    }

    public function askSearch(BotContext $c): void
    {
        $c->setState(['flow' => 'search']);
        $c->send($c->t('ask_search'));
    }

    public function search(BotContext $c, string $text): void
    {
        $c->setState(['flow' => 'search', 'query' => Str::of($text)->squish()->limit(60, '')->toString()]);
        $this->products($c, 's', 1);
    }

    public function product(BotContext $c, int $id): void
    {
        $product = $this->visible($c, $id);
        if (! $product) {
            return;
        }

        $lines = ['<b>'.e($product->name).'</b>'];
        if ($product->brand) {
            $lines[] = e($product->brand->name);
        }
        if ($product->rating_count > 0) {
            $lines[] = '⭐ '.number_format((float) $product->rating_avg, 1)." ({$product->rating_count})";
        }
        if ($product->description) {
            $lines[] = '';
            $lines[] = e(Str::limit($product->description, 500));
        }
        $lines[] = '';
        foreach ($product->activeVariants->sortBy(fn ($v) => (float) $v->final_price) as $variant) {
            $lines[] = e($variant->name).' — <b>$'.$variant->final_price.'</b>'
                .($variant->has_discount ? ' <s>$'.$variant->price.'</s>' : '');
        }

        $text = implode("\n", $lines);
        $rows = $this->productButtons($c, $product);

        $image = $product->images->sortByDesc('is_main')->first();
        $file = $image ? $this->imageContents($image->path) : null;

        if ($file !== null && $c->photo($file, basename($image->path), $text, $rows)) {
            return;
        }

        $c->show($text, $rows);
    }

    public function add(BotContext $c, int $variantId): void
    {
        $this->cart->add($variantId, 1);
        $c->toast($c->t('product.added', ['count' => $this->cart->summary()['count']]));
    }

    public function toggleFavorite(BotContext $c, int $productId): void
    {
        $product = $this->visible($c, $productId);
        if (! $product) {
            return;
        }

        $added = $this->wishlist->toggle($product);
        $c->toast($c->t($added ? 'product.saved' : 'product.unsaved'));
        $c->updateButtons($this->productButtons($c, $product));
    }

    public function review(BotContext $c, int $productId): void
    {
        $product = $this->visible($c, $productId);
        if (! $product) {
            return;
        }

        if ($this->comments->hasRated($c->user, $product)) {
            $c->toast($c->t('review.already'), true);

            return;
        }

        $stars = array_map(fn (int $n) => $c->button($n.' ⭐', "rvs:{$product->id}:{$n}"), range(1, 5));

        $c->send($c->t('review.rate', ['name' => e($product->name)]), ['inline_keyboard' => [$stars]]);
    }

    public function reviewStars(BotContext $c, int $productId, int $rating): void
    {
        if ($rating < 1 || $rating > 5 || ! $this->visible($c, $productId)) {
            return;
        }

        $c->setState(['flow' => 'review', 'product' => $productId, 'rating' => $rating]);
        $c->show($c->t('review.text', ['rating' => $rating]), [[$c->button($c->t('skip'), 'rvskip')]]);
    }

    /** @param  array<string, mixed>  $state */
    public function reviewText(BotContext $c, array $state, string $text): void
    {
        $product = $this->visible($c, (int) ($state['product'] ?? 0));
        $c->clearState();
        if (! $product) {
            return;
        }

        try {
            $this->comments->add($c->user, $product, Str::limit($text, CommentService::MAX_LENGTH, ''), (int) $state['rating']);
            $c->send($c->t('review.thanks'), $c->mainKeyboard());
        } catch (DomainException) {
            $c->send($c->t('review.already'), $c->mainKeyboard());
        }
    }

    public function reviewSkip(BotContext $c): void
    {
        $state = $c->state();
        if (($state['flow'] ?? null) !== 'review') {
            $c->toast($c->t('outdated'));

            return;
        }

        $this->reviewText($c, $state, '');
    }

    public function myReviews(BotContext $c): void
    {
        $reviews = Comment::query()
            ->where('user_id', $c->user->id)
            ->where('commentable_type', (new Product)->getMorphClass())
            ->with('commentable')
            ->latest('id')
            ->limit(10)
            ->get();

        $lines = [$c->t('review.mine')];
        $rows = [];
        foreach ($reviews->values() as $index => $review) {
            $number = $index + 1;
            $stars = $review->rating ? str_repeat('⭐', $review->rating) : '💬';
            $lines[] = "\n{$number}. <b>".e($review->commentable?->name ?? '—')."</b> {$stars}"
                .($review->body !== '' ? "\n".e(Str::limit($review->body, 200)) : '');
            $rows[] = [$c->button($c->t('delete')." #{$number}", 'rvd:'.$review->id)];
        }

        if ($reviews->isEmpty()) {
            $lines[] = "\n".$c->t('review.none');
        }

        $rows[] = [$c->button($c->t('back'), 'prof')];

        $c->show(implode("\n", $lines), $rows);
    }

    public function deleteReview(BotContext $c, int $commentId): void
    {
        $review = Comment::query()->where('user_id', $c->user->id)->find($commentId);
        if ($review) {
            $this->comments->delete($review);
            $c->toast($c->t('deleted'));
        }

        $this->myReviews($c);
    }

    private function visible(BotContext $c, int $id): ?Product
    {
        $product = Product::query()->active()->with(['brand', 'images', 'activeVariants'])->find($id);

        if (! $product || $product->activeVariants->isEmpty()) {
            $c->toast($c->t('product.unavailable'), true);

            return null;
        }

        return $product;
    }

    /** @return array<int, array<int, array<string, mixed>>> */
    private function productButtons(BotContext $c, Product $product): array
    {
        $rows = $product->activeVariants
            ->sortBy(fn ($v) => (float) $v->final_price)
            ->map(fn ($v) => [(float) $v->stock >= 1
                ? $c->button("➕ {$v->name} — \${$v->final_price}", 'add:'.$v->id)
                : $c->button("⛔ {$v->name} — ".$c->t('product.sold_out'), 'soldout')])
            ->values()
            ->all();

        $saved = WishlistItem::query()
            ->where('user_id', $c->user->id)->where('product_id', $product->id)->exists();

        $rows[] = [
            $c->button($c->t($saved ? 'product.unsave' : 'product.save'), 'fav:'.$product->id),
            $c->button($c->t('product.review'), 'rv:'.$product->id),
        ];
        $rows[] = [$c->button($c->t('menu.cart'), 'cart'), $c->button($c->t('menu.catalog'), 'cat')];
        if ($app = $c->appRow('products/'.$product->slug)) {
            $rows[] = $app;
        }

        return $rows;
    }

    /** Rasm faylining mazmuni (Telegram SVG ni qabul qilmaydi). */
    private function imageContents(string $path): ?string
    {
        if (! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return null;
        }

        if (str_starts_with($path, 'foodmart/')) {
            $file = public_path($path);

            return is_file($file) ? (string) file_get_contents($file) : null;
        }

        $disk = Storage::disk('public');

        return $disk->exists($path) ? $disk->get($path) : null;
    }
}
EOF

mkdir -p app/Services/Telegram/Bot
cat > app/Services/Telegram/Bot/CheckoutFlow.php <<'EOF'
<?php

namespace App\Services\Telegram\Bot;

use App\Models\Order;
use App\Services\CartService;
use App\Services\OrderService;
use App\Support\DeliveryAddress;
use App\Support\Money;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Botda buyurtma berish: ism → telefon → shahar → ko'cha → joylashuv → yetkazish → to'lov → izoh → tasdiq.
 * Buyurtma saytdagi bilan bitta OrderService orqali yaratiladi.
 */
class CheckoutFlow
{
    public function __construct(
        private CartService $cart,
        private OrderService $orders,
        private OrderScreen $orderScreen,
        private CartScreen $cartScreen,
    ) {}

    /** "co:..." tugmalari. */
    public function button(BotContext $c, string $action, string $value): void
    {
        if ($action === 'start') {
            $this->start($c);

            return;
        }

        $state = $c->state();
        if (($state['flow'] ?? null) !== 'checkout') {
            $c->toast($c->t('outdated'), true);

            return;
        }

        $step = $state['step'] ?? '';

        match (true) {
            $action === 'saved' && $step === 'choose' => $this->useSaved($c),
            $action === 'new' && $step === 'choose' => $this->ask($c, 'name', []),
            $action === 'name' && $step === 'name' => $this->input($c, $state, (string) $c->user->name),
            $action === 'method' && $step === 'delivery' => $this->method($c, $state, $value),
            $action === 'pay' && $step === 'payment' => $this->payment($c, $state, $value),
            $action === 'skip' && $step === 'note' => $this->confirm($c, $state['data'] ?? []),
            $action === 'place' && $step === 'confirm' => $this->place($c, $state['data'] ?? []),
            $action === 'cancel' => $this->cancel($c),
            default => $c->toast($c->t('outdated'), true),
        };
    }

    public function start(BotContext $c): void
    {
        if ($this->cart->summary()['items'] === []) {
            $this->cartScreen->cart($c);

            return;
        }

        $last = $this->lastOrder($c);

        if (! $last) {
            $this->ask($c, 'name', []);

            return;
        }

        $c->setState(['flow' => 'checkout', 'step' => 'choose', 'data' => []]);
        $c->send($c->t('checkout.saved', [
            'name' => e((string) $last->customer_name),
            'phone' => e((string) $last->phone),
            'address' => e((string) $last->address),
        ]), ['inline_keyboard' => [
            [$c->button($c->t('checkout.use_saved'), 'co:saved')],
            [$c->button($c->t('checkout.new'), 'co:new'), $c->button($c->t('cancel'), 'co:cancel')],
        ]]);
    }

    /** @param  array<string, mixed>  $state */
    public function input(BotContext $c, array $state, string $text): void
    {
        $data = $state['data'] ?? [];
        $text = Str::squish($text);

        switch ($state['step'] ?? '') {
            case 'name':
                if (mb_strlen($text) < 2 || mb_strlen($text) > 120) {
                    $c->send($c->t('checkout.bad_name'));

                    return;
                }
                $this->ask($c, 'phone', ['name' => $text] + $data);
                break;

            case 'phone':
                if (! $this->validPhone($text)) {
                    $c->send($c->t('checkout.bad_phone'));

                    return;
                }
                $this->ask($c, 'city', ['phone' => $text] + $data);
                break;

            case 'city':
                if (mb_strlen($text) < 2 || mb_strlen($text) > 50) {
                    $c->send($c->t('checkout.bad_city'));

                    return;
                }
                $this->ask($c, 'address', ['city' => $text] + $data);
                break;

            case 'address':
                if (mb_strlen($text) < 3 || mb_strlen($text) > 150) {
                    $c->send($c->t('checkout.bad_address'));

                    return;
                }
                $this->ask($c, 'location', ['address' => $text] + $data);
                break;

            case 'location':
                if (! config('geocoding.require_pin') && $this->isSkip($text)) {
                    $this->askDelivery($c, $data);

                    return;
                }
                $c->send($c->t('checkout.send_location'));
                break;

            case 'note':
                if (mb_strlen($text) > 1000) {
                    $c->send($c->t('checkout.long_note'));

                    return;
                }
                $this->confirm($c, ['note' => $text] + $data);
                break;

            default:
                $c->send($c->t('checkout.use_buttons'));
        }
    }

    /** @param  array<string, mixed>  $state */
    public function location(BotContext $c, array $state, float $lat, float $lng): void
    {
        if (($state['step'] ?? '') !== 'location' || abs($lat) > 90 || abs($lng) > 180) {
            $c->send($c->t('checkout.use_buttons'));

            return;
        }

        $this->askDelivery($c, ['delivery_lat' => round($lat, 7), 'delivery_lng' => round($lng, 7)] + ($state['data'] ?? []));
    }

    /** @param  array<string, mixed>  $data */
    private function ask(BotContext $c, string $step, array $data): void
    {
        $c->setState(['flow' => 'checkout', 'step' => $step, 'data' => $data]);

        if ($step === 'name') {
            $c->send($c->t('checkout.ask_name'), ['inline_keyboard' => [
                [$c->button('👤 '.Str::limit((string) $c->user->name, 40), 'co:name')],
                [$c->button($c->t('cancel'), 'co:cancel')],
            ]]);

            return;
        }

        $rows = [];
        if ($step === 'phone') {
            $rows[] = [['text' => $c->t('share_phone'), 'request_contact' => true]];
            if (filled($c->user->phone)) {
                $rows[] = [['text' => (string) $c->user->phone]];
            }
        }
        if ($step === 'location') {
            $rows[] = [['text' => $c->t('checkout.share_location'), 'request_location' => true]];
            if (! config('geocoding.require_pin')) {
                $rows[] = [['text' => $c->t('skip')]];
            }
        }

        $c->send($c->t('checkout.ask_'.$step), $c->replyKeyboard($rows));
    }

    private function useSaved(BotContext $c): void
    {
        $last = $this->lastOrder($c);
        if (! $last) {
            $this->ask($c, 'name', []);

            return;
        }

        $data = [
            'name' => $last->customer_name ?: $c->user->name,
            'phone' => $last->phone,
            'city' => $last->delivery_city,
            'address' => $last->delivery_street,
            'saved' => array_filter($last->only(Order::DELIVERY_FIELDS), fn ($value) => $value !== null),
        ];

        if (config('geocoding.require_pin') && ! $last->hasLocation()) {
            $this->ask($c, 'location', $data);

            return;
        }

        $this->askDelivery($c, $data);
    }

    /** @param  array<string, mixed>  $data */
    private function askDelivery(BotContext $c, array $data): void
    {
        $c->setState(['flow' => 'checkout', 'step' => 'delivery', 'data' => $data]);
        // Vaqtinchalik klaviatura o'rniga asosiy menyu qaytadi.
        $c->send($c->t('checkout.noted'), $c->mainKeyboard());

        $rows = [];
        foreach (array_keys((array) config('shop.delivery_methods')) as $key) {
            $fee = $this->fee($key);
            $rows[] = [$c->button(Labels::delivery($key).' — '.($fee === 0 ? $c->t('free') : '$'.Money::format($fee)), 'co:method:'.$key)];
        }

        $c->send($c->t('checkout.ask_delivery'), ['inline_keyboard' => $rows]);
    }

    /** @param  array<string, mixed>  $state */
    private function method(BotContext $c, array $state, string $key): void
    {
        if (! array_key_exists($key, (array) config('shop.delivery_methods'))) {
            return;
        }

        $c->setState(['flow' => 'checkout', 'step' => 'payment', 'data' => ['delivery_method' => $key] + ($state['data'] ?? [])]);

        $rows = array_map(
            fn (string $payment) => [$c->button(Labels::payment($payment), 'co:pay:'.$payment)],
            array_keys((array) config('shop.payment_methods')),
        );

        $c->show($c->t('checkout.ask_payment'), $rows);
    }

    /** @param  array<string, mixed>  $state */
    private function payment(BotContext $c, array $state, string $key): void
    {
        if (! array_key_exists($key, (array) config('shop.payment_methods'))) {
            return;
        }

        $c->setState(['flow' => 'checkout', 'step' => 'note', 'data' => ['payment_method' => $key] + ($state['data'] ?? [])]);
        $c->show($c->t('checkout.ask_note'), [[$c->button($c->t('skip'), 'co:skip')]]);
    }

    /** @param  array<string, mixed>  $data */
    private function confirm(BotContext $c, array $data): void
    {
        $cart = $this->cart->summary();
        if ($cart['items'] === []) {
            $c->clearState();
            $this->cartScreen->cart($c);

            return;
        }

        $c->setState(['flow' => 'checkout', 'step' => 'confirm', 'data' => $data]);

        $fee = $this->fee($data['delivery_method']);
        $tax = (int) round($cart['subtotal_cents'] * (float) config('shop.tax_rate'));
        $items = collect($cart['items'])
            ->map(fn (array $item) => '• '.e($item['name']).' ('.e($item['variant']).') × '.$item['qty'].' = $'.$item['line_total'])
            ->implode("\n");

        $c->send($c->t('checkout.confirm', [
            'items' => $items,
            'name' => e($data['name']),
            'phone' => e($data['phone']),
            'address' => e(DeliveryAddress::format($this->addressParts($data))),
            'delivery' => e(Labels::delivery($data['delivery_method'])),
            'payment' => e(Labels::payment($data['payment_method'])),
            'fee' => Money::format($fee),
            'total' => Money::format($cart['subtotal_cents'] + $tax + $fee),
        ]), ['inline_keyboard' => [[
            $c->button($c->t('checkout.place'), 'co:place'),
            $c->button($c->t('cancel'), 'co:cancel'),
        ]]]);
    }

    /** @param  array<string, mixed>  $data */
    private function place(BotContext $c, array $data): void
    {
        // Tugma ikki marta tez bosilsa bitta buyurtma yaratiladi.
        $lock = Cache::lock('tg-checkout:'.$c->user->id, 15);
        if (! $lock->get()) {
            return;
        }

        try {
            if (($c->state()['step'] ?? '') !== 'confirm') {
                return;
            }

            $delivery = array_merge($data['saved'] ?? [], array_filter([
                'delivery_lat' => $data['delivery_lat'] ?? null,
                'delivery_lng' => $data['delivery_lng'] ?? null,
            ], fn ($value) => $value !== null), [
                'delivery_city' => $data['city'],
                'delivery_street' => $data['address'],
            ]);

            $order = $this->orders->place($c->user, [
                'name' => $data['name'],
                'phone' => $data['phone'],
                'address' => DeliveryAddress::format($this->addressParts($data)),
                'delivery_method' => $data['delivery_method'],
                'payment_method' => $data['payment_method'],
                'note' => $data['note'] ?? null,
                'delivery' => $delivery,
            ]);

            $c->clearState();

            if (blank($c->user->phone)) {
                $c->user->update(['phone' => $data['phone']]);
            }

            $c->show($c->t('checkout.done', ['number' => $order->number]), [[$c->button($c->t('orders.open'), 'o:'.$order->id)]]);

            // Xabarnoma o'chiq bo'lsa buyurtma tafsiloti shu yerda ko'rsatiladi.
            if (! $c->user->telegram_notifications) {
                $c->send($c->t('checkout.thanks'), $c->mainKeyboard());
            }
        } finally {
            $lock->release();
        }
    }

    private function cancel(BotContext $c): void
    {
        $c->clearState();
        $c->send($c->t('cancelled'), $c->mainKeyboard());
    }

    private function lastOrder(BotContext $c): ?Order
    {
        return $c->user->orders()
            ->whereNotNull('delivery_city')
            ->whereNotNull('delivery_street')
            ->whereNotNull('phone')
            ->latest('id')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function addressParts(array $data): array
    {
        $saved = $data['saved'] ?? [];

        return [
            'city' => $data['city'],
            'address' => $data['address'],
            'house_number' => $saved['delivery_house_number'] ?? null,
            'apartment' => $saved['delivery_apartment'] ?? null,
            'entrance' => $saved['delivery_entrance'] ?? null,
            'floor' => $saved['delivery_floor'] ?? null,
            'district' => $saved['delivery_district'] ?? null,
        ];
    }

    private function fee(string $method): int
    {
        $subtotal = $this->cart->summary()['subtotal_cents'];

        return $subtotal >= Money::cents(config('shop.free_delivery_from'))
            ? 0
            : Money::cents(config("shop.delivery_methods.{$method}.fee"));
    }

    private function validPhone(string $phone): bool
    {
        return mb_strlen($phone) >= 7 && mb_strlen($phone) <= 32 && preg_match('/^[0-9+()\-\s]+$/', $phone) === 1;
    }

    private function isSkip(string $text): bool
    {
        foreach ((array) config('telegram.locales') as $locale) {
            if ($text === __('bot.skip', [], $locale)) {
                return true;
            }
        }

        return false;
    }
}
EOF

mkdir -p app/Services/Telegram/Bot
cat > app/Services/Telegram/Bot/Labels.php <<'EOF'
<?php

namespace App\Services\Telegram\Bot;

use Illuminate\Support\Facades\Lang;

/** config/shop.php dagi nomlarning tarjimasi (tarjima bo'lmasa configdagi nom). */
final class Labels
{
    public static function delivery(string $key): string
    {
        return self::translate('delivery', $key, (string) (config("shop.delivery_methods.{$key}.name") ?? $key));
    }

    public static function payment(string $key): string
    {
        return self::translate('payment', $key, (string) (config("shop.payment_methods.{$key}.name") ?? $key));
    }

    private static function translate(string $group, string $key, string $fallback): string
    {
        return Lang::has("bot.{$group}.{$key}") ? (string) __("bot.{$group}.{$key}") : $fallback;
    }
}
EOF

mkdir -p app/Services/Telegram/Bot
cat > app/Services/Telegram/Bot/MenuScreen.php <<'EOF'
<?php

namespace App\Services\Telegram\Bot;

/** Salomlashish, asosiy menyu va oddiy matnga javob. */
class MenuScreen
{
    public function __construct(private CatalogScreen $catalog) {}

    public function start(BotContext $c): void
    {
        $c->clearState();

        $c->send($this->greeting($c)."\n\n".$c->t('welcome'), $c->mainKeyboard());

        $rows = array_values(array_filter([
            $c->appRow(),
            [$c->button($c->t('menu.catalog'), 'cat'), $c->button($c->t('deals'), 'c:d:1')],
            [$c->button($c->t('website'), 'web')],
        ]));

        if ($c->user->isTelegramPlaceholder()) {
            $c->send($c->t('welcome_choose')."\n\n".$c->t('link_hint'), ['inline_keyboard' => $rows]);
        } else {
            $c->send($c->t('welcome_choose'), ['inline_keyboard' => $rows]);
        }
    }

    public function help(BotContext $c): void
    {
        $c->send($c->t('help'), $c->mainKeyboard());
    }

    public function cancel(BotContext $c): void
    {
        $c->clearState();
        $c->send($c->t('cancelled'), $c->mainKeyboard());
    }

    /** Holatsiz yozilgan matn: salomga salom, rahmatga javob, qolganiga qidiruv. */
    public function freeText(BotContext $c, string $text): void
    {
        if (preg_match('/^(ass?alomu?( alaykum)?|salom|привет|здравствуй(те)?|hello|hi|hey)(?!\p{L})/iu', $text)) {
            $c->send($this->greeting($c)."\n".$c->t('how_help'), $c->mainKeyboard());

            return;
        }

        if (preg_match('/^(rahmat|raxmat|спасибо|thanks|thank you)(?!\p{L})/iu', $text)) {
            $c->send($c->t('you_are_welcome'), $c->mainKeyboard());

            return;
        }

        if (mb_strlen($text) < 2) {
            $this->help($c);

            return;
        }

        $this->catalog->search($c, $text);
    }

    private function greeting(BotContext $c): string
    {
        $hour = (int) now()->setTimezone((string) config('support.hours.timezone', 'Asia/Tashkent'))->format('G');
        $part = match (true) {
            $hour >= 5 && $hour < 11 => 'morning',
            $hour >= 11 && $hour < 18 => 'day',
            $hour >= 18 && $hour < 23 => 'evening',
            default => 'night',
        };

        return $c->t('greeting.'.$part, ['name' => e($c->user->name)]);
    }
}
EOF

mkdir -p app/Services/Telegram/Bot
cat > app/Services/Telegram/Bot/OrderScreen.php <<'EOF'
<?php

namespace App\Services\Telegram\Bot;

use App\Models\Order;
use App\Services\OrderService;

/** Buyurtmalar: ro'yxat, tafsilot, bekor qilish, qayta buyurtma, ma'lumotni o'zgartirish. */
class OrderScreen
{
    private const PER_PAGE = 5;

    private const EDITABLE = ['phone', 'address', 'note'];

    public function __construct(private OrderService $orders) {}

    public function index(BotContext $c, int $page): void
    {
        $total = $c->user->orders()->count();

        if ($total === 0) {
            $c->show($c->t('orders.empty'), [[$c->button($c->t('menu.catalog'), 'cat')]]);

            return;
        }

        $pages = (int) ceil($total / self::PER_PAGE);
        $page = min($page, $pages);

        $rows = $c->user->orders()->latest('id')->skip(($page - 1) * self::PER_PAGE)->take(self::PER_PAGE)->get()
            ->map(fn (Order $order) => [$c->button(
                "{$order->number} · \${$order->total_price} · ".$c->t('status.'.$order->status->value),
                'o:'.$order->id,
            )])
            ->all();

        if ($pages > 1) {
            $rows[] = array_values(array_filter([
                $page > 1 ? $c->button('◀️', 'orders:'.($page - 1)) : null,
                $c->button("{$page}/{$pages}", "orders:{$page}"),
                $page < $pages ? $c->button('▶️', 'orders:'.($page + 1)) : null,
            ]));
        }

        if ($app = $c->appRow('orders')) {
            $rows[] = $app;
        }

        $c->show($c->t('orders.title'), $rows);
    }

    public function show(BotContext $c, int $id): void
    {
        $order = $this->own($c, $id);
        if (! $order) {
            return;
        }

        $lines = [
            "<b>{$order->number}</b> — ".$c->t('status.'.$order->status->value),
            $order->created_at->setTimezone((string) config('support.hours.timezone', 'Asia/Tashkent'))->format('d.m.Y H:i'),
            '',
        ];
        foreach ($order->items()->get() as $item) {
            $lines[] = '• '.e($item->product_name).' ('.e((string) $item->variant_name).') × '.(int) $item->quantity
                .' = $'.number_format((float) $item->price * (float) $item->quantity, 2, '.', '');
        }
        $lines[] = '';
        $lines[] = $c->t('cart.subtotal', ['amount' => $order->subtotal]);
        $lines[] = $c->t('orders.fee', ['amount' => $order->delivery_fee]);
        $lines[] = $c->t('cart.total', ['amount' => $order->total_price]);
        $lines[] = '';
        $lines[] = '👤 '.e((string) $order->customer_name);
        $lines[] = '📱 '.e((string) $order->phone);
        $lines[] = '📍 '.e((string) $order->address);
        if ($order->delivery_method) {
            $lines[] = '🚚 '.e(Labels::delivery($order->delivery_method));
        }
        if ($order->payment_method) {
            $lines[] = '💳 '.e(Labels::payment($order->payment_method));
        }
        if ($order->note) {
            $lines[] = '📝 '.e($order->note);
        }

        $rows = [];
        if ($order->isCancellableByCustomer()) {
            $rows[] = array_map(fn (string $field) => $c->button($c->t('orders.edit.'.$field), "oe:{$order->id}:{$field}"), self::EDITABLE);
            $rows[] = [$c->button($c->t('orders.cancel'), 'oc:'.$order->id)];
        }
        $rows[] = [$c->button($c->t('orders.reorder'), 'or:'.$order->id), $c->button($c->t('back'), 'orders:1')];
        if ($app = $c->appRow('orders/'.$order->id)) {
            $rows[] = $app;
        }

        $c->show(implode("\n", $lines), $rows);
    }

    public function askCancel(BotContext $c, int $id): void
    {
        $order = $this->own($c, $id);
        if ($order) {
            $c->show($c->t('orders.confirm_cancel', ['number' => $order->number]), [
                [$c->button($c->t('yes'), 'ocy:'.$order->id), $c->button($c->t('no'), 'o:'.$order->id)],
            ]);
        }
    }

    public function cancel(BotContext $c, int $id): void
    {
        $order = $this->own($c, $id);
        if (! $order) {
            return;
        }

        if (! $order->isCancellableByCustomer()) {
            $c->toast($c->t('orders.locked'), true);
        } else {
            $order->cancel();
            $c->toast($c->t('orders.cancelled', ['number' => $order->number]));
        }

        $this->show($c, $id);
    }

    public function reorder(BotContext $c, int $id): void
    {
        $order = $this->own($c, $id);
        if (! $order) {
            return;
        }

        $added = $this->orders->reorder($order);
        $c->toast($c->t($added > 0 ? 'orders.reordered' : 'orders.unavailable', ['count' => $added]), $added === 0);

        if ($added > 0) {
            $c->send($c->t('orders.reordered', ['count' => $added]), ['inline_keyboard' => [[$c->button($c->t('menu.cart'), 'cart')]]]);
        }
    }

    public function edit(BotContext $c, int $id, string $field): void
    {
        $order = $this->own($c, $id);
        if (! $order || ! in_array($field, self::EDITABLE, true)) {
            return;
        }

        if (! $order->isCancellableByCustomer()) {
            $c->toast($c->t('orders.locked'), true);

            return;
        }

        $c->setState(['flow' => 'order', 'order' => $order->id, 'field' => $field]);

        $rows = $field === 'phone' ? [[['text' => $c->t('share_phone'), 'request_contact' => true]]] : [];
        $c->send($c->t('orders.ask.'.$field), $c->replyKeyboard($rows));
    }

    /** @param  array<string, mixed>  $state */
    public function input(BotContext $c, array $state, string $text): void
    {
        $order = $this->own($c, (int) ($state['order'] ?? 0));
        if (! $order) {
            $c->clearState();

            return;
        }

        if (! $order->isCancellableByCustomer()) {
            $c->clearState();
            $c->send($c->t('orders.locked'), $c->mainKeyboard());

            return;
        }

        $field = (string) ($state['field'] ?? '');
        $data = [];

        if ($field === 'phone') {
            $data['phone'] = $text;
        } elseif ($field === 'note') {
            $data['note'] = $text === '-' ? null : $text;
        } else {
            [$city, $street] = array_pad(array_map('trim', explode(',', $text, 2)), 2, '');
            if ($city === '' || $street === '') {
                $c->send($c->t('orders.ask.address'));

                return;
            }
            $data = ['city' => $city, 'address' => $street];
        }

        // Xato bo'lsa ValidationException chiqadi va holat saqlanib, qayta so'raladi.
        $this->orders->updateDelivery($order, $data);

        $c->clearState();
        $c->send($c->t('saved'), $c->mainKeyboard());
        $this->show($c, $order->id);
    }

    /** Boshqa odamning buyurtmasi hech qachon ko'rinmaydi. */
    private function own(BotContext $c, int $id): ?Order
    {
        $order = $c->user->orders()->find($id);

        if (! $order) {
            $c->toast($c->t('orders.not_found'), true);
        }

        return $order;
    }
}
EOF

mkdir -p app/Services/Telegram/Bot
cat > app/Services/Telegram/Bot/SupportScreen.php <<'EOF'
<?php

namespace App\Services\Telegram\Bot;

use App\Enums\SenderType;
use App\Services\SupportChatService;
use Illuminate\Support\Str;

/** Support: botdagi xabarlar admin paneldagi "Support inbox" ga tushadi, javob botga qaytadi. */
class SupportScreen
{
    public function __construct(private SupportChatService $chat) {}

    public function open(BotContext $c): void
    {
        $c->setState(['flow' => 'support']);

        $lines = [$c->t('support.intro')];
        $conversation = $this->chat->findOpen($c->user, null);

        if ($conversation) {
            $lines[] = '';
            foreach ($this->chat->latest($conversation)->take(-6) as $message) {
                $who = $c->t('support.from.'.$message->sender_type->value);
                $lines[] = "<b>{$who}:</b> ".e(Str::limit($message->body, 300));
            }
            $this->chat->markRead($conversation, SenderType::Customer);
        }

        $c->send(implode("\n", $lines), ['keyboard' => [[['text' => $c->t('support.end')]], [['text' => $c->t('menu.catalog')], ['text' => $c->t('menu.orders')]]], 'resize_keyboard' => true]);
    }

    public function message(BotContext $c, string $text): void
    {
        $max = (int) config('support.max_length');
        if (mb_strlen($text) > $max) {
            $c->send($c->t('support.too_long', ['max' => $max]));

            return;
        }

        $conversation = $this->chat->openOrCreate($c->user, null);
        $this->chat->send($conversation, $text, SenderType::Customer, $c->user->id);
        $c->send($c->t('support.sent'));
    }

    public function close(BotContext $c): void
    {
        $conversation = $this->chat->findOpen($c->user, null);
        if ($conversation) {
            $this->chat->close($conversation);
        }

        $c->clearState();
        $c->send($c->t('support.closed'), $c->mainKeyboard());
    }
}
EOF

rm app/Services/TelegramBot/BotContext.php
rm app/Services/TelegramBot/BotHandler.php
rm app/Services/TelegramBot/BotRouter.php
rm app/Services/TelegramBot/Handlers/SettingsHandler.php
rm app/Services/TelegramBot/Handlers/StartHandler.php
rm app/Services/TelegramBot/HandlesText.php
rm app/Services/TelegramBot/Kb.php
rm app/Services/TelegramBot/TelegramBotClient.php
mkdir -p database/migrations
cat > database/migrations/2026_12_05_100001_create_telegram_sessions_table.php <<'EOF'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Bot suhbatining joriy qadami (masalan buyurtma rasmiylashtirish).
        Schema::create('telegram_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->json('state')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_sessions');
    }
};
EOF

mkdir -p lang/en
cat > lang/en/bot.php <<'EOF'
<?php

return [
    'description' => 'Hello! 👋 This is the shop bot: browse products, place orders and follow their status right here. Press Start to begin.',
    'disabled' => "This account is disabled.",
    'staff' => "Staff and partner accounts do not use the bot. Sign in on the website with email and password.",
    'commands' => [
        'start' => 'Start',
        'catalog' => 'Catalog',
        'search' => 'Search products',
        'cart' => 'Cart',
        'favorites' => 'Favorites',
        'orders' => 'My orders',
        'profile' => 'Profile',
        'settings' => 'Settings',
        'support' => 'Chat with support',
        'website' => 'Sign in to the website',
        'help' => 'Help',
        'cancel' => 'Cancel',
    ],
    'menu' => [
        'catalog' => '🛍 Catalog',
        'search' => '🔎 Search',
        'cart' => '🛒 Cart',
        'favorites' => '❤️ Favorites',
        'orders' => '📦 My orders',
        'support' => '💬 Support',
        'profile' => '👤 Profile',
        'settings' => '⚙️ Settings',
    ],
    'greeting' => [
        'morning' => 'Good morning, <b>:name</b>! ☀️',
        'day' => 'Hello, <b>:name</b>! 👋',
        'evening' => 'Good evening, <b>:name</b>! 🌆',
        'night' => 'Good night, <b>:name</b>! 🌙',
    ],
    'welcome' => 'Welcome to our shop. Pick a section from the menu below.',
    'welcome_choose' => 'Where shall we start?',
    'how_help' => 'How can I help you?',
    'you_are_welcome' => 'You are welcome! 😊',
    'link_hint' => '🔗 Have a website account? Sign in on the website → Settings → Telegram → Connect. Then the website, bot and Mini App become one account.',
    'help' => "Pick a section from the menu or type a product name.\n\n/catalog — catalog\n/cart — cart\n/orders — orders\n/favorites — favorites\n/profile — profile\n/settings — settings\n/support — support\n/website — sign in to the website\n/cancel — cancel",
    'open_app' => '🛍 Open the shop',
    'website' => '🌐 Open the website',
    'deals' => '🔥 Deals',
    'cancel' => '❌ Cancel',
    'cancelled' => 'Cancelled.',
    'skip' => '⏭ Skip',
    'yes' => '✅ Yes',
    'no' => '↩️ No',
    'back' => '⬅️ Back',
    'delete' => '🗑 Delete',
    'deleted' => 'Deleted.',
    'saved' => '✅ Saved.',
    'free' => 'free',
    'outdated' => 'This button is outdated. Open the section again from the menu.',
    'error' => 'Something went wrong. Please try again a bit later.',
    'own_contact' => 'Please send your own phone number.',
    'share_phone' => '📱 Send my number',
    'choose_category' => "<b>Choose a category</b>\nOr type a product name to search.",
    'all_products' => '🧺 All products',
    'back_categories' => '⬅️ Categories',
    'ask_search' => '🔎 Type a product name:',
    'search_results' => '🔎 Results for “:query”',
    'nothing_found' => 'Nothing found.',
    'product' => [
        'added' => 'Added to cart 🛒 (total: :count)',
        'sold_out' => 'Sold out',
        'saved' => 'Added to favorites ❤️',
        'unsaved' => 'Removed from favorites',
        'save' => '🤍 Save',
        'unsave' => '❤️ Saved',
        'review' => '⭐ Rate',
        'unavailable' => 'This product is not available right now.',
        'no_stock' => 'Not enough in stock.',
    ],
    'review' => [
        'rate' => 'Rate <b>:name</b>:',
        'text' => "Your rating: :rating ⭐\nWrite a few words or skip.",
        'thanks' => 'Thank you! Your rating is saved.',
        'already' => 'You have already rated this product.',
        'mine' => '<b>My reviews</b>',
        'none' => 'You have not written any reviews yet.',
        'my_button' => '⭐ My reviews',
    ],
    'cart' => [
        'title' => '🛒 <b>Cart</b>',
        'empty' => 'Your cart is empty.',
        'subtotal' => 'Items: $:amount',
        'tax' => 'Tax: $:amount',
        'free' => '🎁 Free delivery',
        'remaining' => '$:amount more for free delivery',
        'total' => '<b>Total: $:amount</b>',
        'checkout' => '✅ Checkout',
        'clear' => '🧹 Clear',
        'confirm_clear' => 'Clear the cart?',
        'problem' => 'There is a problem with the cart (empty or sold out). Please check it.',
    ],
    'favorites' => [
        'title' => '❤️ <b>Favorites</b>',
        'empty' => 'No favorites yet.',
        'move_all' => '🛒 Move all to cart',
        'moved' => 'Moved to cart: :count',
    ],
    'status' => [
        'pending' => '🕒 Pending',
        'processing' => '👨‍🍳 Processing',
        'shipped' => '🚚 On the way',
        'completed' => '✅ Delivered',
        'cancelled' => '❌ Cancelled',
    ],
    'orders' => [
        'title' => '📦 <b>My orders</b>',
        'empty' => 'No orders yet.',
        'open' => '📦 View order',
        'fee' => 'Delivery: $:amount',
        'edit' => ['phone' => '✏️ Phone', 'address' => '✏️ Address', 'note' => '✏️ Note'],
        'ask' => [
            'phone' => 'Send the new phone number:',
            'address' => "Type the new address as “City, street and house”.\nExample: Tashkent, Amir Temur 15",
            'note' => 'Type the new note (send "-" to remove it):',
        ],
        'cancel' => '❌ Cancel order',
        'confirm_cancel' => 'Cancel order :number?',
        'cancelled' => 'Order :number cancelled.',
        'locked' => 'This order can no longer be changed.',
        'address_pinned' => 'To change the address, cancel this order and place it again.',
        'reorder' => '🔁 Order again',
        'reordered' => 'Added to cart: :count',
        'unavailable' => 'These items are not available right now.',
        'not_found' => 'Order not found.',
    ],
    'checkout' => [
        'saved' => "<b>Last used details:</b>\n👤 :name\n📱 :phone\n📍 :address\n\nDeliver to this address?",
        'use_saved' => '✅ Yes, this address',
        'new' => '✏️ New address',
        'ask_name' => 'Type the recipient name (or tap the button):',
        'ask_phone' => 'Send your phone number:',
        'ask_city' => 'Which city?',
        'ask_address' => 'Street and house number:',
        'ask_location' => 'Share your location so the courier finds you:',
        'share_location' => '📍 Share location',
        'send_location' => '📍 Please share the location with the button.',
        'noted' => 'Address noted.',
        'ask_delivery' => '🚚 Choose delivery:',
        'ask_payment' => '💳 Choose payment:',
        'ask_note' => '📝 Add a note for the courier or skip:',
        'bad_name' => 'The name must be 2 to 120 characters.',
        'bad_phone' => 'Invalid phone number. Example: +998 90 123 45 67',
        'bad_city' => 'The city must be 2 to 50 characters.',
        'bad_address' => 'The address must be 3 to 150 characters.',
        'long_note' => 'The note must be 1000 characters or less.',
        'use_buttons' => 'Use the buttons in the message or send /cancel.',
        'confirm' => "<b>Check your order:</b>\n\n:items\n\n👤 :name\n📱 :phone\n📍 :address\n🚚 :delivery\n💳 :payment\n\nDelivery: $:fee\n<b>Total: $:total</b>",
        'place' => '✅ Place order',
        'done' => '🎉 Order <b>:number</b> placed!',
        'thanks' => 'Thank you for your order!',
    ],
    'delivery' => ['express' => 'Express (30-45 min)', 'evening' => 'Evening slot', 'morning' => 'Tomorrow morning'],
    'payment' => ['cod' => 'Cash on delivery', 'card' => 'Card to courier'],
    'profile' => [
        'card' => "👤 <b>Profile</b>\n\nName: :name\nPhone: :phone\nAddress: :address\nEmail: :email\nPhoto: :photo",
        'edit' => ['name' => '✏️ Name', 'phone' => '✏️ Phone', 'address' => '✏️ Address'],
        'photo' => '🖼 Photo',
        'erase' => ['phone' => '🗑 Phone', 'address' => '🗑 Address', 'photo' => '🗑 Photo'],
        'ask' => [
            'name' => 'Type your new name (up to 120 characters):',
            'phone' => 'Send your phone number (e.g. +998 90 123 45 67):',
            'address' => 'Type your address (up to 255 characters):',
            'photo' => 'Send a profile photo (as a photo, not a file):',
        ],
        'bad_photo' => 'Could not read the photo. Send a JPG, PNG or WEBP up to 4 MB.',
    ],
    'settings' => [
        'title' => '⚙️ <b>Settings</b>',
        'linked' => 'Account: :account',
        'notifications_on' => '🔔 Order messages: on',
        'notifications_off' => '🔕 Order messages: off',
        'disconnect' => '⛓ Disconnect Telegram',
        'confirm_disconnect' => 'Disconnect Telegram from your website account? Orders stay on the website account.',
        'disconnected' => 'Telegram disconnected. /start will create a new separate profile.',
        'app' => '🎨 Mini App settings',
        'language_saved' => '✅ Language saved.',
    ],
    'login_link' => "Password-free sign-in link for the website. Works once, for 5 minutes.\n⚠️ Do not share it.",
    'link' => [
        'confirm' => "Connect Telegram to this website account?\n\n👤 <b>:name</b>\n✉️ :email\n\n⚠️ If you did not create this link on the website yourself, press “No”.",
        'done' => '🔗 Done, <b>:name</b>! The website, bot and Mini App are now one account.',
        'expired' => 'This link has expired. Get a new one on the website: Settings → Telegram.',
        'already' => '✅ This Telegram is already connected to that account.',
        'refused' => "Not done: this Telegram belongs to another account, the account has no email yet, or it is a staff account.",
    ],
    'support' => [
        'intro' => "💬 <b>Support</b>\nType your question, an operator will answer here.",
        'from' => ['customer' => 'You', 'operator' => 'Operator', 'system' => 'System'],
        'sent' => '✅ Sent to the operator.',
        'end' => '✖️ End chat',
        'closed' => 'Chat closed.',
        'too_long' => 'Keep the message under :max characters.',
        'text_only' => 'Only text messages are supported for now.',
    ],
];
EOF

mkdir -p lang/ru
cat > lang/ru/bot.php <<'EOF'
<?php

return [
    'description' => 'Здравствуйте! 👋 Это бот магазина: выбирайте товары, оформляйте заказ и следите за его статусом прямо здесь. Нажмите Start.',
    'disabled' => "Этот аккаунт отключён.",
    'staff' => "Аккаунты сотрудников и партнёров не используют бота. Войдите на сайт по email и паролю.",
    'commands' => [
        'start' => 'Начать',
        'catalog' => 'Каталог',
        'search' => 'Поиск товаров',
        'cart' => 'Корзина',
        'favorites' => 'Избранное',
        'orders' => 'Мои заказы',
        'profile' => 'Профиль',
        'settings' => 'Настройки',
        'support' => 'Чат с оператором',
        'website' => 'Войти на сайт',
        'help' => 'Помощь',
        'cancel' => 'Отмена',
    ],
    'menu' => [
        'catalog' => '🛍 Каталог',
        'search' => '🔎 Поиск',
        'cart' => '🛒 Корзина',
        'favorites' => '❤️ Избранное',
        'orders' => '📦 Мои заказы',
        'support' => '💬 Поддержка',
        'profile' => '👤 Профиль',
        'settings' => '⚙️ Настройки',
    ],
    'greeting' => [
        'morning' => 'Доброе утро, <b>:name</b>! ☀️',
        'day' => 'Добрый день, <b>:name</b>! 👋',
        'evening' => 'Добрый вечер, <b>:name</b>! 🌆',
        'night' => 'Доброй ночи, <b>:name</b>! 🌙',
    ],
    'welcome' => 'Добро пожаловать в наш магазин. Выберите раздел в меню ниже.',
    'welcome_choose' => 'С чего начнём?',
    'how_help' => 'Чем могу помочь?',
    'you_are_welcome' => 'Всегда пожалуйста! 😊',
    'link_hint' => '🔗 Есть аккаунт на сайте? Войдите на сайт → Settings → Telegram → Connect. Тогда сайт, бот и Mini App станут одним аккаунтом.',
    'help' => "Выберите раздел в меню или напишите название товара.\n\n/catalog — каталог\n/cart — корзина\n/orders — заказы\n/favorites — избранное\n/profile — профиль\n/settings — настройки\n/support — оператор\n/website — войти на сайт\n/cancel — отмена",
    'open_app' => '🛍 Открыть магазин',
    'website' => '🌐 Войти на сайт',
    'deals' => '🔥 Скидки',
    'cancel' => '❌ Отмена',
    'cancelled' => 'Отменено.',
    'skip' => '⏭ Пропустить',
    'yes' => '✅ Да',
    'no' => '↩️ Нет',
    'back' => '⬅️ Назад',
    'delete' => '🗑 Удалить',
    'deleted' => 'Удалено.',
    'saved' => '✅ Сохранено.',
    'free' => 'бесплатно',
    'outdated' => 'Эта кнопка устарела. Откройте раздел заново из меню.',
    'error' => 'Произошла ошибка. Попробуйте чуть позже.',
    'own_contact' => 'Пожалуйста, отправьте свой номер.',
    'share_phone' => '📱 Отправить мой номер',
    'choose_category' => "<b>Выберите категорию</b>\nИли напишите название товара для поиска.",
    'all_products' => '🧺 Все товары',
    'back_categories' => '⬅️ Категории',
    'ask_search' => '🔎 Напишите название товара:',
    'search_results' => '🔎 Результаты по запросу «:query»',
    'nothing_found' => 'Ничего не найдено.',
    'product' => [
        'added' => 'Добавлено в корзину 🛒 (всего: :count)',
        'sold_out' => 'Нет в наличии',
        'saved' => 'Добавлено в избранное ❤️',
        'unsaved' => 'Удалено из избранного',
        'save' => '🤍 Сохранить',
        'unsave' => '❤️ В избранном',
        'review' => '⭐ Оценить',
        'unavailable' => 'Этот товар сейчас недоступен.',
        'no_stock' => 'Недостаточно товара на складе.',
    ],
    'review' => [
        'rate' => 'Поставьте оценку товару <b>:name</b>:',
        'text' => "Ваша оценка: :rating ⭐\nНапишите отзыв или пропустите.",
        'thanks' => 'Спасибо! Ваша оценка сохранена.',
        'already' => 'Вы уже оценили этот товар.',
        'mine' => '<b>Мои отзывы</b>',
        'none' => 'Вы ещё не оставляли отзывов.',
        'my_button' => '⭐ Мои отзывы',
    ],
    'cart' => [
        'title' => '🛒 <b>Корзина</b>',
        'empty' => 'Корзина пуста.',
        'subtotal' => 'Товары: $:amount',
        'tax' => 'Налог: $:amount',
        'free' => '🎁 Доставка бесплатна',
        'remaining' => 'До бесплатной доставки ещё $:amount',
        'total' => '<b>Итого: $:amount</b>',
        'checkout' => '✅ Оформить заказ',
        'clear' => '🧹 Очистить',
        'confirm_clear' => 'Очистить корзину?',
        'problem' => 'Проблема с корзиной (она пуста или товар закончился). Проверьте корзину.',
    ],
    'favorites' => [
        'title' => '❤️ <b>Избранное</b>',
        'empty' => 'В избранном пусто.',
        'move_all' => '🛒 Всё в корзину',
        'moved' => 'Перенесено в корзину: :count',
    ],
    'status' => [
        'pending' => '🕒 Ожидает',
        'processing' => '👨‍🍳 Готовится',
        'shipped' => '🚚 В пути',
        'completed' => '✅ Доставлен',
        'cancelled' => '❌ Отменён',
    ],
    'orders' => [
        'title' => '📦 <b>Мои заказы</b>',
        'empty' => 'Заказов пока нет.',
        'open' => '📦 Открыть заказ',
        'fee' => 'Доставка: $:amount',
        'edit' => ['phone' => '✏️ Телефон', 'address' => '✏️ Адрес', 'note' => '✏️ Комментарий'],
        'ask' => [
            'phone' => 'Отправьте новый номер телефона:',
            'address' => "Напишите новый адрес в виде «Город, улица и дом».\nНапример: Ташкент, Амира Темура 15",
            'note' => 'Напишите новый комментарий (чтобы удалить, отправьте "-"):',
        ],
        'cancel' => '❌ Отменить заказ',
        'confirm_cancel' => 'Отменить заказ :number?',
        'cancelled' => 'Заказ :number отменён.',
        'locked' => 'Этот заказ уже нельзя изменить.',
        'address_pinned' => 'Чтобы изменить адрес, отмените заказ и оформите заново.',
        'reorder' => '🔁 Повторить заказ',
        'reordered' => 'Добавлено в корзину: :count',
        'unavailable' => 'Эти товары сейчас недоступны.',
        'not_found' => 'Заказ не найден.',
    ],
    'checkout' => [
        'saved' => "<b>Прошлые данные:</b>\n👤 :name\n📱 :phone\n📍 :address\n\nДоставить по этому адресу?",
        'use_saved' => '✅ Да, по этому адресу',
        'new' => '✏️ Новый адрес',
        'ask_name' => 'Напишите имя получателя (или нажмите кнопку):',
        'ask_phone' => 'Отправьте номер телефона:',
        'ask_city' => 'Какой город?',
        'ask_address' => 'Улица и номер дома:',
        'ask_location' => 'Отправьте геолокацию, чтобы курьер не ошибся:',
        'share_location' => '📍 Отправить геолокацию',
        'send_location' => '📍 Отправьте геолокацию кнопкой.',
        'noted' => 'Адрес принят.',
        'ask_delivery' => '🚚 Выберите способ доставки:',
        'ask_payment' => '💳 Выберите способ оплаты:',
        'ask_note' => '📝 Комментарий курьеру или пропустите:',
        'bad_name' => 'Имя должно быть от 2 до 120 символов.',
        'bad_phone' => 'Неверный номер телефона. Например: +998 90 123 45 67',
        'bad_city' => 'Название города — от 2 до 50 символов.',
        'bad_address' => 'Адрес — от 3 до 150 символов.',
        'long_note' => 'Комментарий не длиннее 1000 символов.',
        'use_buttons' => 'Используйте кнопки в сообщении или отправьте /cancel.',
        'confirm' => "<b>Проверьте заказ:</b>\n\n:items\n\n👤 :name\n📱 :phone\n📍 :address\n🚚 :delivery\n💳 :payment\n\nДоставка: $:fee\n<b>Итого: $:total</b>",
        'place' => '✅ Подтвердить',
        'done' => '🎉 Заказ <b>:number</b> оформлен!',
        'thanks' => 'Спасибо за покупку!',
    ],
    'delivery' => ['express' => 'Экспресс (30-45 мин)', 'evening' => 'Вечерний слот', 'morning' => 'Завтра утром'],
    'payment' => ['cod' => 'Наличными курьеру', 'card' => 'Картой курьеру'],
    'profile' => [
        'card' => "👤 <b>Профиль</b>\n\nИмя: :name\nТелефон: :phone\nАдрес: :address\nEmail: :email\nФото: :photo",
        'edit' => ['name' => '✏️ Имя', 'phone' => '✏️ Телефон', 'address' => '✏️ Адрес'],
        'photo' => '🖼 Фото',
        'erase' => ['phone' => '🗑 Телефон', 'address' => '🗑 Адрес', 'photo' => '🗑 Фото'],
        'ask' => [
            'name' => 'Напишите новое имя (до 120 символов):',
            'phone' => 'Отправьте номер телефона (например +998 90 123 45 67):',
            'address' => 'Напишите адрес (до 255 символов):',
            'photo' => 'Отправьте фото профиля (как фото, а не файлом):',
        ],
        'bad_photo' => 'Не удалось прочитать фото. Отправьте JPG, PNG или WEBP до 4 МБ.',
    ],
    'settings' => [
        'title' => '⚙️ <b>Настройки</b>',
        'linked' => 'Аккаунт: :account',
        'notifications_on' => '🔔 Уведомления о заказах: вкл',
        'notifications_off' => '🔕 Уведомления о заказах: выкл',
        'disconnect' => '⛓ Отключить Telegram',
        'confirm_disconnect' => 'Отключить Telegram от аккаунта сайта? Заказы останутся в аккаунте сайта.',
        'disconnected' => 'Telegram отключён. После /start будет создан новый отдельный профиль.',
        'app' => '🎨 Настройки Mini App',
        'language_saved' => '✅ Язык сохранён.',
    ],
    'login_link' => "Ссылка для входа на сайт без пароля. Действует 5 минут и один раз.\n⚠️ Никому её не отправляйте.",
    'link' => [
        'confirm' => "Подключить Telegram к этому аккаунту сайта?\n\n👤 <b>:name</b>\n✉️ :email\n\n⚠️ Если вы не создавали эту ссылку на сайте сами, нажмите «Нет».",
        'done' => '🔗 Готово, <b>:name</b>! Теперь сайт, бот и Mini App — один аккаунт.',
        'expired' => 'Ссылка устарела. Получите новую на сайте: Settings → Telegram.',
        'already' => '✅ Этот Telegram уже подключён к данному аккаунту.',
        'refused' => "Действие не выполнено: Telegram подключён к другому аккаунту, в аккаунте нет email или это аккаунт сотрудника.",
    ],
    'support' => [
        'intro' => "💬 <b>Поддержка</b>\nНапишите вопрос, оператор ответит прямо здесь.",
        'from' => ['customer' => 'Вы', 'operator' => 'Оператор', 'system' => 'Система'],
        'sent' => '✅ Отправлено оператору.',
        'end' => '✖️ Закрыть диалог',
        'closed' => 'Диалог закрыт.',
        'too_long' => 'Сообщение не длиннее :max символов.',
        'text_only' => 'Пока можно отправлять только текст.',
    ],
];
EOF

mkdir -p lang/uz
cat > lang/uz/bot.php <<'EOF'
<?php

return [
    'description' => "Assalomu alaykum! 👋 Bu do'kon boti: mahsulot tanlang, buyurtma bering va holatini shu yerda kuzating. Boshlash uchun Start ni bosing.",
    'disabled' => "Bu hisob o'chirilgan.",
    'staff' => "Xodim va hamkor hisoblari botdan foydalanmaydi. Saytga email va parol bilan kiring.",
    'commands' => [
        'start' => 'Boshlash',
        'catalog' => 'Katalog',
        'search' => 'Mahsulot qidirish',
        'cart' => 'Savat',
        'favorites' => 'Sevimlilar',
        'orders' => 'Buyurtmalarim',
        'profile' => 'Profil',
        'settings' => 'Sozlamalar',
        'support' => 'Operator bilan suhbat',
        'website' => 'Saytga kirish',
        'help' => 'Yordam',
        'cancel' => 'Bekor qilish',
    ],
    'menu' => [
        'catalog' => '🛍 Katalog',
        'search' => '🔎 Qidiruv',
        'cart' => '🛒 Savat',
        'favorites' => '❤️ Sevimlilar',
        'orders' => '📦 Buyurtmalarim',
        'support' => '💬 Yordam xizmati',
        'profile' => '👤 Profil',
        'settings' => '⚙️ Sozlamalar',
    ],
    'greeting' => [
        'morning' => 'Xayrli tong, <b>:name</b>! ☀️',
        'day' => 'Assalomu alaykum, <b>:name</b>! 👋',
        'evening' => 'Xayrli kech, <b>:name</b>! 🌆',
        'night' => 'Xayrli tun, <b>:name</b>! 🌙',
    ],
    'welcome' => "Do'konimizga xush kelibsiz. Pastdagi menyudan kerakli bo'limni tanlang.",
    'welcome_choose' => 'Nimadan boshlaymiz?',
    'how_help' => 'Qanday yordam bera olaman?',
    'you_are_welcome' => 'Arzimaydi! 😊',
    'link_hint' => "🔗 Saytda hisobingiz bormi? Saytga kiring → Settings → Telegram → Connect. Shunda sayt, bot va Mini App bitta hisob bo'ladi.",
    'help' => "Menyudan bo'lim tanlang yoki mahsulot nomini yozing.\n\n/catalog — katalog\n/cart — savat\n/orders — buyurtmalar\n/favorites — sevimlilar\n/profile — profil\n/settings — sozlamalar\n/support — operator\n/website — saytga kirish\n/cancel — bekor qilish",
    'open_app' => "🛍 Do'konni ochish",
    'website' => '🌐 Saytga kirish',
    'deals' => '🔥 Chegirmalar',
    'cancel' => '❌ Bekor qilish',
    'cancelled' => 'Bekor qilindi.',
    'skip' => "⏭ O'tkazib yuborish",
    'yes' => '✅ Ha',
    'no' => "↩️ Yo'q",
    'back' => '⬅️ Orqaga',
    'delete' => "🗑 O'chirish",
    'deleted' => "O'chirildi.",
    'saved' => '✅ Saqlandi.',
    'free' => 'bepul',
    'outdated' => "Bu tugma eskirgan. Bo'limni menyudan qayta oching.",
    'error' => "Xatolik yuz berdi. Birozdan keyin qayta urinib ko'ring.",
    'own_contact' => "Iltimos, o'zingizning raqamingizni yuboring.",
    'share_phone' => '📱 Raqamimni yuborish',
    'choose_category' => "<b>Kategoriyani tanlang</b>\nYoki mahsulot nomini yozib qidiring.",
    'all_products' => '🧺 Hamma mahsulotlar',
    'back_categories' => '⬅️ Kategoriyalar',
    'ask_search' => '🔎 Mahsulot nomini yozing:',
    'search_results' => '🔎 «:query» bo\'yicha natijalar',
    'nothing_found' => 'Hech narsa topilmadi.',
    'product' => [
        'added' => "Savatga qo'shildi 🛒 (jami: :count)",
        'sold_out' => 'Tugagan',
        'saved' => "Sevimlilarga qo'shildi ❤️",
        'unsaved' => 'Sevimlilardan olib tashlandi',
        'save' => '🤍 Saqlash',
        'unsave' => '❤️ Saqlangan',
        'review' => '⭐ Baholash',
        'unavailable' => 'Bu mahsulot hozir mavjud emas.',
        'no_stock' => "Omborda yetarli miqdor yo'q.",
    ],
    'review' => [
        'rate' => '<b>:name</b> uchun bahoni tanlang:',
        'text' => "Bahoyingiz: :rating ⭐\nFikringizni yozing yoki o'tkazib yuboring.",
        'thanks' => 'Rahmat! Bahoyingiz saqlandi.',
        'already' => 'Siz bu mahsulotni allaqachon baholagansiz.',
        'mine' => '<b>Mening izohlarim</b>',
        'none' => "Hali izoh yozmagansiz.",
        'my_button' => '⭐ Izohlarim',
    ],
    'cart' => [
        'title' => '🛒 <b>Savat</b>',
        'empty' => "Savat bo'sh.",
        'subtotal' => 'Mahsulotlar: $:amount',
        'tax' => 'Soliq: $:amount',
        'free' => '🎁 Yetkazib berish bepul',
        'remaining' => 'Bepul yetkazishgacha yana $:amount',
        'total' => '<b>Jami: $:amount</b>',
        'checkout' => '✅ Buyurtma berish',
        'clear' => '🧹 Tozalash',
        'confirm_clear' => 'Savat tozalansinmi?',
        'problem' => "Savatda muammo bor (bo'sh yoki mahsulot tugagan). Savatni tekshiring.",
    ],
    'favorites' => [
        'title' => '❤️ <b>Sevimlilar</b>',
        'empty' => "Sevimlilar bo'sh.",
        'move_all' => "🛒 Hammasini savatga",
        'moved' => "Savatga o'tkazildi: :count",
    ],
    'status' => [
        'pending' => '🕒 Kutilmoqda',
        'processing' => '👨‍🍳 Tayyorlanmoqda',
        'shipped' => "🚚 Yo'lda",
        'completed' => '✅ Yetkazildi',
        'cancelled' => '❌ Bekor qilingan',
    ],
    'orders' => [
        'title' => '📦 <b>Buyurtmalarim</b>',
        'empty' => "Hali buyurtma yo'q.",
        'open' => "📦 Buyurtmani ko'rish",
        'fee' => 'Yetkazish: $:amount',
        'edit' => ['phone' => '✏️ Telefon', 'address' => '✏️ Manzil', 'note' => '✏️ Izoh'],
        'ask' => [
            'phone' => 'Yangi telefon raqamini yuboring:',
            'address' => "Yangi manzilni «Shahar, ko'cha va uy» ko'rinishida yozing.\nMasalan: Toshkent, Amir Temur 15",
            'note' => 'Yangi izohni yozing (o\'chirish uchun "-"):',
        ],
        'cancel' => '❌ Buyurtmani bekor qilish',
        'confirm_cancel' => ':number buyurtma bekor qilinsinmi?',
        'cancelled' => ':number bekor qilindi.',
        'locked' => "Bu buyurtmani endi o'zgartirib bo'lmaydi.",
        'address_pinned' => "Manzilni o'zgartirish uchun buyurtmani bekor qilib, qayta bering.",
        'reorder' => '🔁 Qayta buyurtma',
        'reordered' => "Savatga qo'shildi: :count",
        'unavailable' => 'Bu mahsulotlar hozir mavjud emas.',
        'not_found' => 'Buyurtma topilmadi.',
    ],
    'checkout' => [
        'saved' => "<b>Oldingi ma'lumotlar:</b>\n👤 :name\n📱 :phone\n📍 :address\n\nShu manzilga yuboraylikmi?",
        'use_saved' => '✅ Ha, shu manzilga',
        'new' => '✏️ Yangi manzil',
        'ask_name' => 'Qabul qiluvchining ismini yozing (yoki tugmani bosing):',
        'ask_phone' => 'Telefon raqamingizni yuboring:',
        'ask_city' => 'Qaysi shahar?',
        'ask_address' => "Ko'cha va uy raqami:",
        'ask_location' => 'Kuryer adashmasligi uchun joylashuvingizni yuboring:',
        'share_location' => '📍 Joylashuvni yuborish',
        'send_location' => '📍 Tugma orqali joylashuvni yuboring.',
        'noted' => 'Manzil qabul qilindi.',
        'ask_delivery' => '🚚 Yetkazish turini tanlang:',
        'ask_payment' => "💳 To'lov turini tanlang:",
        'ask_note' => "📝 Kuryerga izoh yozing yoki o'tkazib yuboring:",
        'bad_name' => "Ism 2 dan 120 belgigacha bo'lsin.",
        'bad_phone' => "Telefon raqami noto'g'ri. Masalan: +998 90 123 45 67",
        'bad_city' => "Shahar nomi 2 dan 50 belgigacha bo'lsin.",
        'bad_address' => "Manzil 3 dan 150 belgigacha bo'lsin.",
        'long_note' => "Izoh 1000 belgidan oshmasin.",
        'use_buttons' => "Xabardagi tugmalardan foydalaning yoki /cancel yuboring.",
        'confirm' => "<b>Buyurtmani tekshiring:</b>\n\n:items\n\n👤 :name\n📱 :phone\n📍 :address\n🚚 :delivery\n💳 :payment\n\nYetkazish: $:fee\n<b>Jami: $:total</b>",
        'place' => '✅ Tasdiqlash',
        'done' => '🎉 Buyurtma <b>:number</b> rasmiylashtirildi!',
        'thanks' => 'Xaridingiz uchun rahmat!',
    ],
    'delivery' => ['express' => 'Tezkor (30-45 daqiqa)', 'evening' => 'Kechki soat', 'morning' => 'Ertaga ertalab'],
    'payment' => ['cod' => 'Naqd (kuryerga)', 'card' => 'Karta (kuryer terminali)'],
    'profile' => [
        'card' => "👤 <b>Profil</b>\n\nIsm: :name\nTelefon: :phone\nManzil: :address\nEmail: :email\nRasm: :photo",
        'edit' => ['name' => '✏️ Ism', 'phone' => '✏️ Telefon', 'address' => '✏️ Manzil'],
        'photo' => '🖼 Rasm',
        'erase' => ['phone' => '🗑 Telefon', 'address' => '🗑 Manzil', 'photo' => '🗑 Rasm'],
        'ask' => [
            'name' => 'Yangi ismingizni yozing (120 belgigacha):',
            'phone' => 'Telefon raqamingizni yuboring (masalan +998 90 123 45 67):',
            'address' => 'Manzilingizni yozing (255 belgigacha):',
            'photo' => 'Profil uchun rasm yuboring (fayl emas, rasm sifatida):',
        ],
        'bad_photo' => "Rasmni o'qib bo'lmadi. 4 MB gacha JPG, PNG yoki WEBP yuboring.",
    ],
    'settings' => [
        'title' => '⚙️ <b>Sozlamalar</b>',
        'linked' => "Hisob: :account",
        'notifications_on' => '🔔 Buyurtma xabarlari: yoqilgan',
        'notifications_off' => "🔕 Buyurtma xabarlari: o'chiq",
        'disconnect' => '⛓ Telegramni uzish',
        'confirm_disconnect' => "Telegram sayt hisobidan uzilsinmi? Buyurtmalar sayt hisobida qoladi.",
        'disconnected' => "Telegram uzildi. /start bossangiz yangi (alohida) profil ochiladi.",
        'app' => '🎨 Mini App sozlamalari',
        'language_saved' => "✅ Til saqlandi.",
    ],
    'login_link' => "Saytga parolsiz kirish havolasi. 5 daqiqa va bir marta ishlaydi.\n⚠️ Hech kimga yubormang.",
    'link' => [
        'confirm' => "Telegram shu sayt hisobiga ulansinmi?\n\n👤 <b>:name</b>\n✉️ :email\n\n⚠️ Havolani o'zingiz saytda yaratmagan bo'lsangiz «Yo'q» ni bosing.",
        'done' => "🔗 Tayyor, <b>:name</b>! Endi sayt, bot va Mini App bitta hisob.",
        'expired' => "Havola eskirgan. Saytda Settings → Telegram bo'limidan yangisini oling.",
        'already' => '✅ Bu Telegram allaqachon shu hisobga ulangan.',
        'refused' => "Amal bajarilmadi: bu Telegram boshqa hisobga ulangan, hisobga email qo'shilmagan yoki bu xodim hisobi.",
    ],
    'support' => [
        'intro' => "💬 <b>Yordam xizmati</b>\nSavolingizni yozing, operator shu yerga javob beradi.",
        'from' => ['customer' => 'Siz', 'operator' => 'Operator', 'system' => 'Tizim'],
        'sent' => '✅ Operatorga yuborildi.',
        'end' => '✖️ Suhbatni yopish',
        'closed' => 'Suhbat yopildi.',
        'too_long' => 'Xabar :max belgidan oshmasin.',
        'text_only' => 'Hozircha faqat matnli xabar yuborish mumkin.',
    ],
];
EOF

swap tests/Feature/TelegramBot/WebhookTest.php "$OLD9" "$NEW9"
swap tests/Feature/TelegramBot/WebhookTest.php "$OLD10" "$NEW10"
swap tests/Feature/TelegramBot/WebhookTest.php "$OLD11" "$NEW11"
swap tests/Feature/TelegramBot/WebhookTest.php "$OLD12" "$NEW12"
swap tests/Feature/TelegramBot/WebhookTest.php "$OLD13" "$NEW13"
swap tests/Feature/TelegramBot/WebhookTest.php "$OLD14" "$NEW14"
swap tests/Feature/TelegramBot/WebhookTest.php "$OLD15" "$NEW15"
swap tests/Feature/TelegramBot/WebhookTest.php "$OLD16" "$NEW16"
swap tests/Feature/TelegramBot/WebhookTest.php "$OLD17" "$NEW17"
swap tests/Feature/TelegramBot/WebhookTest.php "$OLD18" "$NEW18"
swap tests/Feature/TelegramBot/WebhookTest.php "$OLD19" "$NEW19"
swap tests/Feature/TelegramBot/WebhookTest.php "$OLD20" "$NEW20"
mkdir -p tests/Feature/TelegramBot
cat > tests/Feature/TelegramBot/ShopFlowTest.php <<'EOF'
<?php

declare(strict_types=1);

namespace Tests\Feature\TelegramBot;

use App\Enums\OrderStatus;
use App\Enums\SenderType;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SupportMessage;
use App\Models\User;
use App\Services\Telegram\Bot\BotKernel;
use App\Services\TelegramLinkService;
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

    public function test_bot_commands_and_polling(): void
    {
        $this->artisan('telegram:bot', ['action' => 'commands'])->assertSuccessful();
        $this->artisan('telegram:bot', ['action' => 'poll', '--once' => true])->assertSuccessful();

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/setMyDescription'));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/getUpdates'));
    }
}
EOF

rmdir app/Services/TelegramBot/Handlers 2>/dev/null || true
rmdir app/Services/TelegramBot 2>/dev/null || true
echo "3-bosqich (Telegram bot): tayyor (29 fayl)."
