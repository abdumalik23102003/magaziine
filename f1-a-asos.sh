#!/usr/bin/env bash
set -euo pipefail
ROOT="$(pwd)"
if [ ! -f "$ROOT/artisan" ]; then echo "Loyiha ildizida ishga tushiring"; exit 1; fi
if [ ! -f "$ROOT/lang/uz/money.php" ]; then echo "Avval FAZA S skriptlarini yurgizing"; exit 1; fi
BK="$ROOT/storage/app/script-backups/$(date +%Y%m%d-%H%M%S)"
mkdir -p "$BK"
bk() { mkdir -p "$BK/$(dirname "$1")"; if [ -f "$ROOT/$1" ]; then cp "$ROOT/$1" "$BK/$1"; fi; }

mkdir -p "$ROOT/app/Http/Controllers" "$ROOT/resources/views/qa" "$ROOT/lang/uz" "$ROOT/lang/ru" "$ROOT/lang/en"

cat > "$ROOT/config/qa.php" <<'EOF'
<?php

return [

    /* Test rejimi (QA): admin boshqa odam nomidan kiradi. Productionda default o'chiq. */
    'enabled' => (bool) env('QA_MODE', false),

    /* QA yoqilgan muhitda botdan chiqadigan xabarlar haqiqiy Telegramga ketmaydi (qa_outbox). */
    'fake_telegram' => (bool) env('QA_FAKE_TELEGRAM', true),

    /* Productionda QA faqat shu bayroq ham yoqilgan bo'lsa ishlaydi. */
    'allow_production' => (bool) env('QA_ALLOW_PRODUCTION', false),

    /* Bir martalik kirish havolasi umri (soniya). */
    'link_ttl' => (int) env('QA_LINK_TTL', 300),

];
EOF

cat > "$ROOT/app/Support/Qa.php" <<'EOF'
<?php

namespace App\Support;

use Illuminate\Http\Request;

/** QA (test rejimi) holatini o'qish yordamchilari. Hamma narsa config/qa.php bayrog'i ortida. */
final class Qa
{
    public static function enabled(): bool
    {
        if (! (bool) config('qa.enabled')) {
            return false;
        }

        return ! app()->isProduction() || (bool) config('qa.allow_production');
    }

    /** Sessiyada QA kirishi bor va joriy foydalanuvchi aynan shu odam. */
    public static function active(Request $request): bool
    {
        if (! self::enabled() || ! $request->hasSession()) {
            return false;
        }

        $id = $request->session()->get('qa.as_user_id');

        return $id !== null && (int) $request->user()?->getKey() === (int) $id;
    }

    /** Qizil lenta ko'rinadimi (joriy so'rov sessiyasi bo'yicha). */
    public static function bannerVisible(): bool
    {
        return self::enabled() && self::active(request());
    }

    /** Kirishni boshlagan admin (audit va lenta uchun; bir martalik havola orqali kirganda ham bor). */
    public static function adminId(): ?int
    {
        if (! self::enabled() || ! request()->hasSession()) {
            return null;
        }

        $id = request()->session()->get('qa.admin_id');

        return $id === null ? null : (int) $id;
    }

    /** Parolsiz qaytariladigan admin (faqat adminning o'z brauzerida "Chiqish" uchun). */
    public static function impersonatorId(): ?int
    {
        if (! self::enabled() || ! request()->hasSession()) {
            return null;
        }

        $id = request()->session()->get('qa.impersonator_id');

        return $id === null ? null : (int) $id;
    }
}
EOF

cat > "$ROOT/app/Services/QaImpersonation.php" <<'EOF'
<?php

namespace App\Services;

use App\Models\User;
use App\Support\Qa;
use App\Support\Staff;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * "Kim sifatida" almashtirish (faqat QA yoqilganda, faqat admin).
 * Faqat mijoz roli (kuryer ham shu) nomidan kirish mumkin: xodim/hamkor hisoblariga kirib bo'lmaydi.
 */
class QaImpersonation
{
    public const ROLES = ['customer', 'courier'];

    public function __construct(private AuditLogger $audit) {}

    /** @throws \DomainException */
    public function ensure(?User $admin, User $target, string $role): void
    {
        if (! Qa::enabled()) {
            throw new \DomainException((string) __('qa.error.disabled'));
        }

        if (! Staff::isAdmin($admin)) {
            throw new \DomainException((string) __('qa.error.admin_only'));
        }

        if (! in_array($role, self::ROLES, true)) {
            throw new \DomainException((string) __('qa.error.bad_role'));
        }

        if (Staff::role($target) !== 'customer') {
            throw new \DomainException((string) __('qa.error.target_not_allowed'));
        }

        if ($role === 'courier' && ! $target->courier()->exists()) {
            throw new \DomainException((string) __('qa.error.not_courier'));
        }
    }

    /**
     * Joriy brauzer sessiyasida $target sifatida kiradi. Qaytadi: ochiladigan sahifa manzili.
     * $restoreAdmin: adminning o'z brauzerida "Chiqish" parolsiz adminni qaytaradi; bir martalik havola orqali kirganda false.
     */
    public function start(User $admin, User $target, string $role, bool $restoreAdmin = true): string
    {
        $this->ensure($admin, $target, $role);

        $session = request()->session();
        $session->put([
            'qa.as_user_id' => $target->getKey(),
            'qa.as_role' => $role,
            'qa.admin_id' => $admin->getKey(),
        ]);

        if ($restoreAdmin) {
            $session->put('qa.impersonator_id', $admin->getKey());
        } else {
            $session->forget('qa.impersonator_id');
        }

        $this->audit->record('qa.impersonation.start', $target, null, [
            'role' => $role,
            'via' => $restoreAdmin ? 'session' : 'link',
        ], $admin);

        Auth::guard('web')->login($target);

        return $role === 'courier' ? route('courier.home') : route('tma.home');
    }

    /** Chiqish: admin brauzerida adminni qaytaradi, havola orqali kirgan brauzerda shunchaki chiqadi. */
    public function stop(): ?User
    {
        $session = request()->session();
        $targetId = $session->get('qa.as_user_id');

        if ($targetId === null) {
            return null;
        }

        $adminId = $session->get('qa.admin_id');
        $restoreId = $session->get('qa.impersonator_id');
        $target = User::query()->find($targetId);
        $issuer = $adminId === null ? null : User::query()->find($adminId);

        if ($target !== null && $issuer !== null) {
            $this->audit->record('qa.impersonation.stop', $target, null, ['role' => (string) $session->get('qa.as_role')], $issuer);
        }

        $session->forget(['qa.as_user_id', 'qa.as_role', 'qa.admin_id', 'qa.impersonator_id']);

        $admin = $restoreId === null ? null : User::query()->find($restoreId);

        if ($admin !== null && Staff::isAdmin($admin)) {
            Auth::guard('web')->login($admin);

            return $admin;
        }

        Auth::guard('web')->logout();

        return null;
    }

    /** Bir martalik havola (inkognito oyna yoki boshqa brauzer profili uchun). */
    public function issueLink(User $admin, User $target, string $role): string
    {
        $this->ensure($admin, $target, $role);

        $token = Str::random(48);

        Cache::put($this->key($token), [
            'admin_id' => $admin->getKey(),
            'target_id' => $target->getKey(),
            'role' => $role,
        ], now()->addSeconds((int) config('qa.link_ttl', 300)));

        $this->audit->record('qa.link.issued', $target, null, ['role' => $role], $admin);

        return route('qa.enter', ['token' => $token]);
    }

    /** Havolani ishlatadi (bir marta): shu brauzerda target sifatida kiradi. */
    public function consume(string $token): string
    {
        $payload = Cache::pull($this->key($token));

        if (! is_array($payload)) {
            throw new \DomainException((string) __('qa.error.link_invalid'));
        }

        $admin = User::query()->find($payload['admin_id'] ?? 0);
        $target = User::query()->find($payload['target_id'] ?? 0);

        if ($admin === null || $target === null) {
            throw new \DomainException((string) __('qa.error.link_invalid'));
        }

        return $this->start($admin, $target, (string) ($payload['role'] ?? ''), false);
    }

    private function key(string $token): string
    {
        return 'qa.link.'.hash('sha256', $token);
    }
}
EOF

cat > "$ROOT/app/Http/Controllers/QaController.php" <<'EOF'
<?php

namespace App\Http\Controllers;

use App\Services\QaImpersonation;
use App\Support\Qa;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** QA kirish/chiqish. QA o'chiq yoki productionda bo'lsa hamma narsa 404. */
class QaController extends Controller
{
    public function enter(string $token, QaImpersonation $qa): RedirectResponse
    {
        abort_unless(Qa::enabled(), 404);

        try {
            $url = $qa->consume($token);
        } catch (\DomainException) {
            abort(404);
        }

        return redirect($url);
    }

    public function stop(Request $request, QaImpersonation $qa): RedirectResponse
    {
        abort_unless(Qa::enabled(), 404);

        $admin = $qa->stop();

        return $admin !== null ? redirect('/admin') : redirect('/');
    }
}
EOF

cat > "$ROOT/routes/qa.php" <<'EOF'
<?php

use App\Http\Controllers\QaController;
use Illuminate\Support\Facades\Route;

/* Marshrutlar har doim ro'yxatda, lekin controller QA o'chiq bo'lsa 404 qaytaradi. */
Route::prefix('qa')->name('qa.')->group(function () {
    Route::get('enter/{token}', [QaController::class, 'enter'])->middleware('throttle:20,1')->name('enter');
    Route::post('stop', [QaController::class, 'stop'])->name('stop');
});
EOF

cat > "$ROOT/resources/views/qa/banner.blade.php" <<'EOF'
@if (\App\Support\Qa::bannerVisible())
    <style>body{padding-top:42px}</style>
    <div style="position:fixed;top:0;left:0;right:0;z-index:99999;background:#d62828;color:#fff;font:600 13px/1.2 system-ui,sans-serif;padding:8px 10px;padding-top:calc(8px + env(safe-area-inset-top));display:flex;gap:10px;align-items:center;justify-content:center">
        <span>{{ __('qa.banner', ['name' => auth()->user()?->name, 'role' => __('qa.role.'.session('qa.as_role', 'customer'))]) }}</span>
        <form method="POST" action="{{ route('qa.stop') }}" style="margin:0">
            @csrf
            <button type="submit" style="background:#fff;color:#d62828;border:0;border-radius:6px;padding:4px 10px;font:700 12px system-ui,sans-serif">{{ __('qa.exit') }}</button>
        </form>
    </div>
@endif
EOF

cat > "$ROOT/lang/uz/qa.php" <<'EOF'
<?php

return [
    'banner' => 'TEST REJIM: :name sifatida (:role)',
    'exit' => 'Chiqish',
    'role' => ['customer' => 'mijoz', 'courier' => 'kuryer'],
    'error' => [
        'disabled' => 'Test rejimi o\'chiq.',
        'admin_only' => 'Test rejimi faqat admin uchun.',
        'bad_role' => 'Noto\'g\'ri rol.',
        'target_not_allowed' => 'Faqat mijoz (yoki kuryer) hisobiga kirish mumkin.',
        'not_courier' => 'Bu odam kuryer emas.',
        'link_invalid' => 'Havola eskirgan yoki ishlatilgan.',
    ],
];
EOF

cat > "$ROOT/lang/ru/qa.php" <<'EOF'
<?php

return [
    'banner' => 'ТЕСТ-РЕЖИМ: как :name (:role)',
    'exit' => 'Выйти',
    'role' => ['customer' => 'клиент', 'courier' => 'курьер'],
    'error' => [
        'disabled' => 'Тест-режим выключен.',
        'admin_only' => 'Тест-режим только для админа.',
        'bad_role' => 'Неверная роль.',
        'target_not_allowed' => 'Можно входить только как клиент (или курьер).',
        'not_courier' => 'Этот человек не курьер.',
        'link_invalid' => 'Ссылка устарела или уже использована.',
    ],
];
EOF

cat > "$ROOT/lang/en/qa.php" <<'EOF'
<?php

return [
    'banner' => 'TEST MODE: as :name (:role)',
    'exit' => 'Exit',
    'role' => ['customer' => 'customer', 'courier' => 'courier'],
    'error' => [
        'disabled' => 'Test mode is off.',
        'admin_only' => 'Test mode is for admins only.',
        'bad_role' => 'Invalid role.',
        'target_not_allowed' => 'Only customer (or courier) accounts can be impersonated.',
        'not_courier' => 'This person is not a courier.',
        'link_invalid' => 'The link has expired or was already used.',
    ],
];
EOF

bk app/Services/AuditLogger.php
cat > "$ROOT/app/Services/AuditLogger.php" <<'EOF'
<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\Qa;
use Illuminate\Database\Eloquent\Model;

class AuditLogger
{
    /**
     * Aktor yo'q bo'lsa (seeder, console) actor_id bo'sh qoladi. Sezgir maydonlar yozilmaydi.
     * QA (test rejimi) paytida new_values ga haqiqiy admin ID si _via_admin sifatida qo'shiladi.
     */
    public function record(string $action, ?Model $subject = null, ?array $old = null, ?array $new = null, ?User $actor = null): AuditLog
    {
        $actor ??= auth()->user();

        $new = $this->clean($new);
        $via = Qa::adminId();

        if ($via !== null && $via !== (int) $actor?->getKey()) {
            $new = array_merge($new ?? [], ['_via_admin' => $via]);
        }

        return AuditLog::query()->create([
            'actor_id' => $actor?->getKey(),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'old_values' => $this->clean($old),
            'new_values' => $new,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }

    private function clean(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        $masked = (array) config('audit.masked', []);

        $kept = array_filter(
            $values,
            fn ($key) => ! collect($masked)->contains(fn ($needle) => str_contains(strtolower((string) $key), strtolower($needle))),
            ARRAY_FILTER_USE_KEY,
        );

        return $kept === [] ? null : $kept;
    }
}
EOF

PL="$(mktemp)"
cat > "$PL" <<'EOF'
use strict;
use warnings;
use File::Basename qw(dirname);
use File::Path qw(make_path);
use File::Copy qw(copy);

my $root = $ENV{ROOT};
my $bk = $ENV{BK};

my @edits = (
  ['app/Http/Middleware/EnsureTelegramUser.php',
   q~if ($request->user()?->telegram_id === null) {~,
   q~if ($request->user()?->telegram_id === null && ! \App\Support\Qa::active($request)) {~],
  ['app/Http/Middleware/EnsureCourier.php',
   q~if ($user?->telegram_id === null) {~,
   q~if ($user?->telegram_id === null && ! \App\Support\Qa::active($request)) {~],
  ['routes/web.php',
   q~require __DIR__.'/account.php';~,
   qq~require __DIR__.'/account.php';\nrequire __DIR__.'/qa.php';~],
  ['resources/views/tma/layout.blade.php',
   q~</main>~,
   qq~</main>\n\n    \@includeIf('qa.banner')~],
  ['resources/views/courier/layout.blade.php',
   q~</main>~,
   qq~</main>\n\n    \@includeIf('qa.banner')~],
);

my %done;
for my $e (@edits) {
  my ($file, $old, $new) = @$e;
  my $path = "$root/$file";
  die "Fayl yo'q: $file\n" unless -f $path;
  open(my $in, '<:raw', $path) or die "O'qib bo'lmadi: $file\n";
  my $txt = do { local $/; <$in> };
  close $in;
  next if index($txt, $new) >= 0;
  die "Anchor topilmadi: $file => $old\n" if index($txt, $old) < 0;
  unless ($done{$file}++) {
    make_path("$bk/" . dirname($file));
    copy($path, "$bk/$file");
  }
  my $pos = index($txt, $old);
  substr($txt, $pos, length($old), $new);
  open(my $out, '>:raw', $path) or die "Yozib bo'lmadi: $file\n";
  print $out $txt;
  close $out;
}
print "Middleware, marshrut va layout o'zgarishlari qo'llandi.\n";
EOF
ROOT="$ROOT" BK="$BK" perl "$PL"
rm -f "$PL"

if ! grep -q "^QA_MODE=" "$ROOT/.env.example"; then
  bk .env.example
  printf '\nQA_MODE=false\nQA_FAKE_TELEGRAM=true\nQA_ALLOW_PRODUCTION=false\n' >> "$ROOT/.env.example"
fi

cat > "$ROOT/tests/Feature/QaImpersonationTest.php" <<'EOF'
<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\QaImpersonation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class QaImpersonationTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['qa.enabled' => true, 'qa.allow_production' => false]);
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();

        return $admin;
    }

    private function staff(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();

        return $user;
    }

    public function test_config_defaults_are_safe(): void
    {
        $this->assertFalse((bool) config('qa.allow_production'));
        $this->assertTrue((bool) config('qa.fake_telegram'));
    }

    public function test_admin_link_opens_customer_mini_app_without_telegram(): void
    {
        $customer = User::factory()->create();
        $url = app(QaImpersonation::class)->issueLink($this->admin(), $customer, 'customer');

        $this->get($url)->assertRedirect(route('tma.home'));
        $this->get('/tma')->assertOk();
    }

    public function test_link_works_only_once(): void
    {
        $url = app(QaImpersonation::class)->issueLink($this->admin(), User::factory()->create(), 'customer');

        $this->get($url)->assertRedirect();
        $this->post('/qa/stop');
        $this->get($url)->assertNotFound();
    }

    public function test_courier_link_opens_courier_app_without_telegram(): void
    {
        $courier = $this->makeCourier(name: 'Ali Kuryer');
        DB::table('users')->where('id', $courier->id)->update(['telegram_id' => null]);

        $url = app(QaImpersonation::class)->issueLink($this->admin(), $courier->fresh(), 'courier');

        $this->get($url)->assertRedirect(route('courier.home'));
        $this->get('/courier')->assertOk()->assertSee('Ali Kuryer');
    }

    public function test_courier_role_for_a_non_courier_is_refused(): void
    {
        $this->expectException(\DomainException::class);

        app(QaImpersonation::class)->issueLink($this->admin(), User::factory()->create(), 'courier');
    }

    public function test_only_admin_can_issue_links(): void
    {
        $this->expectException(\DomainException::class);

        app(QaImpersonation::class)->issueLink($this->staff('operator'), User::factory()->create(), 'customer');
    }

    public function test_staff_and_other_admins_cannot_be_impersonated(): void
    {
        $service = app(QaImpersonation::class);
        $admin = $this->admin();

        foreach (['admin', 'moderator', 'operator', 'partner'] as $role) {
            try {
                $service->issueLink($admin, $this->staff($role), 'customer');
                $this->fail("{$role} hisobiga kirish mumkin bo'lmasligi kerak edi");
            } catch (\DomainException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_everything_is_closed_when_disabled_or_in_production(): void
    {
        $url = app(QaImpersonation::class)->issueLink($this->admin(), User::factory()->create(), 'customer');

        config(['qa.enabled' => false]);
        $this->get($url)->assertNotFound();

        config(['qa.enabled' => true]);
        $this->app->detectEnvironment(fn () => 'production');
        $this->get($url)->assertNotFound();
    }

    public function test_exit_from_link_session_logs_out_and_never_restores_admin(): void
    {
        $url = app(QaImpersonation::class)->issueLink($this->admin(), User::factory()->create(), 'customer');

        $this->get($url);
        $this->post('/qa/stop')->assertRedirect('/');

        $this->assertGuest();
    }

    public function test_exit_in_the_admins_own_browser_restores_the_admin(): void
    {
        $admin = $this->admin();
        $customer = User::factory()->create();

        $this->withSession([
            'qa.as_user_id' => $customer->id,
            'qa.as_role' => 'customer',
            'qa.admin_id' => $admin->id,
            'qa.impersonator_id' => $admin->id,
        ])->actingAs($customer)->post('/qa/stop')->assertRedirect('/admin');

        $this->assertAuthenticatedAs($admin);
    }

    public function test_actions_during_qa_are_audited_with_the_real_admin(): void
    {
        $admin = $this->admin();
        $customer = User::factory()->create();

        $this->withSession([
            'qa.as_user_id' => $customer->id,
            'qa.as_role' => 'customer',
            'qa.admin_id' => $admin->id,
        ])->actingAs($customer)->get('/tma');

        app(AuditLogger::class)->record('qa.test', null, null, ['a' => 1], $customer);

        $log = AuditLog::query()->where('action', 'qa.test')->latest('id')->firstOrFail();

        $this->assertSame($admin->id, $log->new_values['_via_admin']);
    }

    public function test_plain_customer_without_telegram_is_still_sent_to_sign_in(): void
    {
        $this->actingAs(User::factory()->create())->get('/tma')->assertRedirect(route('tma.login'));
    }
}
EOF

echo
echo "FAZA 1, sessiya A tayyor. Yurgizing:"
echo "  ./vendor/bin/sail artisan test --filter=QaImpersonationTest"
echo "  ./vendor/bin/sail artisan test --filter=Courier"
echo "  ./vendor/bin/sail artisan test --filter=TelegramMiniApp"
echo "  ./vendor/bin/sail exec laravel.test ./vendor/bin/pint --dirty"
echo "Qo'lda (tinker): .env da QA_MODE=true, keyin:"
echo "  ./vendor/bin/sail artisan tinker --execute=\"echo app(App\\Services\\QaImpersonation::class)->issueLink(App\\Models\\User::where('role','admin')->first(), App\\Models\\User::where('role','customer')->first(), 'customer');\""
echo "Havolani inkognito oynada oching: tepada qizil TEST REJIM lentasi chiqadi."
