#!/usr/bin/env bash
# kuryer-f2-t3-taklif.sh  |  FAZA 2, T2.3: kuryer taklif havolasi va botda `start=courier_<token>` oqimi
# Loyiha ildizida:  bash kuryer-f2-t3-taklif.sh   (avval kuryer-f2-t1 va t2 ishga tushirilgan bo'lishi kerak)
# Nima qiladi:
#   - CourierInviteService: bir martalik token (bazada faqat xesh), 24 soat, t.me havolasi
#   - Botda: havolani bosgan odam telefon yuboradi va O'Z mijoz hisobida kuryer bo'ladi
#   - Admin panelda Kuryerlar sahifasiga "Taklif havolasi" tugmasi
#   - lang/uz, lang/ru, lang/en: `bot.courier.*` matnlari
set -euo pipefail

[ -f artisan ] || { echo "Xato: loyiha ildizida (artisan turgan papkada) ishga tushiring." >&2; exit 1; }
command -v python3 >/dev/null || { echo "Xato: python3 topilmadi." >&2; exit 1; }
[ -f app/Services/CourierService.php ] || { echo "Xato: avval kuryer-f2-t2-filament.sh ni ishga tushiring." >&2; exit 1; }

TS="$(date +%Y%m%d-%H%M%S)"; BK="storage/app/script-backups/$TS-f2t3"
bk() { if [ -f "$1" ]; then mkdir -p "$BK/$(dirname "$1")"; cp "$1" "$BK/$1"; fi; return 0; }

echo ">> 1/6 CourierInviteService"
bk app/Services/CourierInviteService.php
cat > app/Services/CourierInviteService.php <<'EOF'
<?php

namespace App\Services;

use App\Enums\CourierVehicle;
use App\Models\Courier;
use App\Models\CourierInvite;
use App\Models\User;
use App\Services\Telegram\TelegramUrls;
use App\Support\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Kuryer taklif havolasi: bir martalik, 24 soat. Bazada faqat token xeshi saqlanadi. */
class CourierInviteService
{
    public const TTL_HOURS = 24;

    /** `t.me/<bot>?start=courier_<token>` dagi prefiks. */
    public const PREFIX = 'courier_';

    public function __construct(
        private CourierService $couriers,
        private AuditLogger $audit,
        private TelegramUrls $urls,
    ) {}

    /**
     * Yangi taklif yaratadi. Token faqat shu yerda ochiq ko'rinadi, keyin uni tiklab bo'lmaydi.
     *
     * @return array{invite: CourierInvite, token: string, url: ?string}
     */
    public function issue(User $by): array
    {
        $plain = Str::random(40);

        // Eskirgan takliflar tozalanadi.
        CourierInvite::query()->where('expires_at', '<', now()->subDay())->delete();

        $invite = CourierInvite::query()->create([
            'token_hash' => hash('sha256', $plain),
            'created_by' => $by->id,
            'expires_at' => now()->addHours(self::TTL_HOURS),
        ]);

        $this->audit->record('courier.invite_created', $invite, null, [
            'expires_at' => $invite->expires_at->toIso8601String(),
        ], $by);

        return ['invite' => $invite, 'token' => $plain, 'url' => $this->url($plain)];
    }

    /** Bot username ma'lum bo'lmasa null (u holda `/start courier_<token>` matni ko'rsatiladi). */
    public function url(string $plain): ?string
    {
        $bot = $this->urls->botUsername();

        return $bot ? 'https://t.me/'.$bot.'?start='.self::PREFIX.$plain : null;
    }

    /** Tokenni ishlatmasdan tekshiradi: amal qiladimi va yaratgan xodim hali ham vakolatlimi. */
    public function peek(string $plain): ?CourierInvite
    {
        $invite = CourierInvite::query()
            ->usable()
            ->where('token_hash', hash('sha256', $plain))
            ->with('creator')
            ->first();

        return $invite && $this->creatorStillAllowed($invite) ? $invite : null;
    }

    /**
     * Taklifni ishlatib, $user ni kuryer qiladi. Parallel ikki so'rovdan faqat bittasi o'tadi.
     *
     * @throws ValidationException invite: taklif yaroqsiz | user, phone: kuryer bo'lib bo'lmaydi
     */
    public function accept(string $plain, User $user, string $phone): Courier
    {
        return DB::transaction(function () use ($plain, $user, $phone): Courier {
            $invite = CourierInvite::query()
                ->where('token_hash', hash('sha256', $plain))
                ->lockForUpdate()
                ->with('creator')
                ->first();

            if (! $invite || ! $invite->isUsable() || ! $this->creatorStillAllowed($invite)) {
                throw ValidationException::withMessages(['invite' => 'This invite has expired or was already used.']);
            }

            $courier = $this->couriers->add($user, $phone, $invite->creator, CourierVehicle::None, 0);

            $invite->forceFill(['used_by' => $user->id, 'used_at' => now()])->save();
            $this->audit->record('courier.invite_used', $invite, null, ['user_id' => $user->id], $user);

            return $courier;
        });
    }

    /** Taklifni yaratgan xodim o'chirilgan yoki vakolatidan ayrilgan bo'lsa, havola ham o'chadi. */
    private function creatorStillAllowed(CourierInvite $invite): bool
    {
        $creator = $invite->creator;

        return $creator !== null && $creator->is_active && Staff::isModerator($creator);
    }
}
EOF
echo "  yozildi: app/Services/CourierInviteService.php"

echo ">> 2/6 Bot ekrani: CourierJoinScreen"
bk app/Services/Telegram/Bot/CourierJoinScreen.php
cat > app/Services/Telegram/Bot/CourierJoinScreen.php <<'EOF'
<?php

namespace App\Services\Telegram\Bot;

use App\Services\CourierInviteService;
use App\Services\CourierService;
use Illuminate\Validation\ValidationException;

/** `/start courier_<token>`: taklif bilan kelgan odam telefon yuboradi va o'z mijoz hisobida kuryer bo'ladi. */
class CourierJoinScreen
{
    public function __construct(
        private CourierInviteService $invites,
        private CourierService $couriers,
    ) {}

    public function ask(BotContext $c, string $token): void
    {
        $courier = $c->user->courier;

        if ($courier !== null) {
            $c->send($c->t($courier->isActive() ? 'courier.already' : 'courier.blocked'), $c->mainKeyboard());

            return;
        }

        if ($this->invites->peek($token) === null) {
            $c->send($c->t('courier.invite_expired'), $c->mainKeyboard());

            return;
        }

        $c->setState(['flow' => 'courier_join', 'token' => $token]);
        $c->send($c->t('courier.ask_phone'), $c->replyKeyboard([[['text' => $c->t('share_phone'), 'request_contact' => true]]]));
    }

    /** @param  array<string, mixed>  $state */
    public function input(BotContext $c, array $state, string $text): void
    {
        try {
            $phone = $this->couriers->cleanPhone($text);
        } catch (ValidationException) {
            $c->send($c->t('checkout.bad_phone'));

            return;
        }

        try {
            $this->invites->accept((string) ($state['token'] ?? ''), $c->user, $phone);
        } catch (ValidationException $e) {
            $c->clearState();
            $c->send($c->t(array_key_first($e->errors()) === 'invite' ? 'courier.invite_expired' : 'courier.refused'), $c->mainKeyboard());

            return;
        }

        $c->clearState();
        $c->send($c->t('courier.joined', ['name' => e($c->user->name)]), $c->mainKeyboard());
    }
}
EOF
echo "  yozildi: CourierJoinScreen"

echo ">> 3/6 BotKernel ulanishi"
bk app/Services/Telegram/Bot/BotKernel.php
bk app/Filament/Resources/Couriers/Actions/CourierActions.php
bk app/Filament/Resources/Couriers/Pages/ListCouriers.php
python3 - <<'PY'
import pathlib

def patch(path, fn):
    p = pathlib.Path(path)
    src = p.read_text()
    out = fn(src)
    if out != src:
        p.write_text(out)
        print("  yangilandi:", path)
    else:
        print("  o'zgarishsiz:", path)

def must_replace(src, old, new):
    assert old in src, "Topilmadi: " + old[:70]
    return src.replace(old, new, 1)

# ---- BotKernel ----
def kernel(src):
    if "courierJoin" in src:
        return src
    src = must_replace(src, "use App\\Models\\User;\n", "use App\\Models\\User;\nuse App\\Services\\CourierInviteService;\n")
    src = must_replace(src, "        private SupportScreen $support,\n    ) {}",
                       "        private SupportScreen $support,\n        private CourierJoinScreen $courierJoin,\n    ) {}")
    # telefon kontakti
    src = must_replace(src, "                'order' => $this->orders->input($c, $state, $phone),\n                default => $this->menu->help($c),",
                       "                'order' => $this->orders->input($c, $state, $phone),\n                'courier_join' => $this->courierJoin->input($c, $state, $phone),\n                default => $this->menu->help($c),")
    # oddiy matn
    src = must_replace(src, "            'order' => $this->orders->input($c, $state, $text),\n            'review'",
                       "            'order' => $this->orders->input($c, $state, $text),\n            'courier_join' => $this->courierJoin->input($c, $state, $text),\n            'review'")
    # /start courier_<token>
    src = must_replace(src, "            $command === 'start' && str_starts_with($argument, 'link_')",
                       "            $command === 'start' && str_starts_with($argument, CourierInviteService::PREFIX) => $this->courierJoin->ask($c, substr($argument, strlen(CourierInviteService::PREFIX))),\n            $command === 'start' && str_starts_with($argument, 'link_')")
    return src
patch("app/Services/Telegram/Bot/BotKernel.php", kernel)

# ---- CourierActions: taklif tugmasi ----
def actions(src):
    if "function invite()" in src:
        return src
    src = must_replace(src, "use App\\Services\\CourierService;\n", "use App\\Services\\CourierInviteService;\nuse App\\Services\\CourierService;\n")
    method = """    public static function invite(): Action
    {
        return Action::make('invite')
            ->label('Taklif havolasi')
            ->icon('heroicon-o-link')
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading('Kuryer taklif havolasi')
            ->modalDescription("Bir martalik havola yaratiladi va 24 soat amal qiladi. Uni kuryer bo'ladigan odamga yuboring: u botda telefonini yuboradi va kuryer bo'ladi.")
            ->visible(fn (): bool => (bool) auth()->user()?->can('create', Courier::class))
            ->action(function (): void {
                abort_unless(auth()->user()?->can('create', Courier::class), 403);

                $issued = app(CourierInviteService::class)->issue(auth()->user());
                $link = $issued['url'] ?? ('/start '.CourierInviteService::PREFIX.$issued['token']);

                Notification::make()
                    ->title('Taklif havolasi tayyor (24 soat, bir marta)')
                    ->body($link)
                    ->success()
                    ->persistent()
                    ->send();
            });
    }

"""
    return must_replace(src, "    public static function block(): Action", method + "    public static function block(): Action")
patch("app/Filament/Resources/Couriers/Actions/CourierActions.php", actions)

# ---- ListCouriers: sarlavha tugmalari ----
def listing(src):
    if "CourierActions::invite()" in src:
        return src
    return must_replace(src, "            CourierActions::addByPhone(),\n", "            CourierActions::invite(),\n            CourierActions::addByPhone(),\n")
patch("app/Filament/Resources/Couriers/Pages/ListCouriers.php", listing)
PY

echo ">> 4/6 Tarjimalar (uz, ru, en)"
for L in uz ru en; do bk "lang/$L/bot.php"; done
python3 - <<'PY'
import pathlib

BLOCKS = {
"uz": '''    'courier' => [
        'ask_phone' => "🚴 Sizni kuryer bo'lishga taklif qilishdi.\\n\\nTelefon raqamingizni yuboring (pastdagi tugma orqali yoki yozib):",
        'joined' => "✅ Jamoaga xush kelibsiz, <b>:name</b>! Endi siz kuryersiz. Qanday boshlashni administrator aytadi.",
        'already' => '✅ Siz allaqachon kuryersiz.',
        'blocked' => "⛔ Kuryerlik profilingiz bloklangan. Administrator bilan bog'laning.",
        'invite_expired' => "Taklif muddati tugagan yoki allaqachon ishlatilgan. Administratordan yangisini so'rang.",
        'refused' => "Sizni kuryer qilib bo'lmadi. Administrator bilan bog'laning.",
    ],
''',
"ru": '''    'courier' => [
        'ask_phone' => "🚴 Вас пригласили стать курьером.\\n\\nОтправьте свой номер телефона (кнопкой ниже или текстом):",
        'joined' => "✅ Добро пожаловать в команду, <b>:name</b>! Теперь вы курьер. Как начать работу, подскажет администратор.",
        'already' => '✅ Вы уже курьер.',
        'blocked' => '⛔ Ваш профиль курьера заблокирован. Свяжитесь с администратором.',
        'invite_expired' => 'Приглашение истекло или уже использовано. Попросите у администратора новое.',
        'refused' => 'Не удалось сделать вас курьером. Свяжитесь с администратором.',
    ],
''',
"en": '''    'courier' => [
        'ask_phone' => "🚴 You were invited to become a courier.\\n\\nSend your phone number (button below or type it):",
        'joined' => "✅ Welcome to the team, <b>:name</b>! You are now a courier. The administrator will tell you how to start.",
        'already' => '✅ You are already a courier.',
        'blocked' => '⛔ Your courier profile is blocked. Contact the administrator.',
        'invite_expired' => 'This invite has expired or was already used. Ask the administrator for a new one.',
        'refused' => 'Could not add you as a courier. Contact the administrator.',
    ],
''',
}

for locale, block in BLOCKS.items():
    path = pathlib.Path(f"lang/{locale}/bot.php")
    src = path.read_text()
    if "    'courier' => [" in src:
        print("  o'zgarishsiz:", path)
        continue
    end = src.rstrip().rfind("];")
    assert end != -1, f"{path}: oxirgi ]; topilmadi"
    path.write_text(src[:end] + block + src[end:])
    print("  yangilandi:", path)
PY

echo ">> 5/6 Test"
cat > tests/Feature/CourierInviteTest.php <<'EOF'
<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Courier;
use App\Models\CourierInvite;
use App\Models\User;
use App\Services\CourierInviteService;
use App\Services\Telegram\Bot\BotKernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CourierInviteTest extends TestCase
{
    use RefreshDatabase;

    private int $update = 0;

    private User $moderator;

    private User $person;

    protected function setUp(): void
    {
        parent::setUp();

        config(['telegram.bot_token' => '123456:TEST', 'telegram.bot_username' => 'shop_bot']);

        Http::preventStrayRequests();
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);

        $this->moderator = User::factory()->create();
        $this->moderator->forceFill(['role' => 'moderator'])->save();

        $this->person = User::factory()->create(['name' => 'Future Courier']);
        $this->person->forceFill(['telegram_id' => 555, 'locale' => 'en'])->save();
    }

    private function invites(): CourierInviteService
    {
        return app(CourierInviteService::class);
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

    private function sendContact(string $phone, int $owner = 555): void
    {
        $this->say('', ['contact' => ['user_id' => $owner, 'phone_number' => $phone]]);
    }

    private function assertReplied(string $needle): void
    {
        Http::assertSent(fn (Request $r) => str_contains((string) ($r->data()['text'] ?? ''), $needle));
    }

    // ---- Servis ----

    public function test_an_invite_stores_only_the_hash_and_lasts_24_hours(): void
    {
        $issued = $this->invites()->issue($this->moderator);

        $this->assertSame(40, strlen($issued['token']));
        $this->assertSame('https://t.me/shop_bot?start=courier_'.$issued['token'], $issued['url']);
        $this->assertSame(hash('sha256', $issued['token']), $issued['invite']->token_hash);
        $this->assertNotSame($issued['token'], $issued['invite']->token_hash);
        $this->assertTrue($issued['invite']->expires_at->between(now()->addHours(23), now()->addHours(25)));
        $this->assertSame($this->moderator->id, $issued['invite']->created_by);
        $this->assertSame(1, AuditLog::query()->where('action', 'courier.invite_created')->count());
        // Token audit jurnaliga tushmaydi.
        $this->assertStringNotContainsString($issued['token'], json_encode(AuditLog::query()->get()->toArray()));
    }

    public function test_accepting_an_invite_makes_a_courier_once(): void
    {
        $issued = $this->invites()->issue($this->moderator);

        $courier = $this->invites()->accept($issued['token'], $this->person, '+998 90 123 45 67');

        $this->assertSame($this->person->id, $courier->user_id);
        $this->assertSame($this->moderator->id, $courier->added_by);
        $this->assertSame('customer', $this->person->fresh()->role->value);
        $this->assertSame($this->person->id, $issued['invite']->fresh()->used_by);
        $this->assertNull($this->invites()->peek($issued['token']));

        // Ikkinchi marta ishlamaydi (boshqa odamda ham).
        $other = User::factory()->create();
        try {
            $this->invites()->accept($issued['token'], $other, '+998 90 111 22 33');
            $this->fail('Ishlatilgan taklif qabul qilinmasligi kerak edi.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('invite', $e->errors());
        }
        $this->assertSame(1, Courier::query()->count());
    }

    public function test_an_expired_or_unknown_invite_is_refused(): void
    {
        $issued = $this->invites()->issue($this->moderator);
        $issued['invite']->forceFill(['expires_at' => now()->subMinute()])->save();

        $this->assertNull($this->invites()->peek($issued['token']));
        $this->assertNull($this->invites()->peek('not-a-real-token'));

        $this->expectException(ValidationException::class);
        $this->invites()->accept($issued['token'], $this->person, '+998901234567');
    }

    public function test_an_invite_dies_when_its_creator_loses_the_right_or_is_disabled(): void
    {
        $issued = $this->invites()->issue($this->moderator);
        $this->moderator->forceFill(['role' => 'operator'])->save();

        $this->assertNull($this->invites()->peek($issued['token']));

        $this->moderator->forceFill(['role' => 'moderator', 'is_active' => false])->save();
        $this->assertNull($this->invites()->peek($issued['token']));

        $this->expectException(ValidationException::class);
        $this->invites()->accept($issued['token'], $this->person, '+998901234567');
    }

    public function test_an_existing_courier_cannot_use_another_invite(): void
    {
        Courier::factory()->for($this->person)->create();
        $issued = $this->invites()->issue($this->moderator);

        try {
            $this->invites()->accept($issued['token'], $this->person, '+998901234567');
            $this->fail('Kuryer ikkinchi marta qo\'shilmasligi kerak edi.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('user', $e->errors());
        }

        // Muvaffaqiyatsiz urinish taklifni "ishlatilgan" qilmaydi.
        $this->assertNull($issued['invite']->fresh()->used_at);
    }

    // ---- Bot ----

    public function test_the_invite_link_asks_for_a_phone_and_the_contact_makes_the_courier(): void
    {
        $issued = $this->invites()->issue($this->moderator);

        $this->say('/start courier_'.$issued['token']);
        $this->assertReplied('invited to become a courier');
        $this->assertSame(0, Courier::query()->count());

        $this->sendContact('998901234567');

        $courier = Courier::query()->sole();
        $this->assertSame($this->person->id, $courier->user_id);
        $this->assertSame('+998901234567', $courier->phone);
        $this->assertSame($this->moderator->id, $courier->added_by);
        $this->assertTrue($this->person->fresh()->isCourier());
        $this->assertSame('customer', $this->person->fresh()->role->value);
        $this->assertNotNull(CourierInvite::query()->sole()->used_at);
        $this->assertReplied('Welcome to the team');
    }

    public function test_a_typed_phone_works_and_a_bad_one_keeps_asking(): void
    {
        $issued = $this->invites()->issue($this->moderator);

        $this->say('/start courier_'.$issued['token']);
        $this->say('hello');
        $this->assertReplied('Invalid phone number');
        $this->assertSame(0, Courier::query()->count());

        $this->say('+998 90 765 43 21');
        $this->assertSame('+998 90 765 43 21', Courier::query()->sole()->phone);
    }

    public function test_someone_elses_contact_is_not_accepted(): void
    {
        $issued = $this->invites()->issue($this->moderator);

        $this->say('/start courier_'.$issued['token']);
        $this->sendContact('998901234567', owner: 999);

        $this->assertReplied('Please send your own phone number.');
        $this->assertSame(0, Courier::query()->count());
    }

    public function test_an_expired_invite_link_is_explained(): void
    {
        $issued = $this->invites()->issue($this->moderator);
        $issued['invite']->forceFill(['expires_at' => now()->subMinute()])->save();

        $this->say('/start courier_'.$issued['token']);

        $this->assertReplied('expired or was already used');
        $this->assertSame(0, Courier::query()->count());
    }

    public function test_an_existing_or_blocked_courier_gets_a_clear_message(): void
    {
        $courier = Courier::factory()->for($this->person)->create();
        $issued = $this->invites()->issue($this->moderator);

        $this->say('/start courier_'.$issued['token']);
        $this->assertReplied('already a courier');

        $courier->forceFill(['status' => 'blocked'])->save();
        $this->say('/start courier_'.$issued['token']);
        $this->assertReplied('courier profile is blocked');
    }

    public function test_a_courier_still_uses_the_shop_as_a_customer(): void
    {
        $issued = $this->invites()->issue($this->moderator);
        $this->say('/start courier_'.$issued['token']);
        $this->sendContact('998901234567');

        $this->say('/cart');

        $this->assertReplied('Your cart is empty.');
        $this->assertSame($this->person->id, User::query()->where('telegram_id', 555)->value('id'));
    }
}
EOF
echo "  yozildi: tests/Feature/CourierInviteTest.php"

echo ">> 6/6 Tayyor"
cat <<'DONE'

==================== T2.3 TAYYOR ====================
Admin panel: Kuryerlar -> "Taklif havolasi" (24 soat, bir marta). Botda: /start courier_<token> -> telefon -> kuryer.
Buyruqlar:
  ./vendor/bin/sail artisan test --filter='CourierInvite|CourierAdmin|CourierModels|TelegramBot'
  ./vendor/bin/sail artisan test
  ./vendor/bin/sail bin pint
Zaxira: storage/app/script-backups/<vaqt>-f2t3
Keyingi: kuryer-f2-t4-xodim-telegram.sh
=====================================================
DONE
