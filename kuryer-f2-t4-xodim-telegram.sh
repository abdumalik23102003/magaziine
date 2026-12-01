#!/usr/bin/env bash
# kuryer-f2-t4-xodim-telegram.sh  |  FAZA 2, T2.4: xodim Telegramini ulash (staff_telegram_id)
# Loyiha ildizida:  bash kuryer-f2-t4-xodim-telegram.sh   (avval kuryer-f2-t3-taklif.sh ishga tushirilgan bo'lishi kerak)
# Nima qiladi:
#   - users.staff_telegram_id (unique): xodim Telegrami MIJOZ `telegram_id` dan alohida saqlanadi
#     (xodim hisobi mijoz botiga kirmaydi, `telegram_id` qoidasi buzilmaydi)
#   - StaffTelegramService: bir martalik kod (10 daqiqa, bazada faqat xesh), ulash, uzish, xodimni topish
#   - Admin panelda "Telegramni ulash" sahifasi
#   - Botda: `/start staff_<kod>` yoki `/staff <kod>` xodim Telegramini ulaydi
set -euo pipefail

[ -f artisan ] || { echo "Xato: loyiha ildizida (artisan turgan papkada) ishga tushiring." >&2; exit 1; }
command -v python3 >/dev/null || { echo "Xato: python3 topilmadi." >&2; exit 1; }
[ -f app/Services/Telegram/Bot/CourierJoinScreen.php ] || { echo "Xato: avval kuryer-f2-t3-taklif.sh ni ishga tushiring." >&2; exit 1; }

TS="$(date +%Y%m%d-%H%M%S)"; BK="storage/app/script-backups/$TS-f2t4"
bk() { if [ -f "$1" ]; then mkdir -p "$BK/$(dirname "$1")"; cp "$1" "$BK/$1"; fi; return 0; }

echo ">> 1/7 Migratsiya"
cat > database/migrations/2026_12_07_100100_add_staff_telegram_to_users_table.php <<'EOF'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Xodim (admin/moderator/operator) botda ishlaydigan Telegram. Mijoz `telegram_id` dan butunlay alohida.
            $table->unsignedBigInteger('staff_telegram_id')->nullable()->unique();
            $table->string('staff_telegram_username', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['staff_telegram_id']);
            $table->dropColumn(['staff_telegram_id', 'staff_telegram_username']);
        });
    }
};
EOF
echo "  yozildi: database/migrations/2026_12_07_100100_add_staff_telegram_to_users_table.php"

echo ">> 2/7 TelegramLinkService: yangi maqsad (staff)"
bk app/Services/TelegramLinkService.php
python3 - <<'PY'
import pathlib
p = pathlib.Path("app/Services/TelegramLinkService.php")
s = p.read_text()
if "const STAFF" in s:
    print("  o'zgarishsiz:", p)
else:
    old = "    public const LOGIN = 'login';\n"
    assert old in s, "LOGIN konstantasi topilmadi"
    s = s.replace(old, old + "\n    /** Xodim Telegramini ulash kodi (admin paneldan botga). */\n    public const STAFF = 'staff';\n", 1)
    old = "private const TTL = [self::LINK => 10, self::LOGIN => 5];"
    assert old in s, "TTL massivi topilmadi"
    s = s.replace(old, "private const TTL = [self::LINK => 10, self::LOGIN => 5, self::STAFF => 10];", 1)
    p.write_text(s)
    print("  yangilandi:", p)
PY

echo ">> 3/7 StaffTelegramService"
bk app/Services/StaffTelegramService.php
cat > app/Services/StaffTelegramService.php <<'EOF'
<?php

namespace App\Services;

use App\Models\TelegramToken;
use App\Models\User;
use App\Services\Telegram\TelegramUrls;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Xodim Telegramini ulash. Xodim paneldan bir martalik kod oladi va botga yuboradi: shu Telegram
 * `staff_telegram_id` ga yoziladi. Mijoz `telegram_id` ga tegilmaydi, shuning uchun xodim hisobi mijoz botiga kirmaydi.
 */
class StaffTelegramService
{
    /** `t.me/<bot>?start=staff_<kod>` dagi prefiks. */
    public const PREFIX = 'staff_';

    public function __construct(
        private TelegramLinkService $tokens,
        private TelegramUrls $urls,
        private AuditLogger $audit,
    ) {}

    /**
     * Yangi kod beradi (xodimning eski kodi bekor bo'ladi). Kod faqat shu yerda ochiq ko'rinadi.
     *
     * @return array{token: string, url: ?string}
     */
    public function issue(User $staff): array
    {
        if (! $staff->is_active || ! $staff->isStaff()) {
            $this->fail('Only active staff can link Telegram.');
        }

        $plain = $this->tokens->issue($staff, TelegramLinkService::STAFF);
        $bot = $this->urls->botUsername();

        return ['token' => $plain, 'url' => $bot ? 'https://t.me/'.$bot.'?start='.self::PREFIX.$plain : null];
    }

    /** Kodni ishlatib, $telegramId ni xodimga ulaydi. Bitta Telegram faqat bitta xodimga ulanadi. */
    public function link(string $plain, int $telegramId, ?string $username = null): User
    {
        if ($telegramId <= 0) {
            $this->fail('Telegram data could not be verified.');
        }

        return DB::transaction(function () use ($plain, $telegramId, $username): User {
            $staff = $this->tokens->peek($plain, TelegramLinkService::STAFF);

            if (! $staff || ! $staff->isStaff()) {
                $this->fail('This code has expired. Create a new one in the admin panel.');
            }

            $holder = User::query()->where('staff_telegram_id', $telegramId)->lockForUpdate()->first();

            if ($holder && ! $holder->is($staff)) {
                $this->fail('This Telegram is already linked to another staff account.');
            }

            // Bir martalik: parallel ikki so'rovdan faqat bittasi o'tadi.
            if (! $this->tokens->consume($plain, TelegramLinkService::STAFF)) {
                $this->fail('This code has expired. Create a new one in the admin panel.');
            }

            try {
                $staff->forceFill([
                    'staff_telegram_id' => $telegramId,
                    'staff_telegram_username' => $username === null ? null : Str::limit($username, 64, ''),
                ])->save();
            } catch (UniqueConstraintViolationException) {
                $this->fail('This Telegram is already linked to another staff account.');
            }

            $this->audit->record('staff.telegram_linked', $staff, null, ['linked' => true], $staff);

            return $staff;
        });
    }

    public function unlink(User $staff): void
    {
        DB::transaction(function () use ($staff): void {
            TelegramToken::query()->where('user_id', $staff->id)->where('purpose', TelegramLinkService::STAFF)->delete();

            if ($staff->staff_telegram_id === null) {
                return;
            }

            $staff->forceFill(['staff_telegram_id' => null, 'staff_telegram_username' => null])->save();
            $this->audit->record('staff.telegram_unlinked', $staff, ['linked' => true], null, $staff);
        });
    }

    /** Shu Telegram faol xodimga ulanganmi (rol har safar qayta tekshiriladi: rol olingan bo'lsa, menyu ham yo'q). */
    public function staffFor(int $telegramId): ?User
    {
        $user = User::query()->where('staff_telegram_id', $telegramId)->where('is_active', true)->first();

        return $user && $user->isStaff() ? $user : null;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['staff' => $message]);
    }
}
EOF
echo "  yozildi: app/Services/StaffTelegramService.php"

echo ">> 4/7 Admin panel sahifasi"
bk app/Filament/Pages/StaffTelegram.php
cat > app/Filament/Pages/StaffTelegram.php <<'EOF'
<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\StaffTelegramService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;

/** Xodim o'z Telegramini ulaydi: botda xodim menyusi shu Telegram uchun ochiladi. */
class StaffTelegram extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-paper-airplane';

    protected static ?string $navigationLabel = 'Telegramni ulash';

    protected static ?string $title = 'Telegramni ulash (xodim)';

    protected static ?int $navigationSort = 9;

    protected string $view = 'filament.pages.staff-telegram';

    /** Hozirgina yaratilgan havola yoki buyruq (faqat shu xodimga ko'rinadi). */
    public ?string $link = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->is_active && $user->isStaff();
    }

    #[Computed]
    public function staff(): ?User
    {
        return auth()->user()?->fresh();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('connect')
                ->label('Kod yaratish')
                ->icon('heroicon-o-link')
                ->action(function (): void {
                    abort_unless(static::canAccess(), 403);

                    try {
                        $issued = app(StaffTelegramService::class)->issue(auth()->user());
                    } catch (ValidationException $e) {
                        Notification::make()->title((string) collect($e->errors())->flatten()->first())->danger()->send();

                        return;
                    }

                    $this->link = $issued['url'] ?? ('/staff '.$issued['token']);
                }),
            Action::make('disconnect')
                ->label('Telegramni uzish')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->requiresConfirmation()
                ->visible(fn (): bool => $this->staff?->staff_telegram_id !== null)
                ->action(function (): void {
                    abort_unless(static::canAccess(), 403);

                    app(StaffTelegramService::class)->unlink(auth()->user());
                    $this->link = null;
                    unset($this->staff);

                    Notification::make()->title('Telegram uzildi')->success()->send();
                }),
        ];
    }
}
EOF

mkdir -p resources/views/filament/pages
cat > resources/views/filament/pages/staff-telegram.blade.php <<'EOF'
<x-filament-panels::page>
    <div class="fi-section" style="padding:1rem;border-radius:.75rem;display:flex;flex-direction:column;gap:.75rem;max-width:42rem">
        @if ($this->staff?->staff_telegram_id)
            <p>
                <x-filament::badge color="success">Ulangan</x-filament::badge>
                @if ($this->staff->staff_telegram_username)
                    <strong>{{ '@'.$this->staff->staff_telegram_username }}</strong>
                @endif
            </p>
            <p style="font-size:.85rem;opacity:.75">Botda /staff buyrug'i bilan xodim menyusini oching.</p>
        @else
            <p>
                <x-filament::badge color="gray">Ulanmagan</x-filament::badge>
            </p>
            <p style="font-size:.85rem;opacity:.75">
                «Kod yaratish» ni bosing, havolani o'zingizning Telegramingizda oching va botda Start ni bosing.
                Havola 10 daqiqa amal qiladi va bir marta ishlaydi.
            </p>
        @endif

        @if ($link)
            <div style="padding:.75rem;border-radius:.5rem;background:rgba(127,127,127,.12)">
                <p style="font-size:.8rem;opacity:.7;margin-bottom:.25rem">Bir martalik havola (hech kimga yubormang):</p>
                <code style="word-break:break-all;user-select:all">{{ $link }}</code>
            </div>
        @endif

        <p style="font-size:.8rem;opacity:.7">
            Bu Telegram mijoz hisobingizdan alohida: xodim hisobi mijoz sifatida botga kirmaydi.
        </p>
    </div>
</x-filament-panels::page>
EOF
echo "  yozildi: StaffTelegram sahifasi va blade"

echo ">> 5/7 Bot: StaffScreen (ulash) va BotKernel"
bk app/Services/Telegram/Bot/StaffScreen.php
cat > app/Services/Telegram/Bot/StaffScreen.php <<'EOF'
<?php

namespace App\Services\Telegram\Bot;

use App\Services\StaffTelegramService;
use Illuminate\Validation\ValidationException;

/** Xodim ekrani. Hozircha: paneldan olingan kod bilan Telegramni ulash (menyu T2.5 da qo'shiladi). */
class StaffScreen
{
    public function __construct(private StaffTelegramService $links) {}

    public function link(BotContext $c, string $token): void
    {
        try {
            $staff = $this->links->link($token, (int) $c->user->telegram_id, $c->user->telegram_username);
        } catch (ValidationException) {
            $c->send($c->t('staff_link.failed'), $c->mainKeyboard());

            return;
        }

        $c->send($c->t('staff_link.linked', ['name' => e($staff->name)]), $c->mainKeyboard());
    }
}
EOF

bk app/Services/Telegram/Bot/BotKernel.php
python3 - <<'PY'
import pathlib

p = pathlib.Path("app/Services/Telegram/Bot/BotKernel.php")
src = p.read_text()
if "staffScreen" in src:
    print("  o'zgarishsiz:", p)
else:
    def must_replace(s, old, new):
        assert old in s, "Topilmadi: " + old[:70]
        return s.replace(old, new, 1)

    src = must_replace(src, "use App\\Services\\CourierInviteService;\n",
                       "use App\\Services\\CourierInviteService;\nuse App\\Services\\StaffTelegramService;\n")
    src = must_replace(src, "        private CourierJoinScreen $courierJoin,\n    ) {}",
                       "        private CourierJoinScreen $courierJoin,\n        private StaffScreen $staffScreen,\n    ) {}")
    src = must_replace(src, "            $command === 'start' && str_starts_with($argument, 'link_')",
                       "            $command === 'start' && str_starts_with($argument, StaffTelegramService::PREFIX) => $this->staffScreen->link($c, substr($argument, strlen(StaffTelegramService::PREFIX))),\n"
                       "            $command === 'staff' && $argument !== '' => $this->staffScreen->link($c, $argument),\n"
                       "            $command === 'start' && str_starts_with($argument, 'link_')")
    p.write_text(src)
    print("  yangilandi:", p)
PY

echo ">> 6/7 Tarjimalar (uz, ru, en)"
for L in uz ru en; do bk "lang/$L/bot.php"; done
python3 - <<'PY'
import pathlib

BLOCKS = {
"uz": '''    'staff_link' => [
        'linked' => "✅ Ulandi, <b>:name</b>! Bu Telegram endi xodim Telegramingiz. Xodim menyusi: /staff",
        'failed' => "Ulanmadi: kod eskirgan, ishlatilgan yoki bu Telegram boshqa xodimga ulangan. Admin paneldan yangi kod oling.",
    ],
''',
"ru": '''    'staff_link' => [
        'linked' => "✅ Подключено, <b>:name</b>! Этот Telegram теперь ваш Telegram сотрудника. Меню сотрудника: /staff",
        'failed' => "Не удалось подключить: код устарел, уже использован или этот Telegram привязан к другому сотруднику. Получите новый код в админ-панели.",
    ],
''',
"en": '''    'staff_link' => [
        'linked' => "✅ Linked, <b>:name</b>! This Telegram is now your staff Telegram. Staff menu: /staff",
        'failed' => "Not linked: the code expired, was already used, or this Telegram belongs to another staff account. Get a new code in the admin panel.",
    ],
''',
}

for locale, block in BLOCKS.items():
    path = pathlib.Path(f"lang/{locale}/bot.php")
    src = path.read_text()
    if "    'staff_link' => [" in src:
        print("  o'zgarishsiz:", path)
        continue
    end = src.rstrip().rfind("];")
    assert end != -1, f"{path}: oxirgi ]; topilmadi"
    path.write_text(src[:end] + block + src[end:])
    print("  yangilandi:", path)
PY

echo ">> 7/7 Test"
cat > tests/Feature/CourierStaffLinkTest.php <<'EOF'
<?php

namespace Tests\Feature;

use App\Filament\Pages\StaffTelegram;
use App\Models\AuditLog;
use App\Models\TelegramToken;
use App\Models\User;
use App\Services\StaffTelegramService;
use App\Services\Telegram\Bot\BotKernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class CourierStaffLinkTest extends TestCase
{
    use RefreshDatabase;

    private int $update = 0;

    private User $admin;

    private User $person;

    protected function setUp(): void
    {
        parent::setUp();

        config(['telegram.bot_token' => '123456:TEST', 'telegram.bot_username' => 'shop_bot']);

        Http::preventStrayRequests();
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);

        $this->admin = $this->staff('admin');

        $this->person = User::factory()->create(['name' => 'Staff Person']);
        $this->person->forceFill(['telegram_id' => 555, 'locale' => 'en'])->save();
    }

    private function staff(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();

        return $user;
    }

    private function service(): StaffTelegramService
    {
        return app(StaffTelegramService::class);
    }

    private function say(string $text, int $from = 555): void
    {
        app(BotKernel::class)->handle([
            'update_id' => ++$this->update,
            'message' => [
                'message_id' => 1,
                'from' => ['id' => $from, 'is_bot' => false, 'first_name' => 'Bot', 'language_code' => 'en'],
                'chat' => ['id' => $from, 'type' => 'private'],
                'text' => $text,
            ],
        ]);
    }

    private function assertReplied(string $needle): void
    {
        Http::assertSent(fn (Request $r) => str_contains((string) ($r->data()['text'] ?? ''), $needle));
    }

    // ---- Servis ----

    public function test_staff_gets_a_one_time_code_stored_as_a_hash(): void
    {
        $issued = $this->service()->issue($this->admin);

        $this->assertSame('https://t.me/shop_bot?start=staff_'.$issued['token'], $issued['url']);
        $token = TelegramToken::query()->where('user_id', $this->admin->id)->where('purpose', 'staff')->sole();
        $this->assertSame(hash('sha256', $issued['token']), $token->token_hash);
        $this->assertTrue($token->expires_at->between(now()->addMinutes(9), now()->addMinutes(11)));
    }

    public function test_only_active_staff_can_get_a_code(): void
    {
        foreach ([User::factory()->create(), $this->staff('partner')] as $user) {
            try {
                $this->service()->issue($user);
                $this->fail('Kod berilmasligi kerak edi.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('staff', $e->errors());
            }
        }

        $disabled = $this->staff('operator');
        $disabled->forceFill(['is_active' => false])->save();
        $this->expectException(ValidationException::class);
        $this->service()->issue($disabled);
    }

    public function test_linking_sets_the_staff_telegram_and_leaves_the_customer_telegram_alone(): void
    {
        $issued = $this->service()->issue($this->admin);

        $this->service()->link($issued['token'], 900, 'boss');

        $admin = $this->admin->fresh();
        $this->assertSame(900, (int) $admin->staff_telegram_id);
        $this->assertSame('boss', $admin->staff_telegram_username);
        // Xodim hisobining mijoz telegram_id si bo'sh qoladi.
        $this->assertNull($admin->telegram_id);
        $this->assertSame(1, AuditLog::query()->where('action', 'staff.telegram_linked')->count());
        $this->assertTrue($this->service()->staffFor(900)->is($admin));
    }

    public function test_a_code_works_once_and_expires(): void
    {
        $issued = $this->service()->issue($this->admin);
        $this->service()->link($issued['token'], 900);

        try {
            $this->service()->link($issued['token'], 901);
            $this->fail('Ishlatilgan kod qabul qilinmasligi kerak edi.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('staff', $e->errors());
        }

        $second = $this->service()->issue($this->staff('operator'));
        TelegramToken::query()->where('token_hash', hash('sha256', $second['token']))->update(['expires_at' => now()->subMinute()]);

        $this->expectException(ValidationException::class);
        $this->service()->link($second['token'], 902);
    }

    public function test_one_telegram_cannot_serve_two_staff_accounts(): void
    {
        $this->service()->link($this->service()->issue($this->admin)['token'], 900);
        $other = $this->staff('moderator');
        $issued = $this->service()->issue($other);

        try {
            $this->service()->link($issued['token'], 900);
            $this->fail('Bitta Telegram ikkita xodimga ulanmasligi kerak edi.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('staff', $e->errors());
        }

        $this->assertNull($other->fresh()->staff_telegram_id);
        // Muvaffaqiyatsiz urinish kodni yoqib yubormaydi.
        $this->assertNull(TelegramToken::query()->where('token_hash', hash('sha256', $issued['token']))->value('used_at'));
    }

    public function test_a_role_change_or_deactivation_removes_the_staff_menu(): void
    {
        $this->service()->link($this->service()->issue($this->admin)['token'], 900);
        $this->assertNotNull($this->service()->staffFor(900));

        $this->admin->forceFill(['role' => 'customer'])->save();
        $this->assertNull($this->service()->staffFor(900));

        $this->admin->forceFill(['role' => 'operator', 'is_active' => false])->save();
        $this->assertNull($this->service()->staffFor(900));
        $this->assertNull($this->service()->staffFor(12345));
    }

    public function test_unlinking_clears_the_telegram_and_pending_codes(): void
    {
        $this->service()->link($this->service()->issue($this->admin)['token'], 900, 'boss');
        $this->service()->issue($this->admin);

        $this->service()->unlink($this->admin->fresh());

        $admin = $this->admin->fresh();
        $this->assertNull($admin->staff_telegram_id);
        $this->assertNull($admin->staff_telegram_username);
        $this->assertSame(0, TelegramToken::query()->where('user_id', $admin->id)->where('purpose', 'staff')->count());
        $this->assertNull($this->service()->staffFor(900));
    }

    // ---- Bot ----

    public function test_the_start_link_binds_the_staff_telegram_without_touching_the_customer_account(): void
    {
        $issued = $this->service()->issue($this->admin);

        $this->say('/start staff_'.$issued['token']);

        $admin = $this->admin->fresh();
        $this->assertSame(555, (int) $admin->staff_telegram_id);
        $this->assertNull($admin->telegram_id);
        // Odamning mijoz hisobi o'z joyida.
        $this->assertSame(555, (int) $this->person->fresh()->telegram_id);
        $this->assertSame('customer', $this->person->fresh()->role->value);
        $this->assertReplied('now your staff Telegram');
    }

    public function test_the_staff_command_with_a_code_also_links(): void
    {
        $issued = $this->service()->issue($this->admin);

        $this->say('/staff '.$issued['token']);

        $this->assertSame(555, (int) $this->admin->fresh()->staff_telegram_id);
    }

    public function test_a_bad_code_is_explained_and_links_nothing(): void
    {
        $this->say('/start staff_nonsense');

        $this->assertReplied('Not linked');
        $this->assertSame(0, User::query()->whereNotNull('staff_telegram_id')->count());
    }

    public function test_a_staff_account_with_its_own_telegram_id_is_still_refused_by_the_bot(): void
    {
        $operator = $this->staff('operator');
        $operator->forceFill(['telegram_id' => 888])->save();

        $this->say('/start', from: 888);

        $this->assertReplied('Staff and partner accounts do not use the bot');
    }

    // ---- Panel ----

    public function test_the_page_is_for_staff_only(): void
    {
        foreach (['admin', 'moderator', 'operator'] as $role) {
            $this->actingAs($this->staff($role))->get('/admin/staff-telegram')->assertOk();
        }

        $this->actingAs(User::factory()->create())->get('/admin/staff-telegram')->assertForbidden();
        $this->actingAs($this->staff('partner'))->get('/admin/staff-telegram')->assertForbidden();
    }

    public function test_the_page_creates_a_link_and_disconnects(): void
    {
        $this->actingAs($this->admin);

        $page = Livewire::test(StaffTelegram::class)->callAction('connect');

        $this->assertStringStartsWith('https://t.me/shop_bot?start=staff_', (string) $page->get('link'));
        $this->assertSame(1, TelegramToken::query()->where('user_id', $this->admin->id)->where('purpose', 'staff')->count());

        $this->service()->link($this->service()->issue($this->admin)['token'], 900);

        Livewire::test(StaffTelegram::class)->callAction('disconnect');

        $this->assertNull($this->admin->fresh()->staff_telegram_id);
    }
}
EOF
echo "  yozildi: tests/Feature/CourierStaffLinkTest.php"

cat <<'DONE'

==================== T2.4 TAYYOR ====================
Admin panel: "Telegramni ulash" sahifasi. Botda: /start staff_<kod> yoki /staff <kod>.
Buyruqlar:
  ./vendor/bin/sail artisan migrate
  ./vendor/bin/sail artisan test --filter='CourierStaffLink|TelegramLink|TelegramBot|TelegramAuth'
  ./vendor/bin/sail artisan test
  ./vendor/bin/sail bin pint
Zaxira: storage/app/script-backups/<vaqt>-f2t4
Keyingi: kuryer-f2-t5-xodim-menyu.sh
=====================================================
DONE
