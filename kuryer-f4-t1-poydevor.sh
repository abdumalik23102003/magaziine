#!/usr/bin/env bash
# kuryer-f4-t1-poydevor.sh  |  FAZA 4, T4.1: /courier marshrutlari, EnsureCourier, layout
# Loyiha ildizida:  bash kuryer-f4-t1-poydevor.sh   (1-3 fazalar qo'llangan bo'lishi kerak)
# Nima qiladi:
#   - routes/courier.php (prefiks /courier, nom courier.*), web.php ga ulanadi
#   - EnsureCourier: Telegram (initData) orqali kirgan FAOL kuryerga ruxsat; kirmagan bo'lsa mavjud tma.login ga yo'naltiradi
#   - courier.layout + pastki tablar (Ochiq / Menda / Tugatilgan), public/css/courier.css
#   - config/courier.php (bir vaqtda faol buyurtmalar limiti, sabablar ro'yxati)
#   - lang/uz, lang/ru, lang/en: courier.php (kuryer tilini foydalanuvchi `locale` idan oladi)
#   - tests/Concerns/MakesCouriers.php: keyingi fazalar testlari uchun yordamchi
# Kuryer jadvali/modeli 2-fazadagi (TZ 2.2): couriers(user_id, phone, status, on_shift, on_pause, ...), User::courier().
set -euo pipefail

[ -f artisan ] || { echo "Xato: loyiha ildizida (artisan turgan papkada) ishga tushiring." >&2; exit 1; }
command -v python3 >/dev/null || { echo "Xato: python3 topilmadi." >&2; exit 1; }
[ -f app/Models/Courier.php ] || { echo "Xato: app/Models/Courier.php topilmadi (2-faza qo'llanmagan)." >&2; exit 1; }
grep -q "function courier" app/Models/User.php || { echo "Xato: User::courier() topilmadi (2-faza T2.1)." >&2; exit 1; }
grep -q "tma.php" routes/web.php || { echo "Xato: routes/web.php da tma.php ulanishi topilmadi." >&2; exit 1; }

TS="$(date +%Y%m%d-%H%M%S)"; BK="storage/app/script-backups/$TS-f4t1"
bk() { if [ -f "$1" ]; then mkdir -p "$BK/$(dirname "$1")"; cp "$1" "$BK/$1"; fi; return 0; }

echo ">> 1/7 Konfiguratsiya"
bk config/courier.php
cat > config/courier.php <<'EOF'
<?php

return [

    /* Bir vaqtda kuryerning qo'lidagi faol (assigned, on_the_way, arrived) buyurtmalar soni. */
    'max_active_orders' => (int) env('COURIER_MAX_ACTIVE_ORDERS', 3),

    /* "Ochiq" va "Tugatilgan" ro'yxatlarida ko'rinadigan eng ko'p buyurtma. */
    'open_orders_limit' => 30,
    'done_limit' => 40,

    /* "Yetkazilmadi" sabablari (kalit: lang/*/courier.php dagi failed.<kalit>). */
    'failed_reasons' => ['no_answer', 'wrong_address', 'refused', 'no_money', 'other'],

    /* "Tovar yo'q" sabablari (kalit: lang/*/courier.php dagi unavailable.<kalit>). */
    'unavailable_reasons' => ['out_of_stock', 'damaged', 'other'],

    /* Pul ko'rinishi: so'mga o'tilganda faqat shu ikki qiymat o'zgaradi (masalan prefiks '' va suffiks ' so\'m'). */
    'currency_prefix' => env('COURIER_CURRENCY_PREFIX', '$'),
    'currency_suffix' => env('COURIER_CURRENCY_SUFFIX', ''),

];
EOF

bk app/Support/CourierText.php
cat > app/Support/CourierText.php <<'EOF'
<?php

namespace App\Support;

/** Kuryer ilovasidagi matn yordamchilari. */
final class CourierText
{
    /** "12.50" -> "$12.50" (prefiks/suffiks config/courier.php da). */
    public static function money(string|int|float|null $amount): string
    {
        return (string) config('courier.currency_prefix').number_format((float) $amount, 2, '.', '').(string) config('courier.currency_suffix');
    }
}
EOF
echo "  yozildi: config/courier.php, app/Support/CourierText.php"

echo ">> 2/7 EnsureCourier"
bk app/Http/Middleware/EnsureCourier.php
cat > app/Http/Middleware/EnsureCourier.php <<'EOF'
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kuryer Mini App (/courier) faqat Telegram orqali kirgan FAOL kuryerga ochiladi.
 * Kirmagan foydalanuvchi mavjud tma.login ga yo'naltiriladi (initData tekshiruvi o'sha yerda).
 * Har so'rovda kuryer holati qayta o'qiladi: bloklangan kuryer darhol chiqib ketadi.
 */
class EnsureCourier
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->telegram_id === null) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Open the courier app from Telegram.'], 401);
            }

            if ($request->isMethod('GET')) {
                $request->session()->put('tma.intended', $request->fullUrl());
            }

            return redirect()->route('tma.login');
        }

        // Kuryer ilovasi foydalanuvchi tilida (bot bilan bir xil locale).
        $locale = (string) $user->locale;
        app()->setLocale(in_array($locale, (array) config('telegram.locales'), true) ? $locale : (string) config('telegram.default_locale'));

        $courier = $user->courier;

        if ($courier === null || ! $this->isActive($courier)) {
            return response()->view('courier.denied', ['blocked' => $courier !== null], 403);
        }

        $request->attributes->set('courier', $courier);

        return $next($request);
    }

    private function isActive(object $courier): bool
    {
        $status = $courier->status;
        $status = $status instanceof \BackedEnum ? $status->value : (string) $status;

        return $status === 'active';
    }
}
EOF
echo "  yozildi: EnsureCourier"

echo ">> 3/7 Marshrutlar"
bk routes/courier.php
cat > routes/courier.php <<'EOF'
<?php

use App\Http\Middleware\EnsureCourier;
use Illuminate\Support\Facades\Route;

// Kuryer Mini App. "web" guruhi ichida (sessiya va CSRF bor): kirish tma.login orqali.
Route::prefix('courier')->name('courier.')->middleware(EnsureCourier::class)->group(function () {
    Route::view('/', 'courier.home')->name('home');

    // [courier-routes] keyingi skriptlar marshrutni shu belgidan oldin qo'shadi.
});
EOF

bk routes/web.php
python3 - <<'PY'
import pathlib
p = pathlib.Path("routes/web.php")
s = p.read_text()
if "courier.php" in s:
    print("  o'zgarishsiz:", p)
else:
    old = "require __DIR__.'/tma.php';"
    assert old in s
    p.write_text(s.replace(old, old + "\nrequire __DIR__.'/courier.php';", 1))
    print("  yangilandi:", p)
PY

echo ">> 4/7 Layout, nav, sahifalar, CSS"
mkdir -p resources/views/courier public/css
cat > resources/views/courier/layout.blade.php <<'EOF'
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" data-theme="dark" data-tone="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="tg-user-id" content="{{ auth()->user()?->telegram_id }}">
    <title>@yield('title', __('courier.app.title'))</title>
    <script src="https://telegram.org/js/telegram-web-app.js?64"></script>
    <script src="{{ asset('js/prefs.js') }}"></script>
    <link href="https://fonts.gstatic.com" rel="preconnect" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Space+Grotesk:wght@300..700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/themes.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tma.css') }}">
    <link rel="stylesheet" href="{{ asset('css/courier.css') }}">
</head>
<body data-login="{{ route('tma.login') }}" data-back="@yield('back')" @hasSection('bare') data-bare @endif>
    <div class="kinetic-ambient-1" aria-hidden="true"></div>
    <div class="kinetic-ambient-2" aria-hidden="true"></div>

    <main class="page">
        @unless (View::hasSection('bare'))
            @includeIf('courier.shift-bar')
        @endunless

        @if (session('status'))
            <p class="note" role="status">{{ session('status') }}</p>
        @endif
        @foreach ($errors->all() as $error)
            <p class="note note-error" role="alert">{{ $error }}</p>
        @endforeach

        @yield('content')
    </main>

    <div id="tma-toast" class="toast" role="status" hidden></div>

    @unless (View::hasSection('bare'))
        @include('courier.nav')
    @endunless

    <script src="{{ asset('js/pages/tma.js') }}"></script>
    @stack('scripts')
</body>
</html>
EOF

cat > resources/views/courier/nav.blade.php <<'EOF'
<nav class="tabbar" aria-label="{{ __('courier.app.title') }}">
    <a href="{{ url('/courier/open') }}" class="{{ request()->is('courier/open') ? 'on' : '' }}"><i class="bi bi-inbox" aria-hidden="true"></i>{{ __('courier.nav.open') }}</a>
    <a href="{{ url('/courier/mine') }}" class="{{ request()->is('courier', 'courier/mine', 'courier/orders/*') ? 'on' : '' }}"><i class="bi bi-bicycle" aria-hidden="true"></i>{{ __('courier.nav.mine') }}</a>
    <a href="{{ url('/courier/done') }}" class="{{ request()->is('courier/done') ? 'on' : '' }}"><i class="bi bi-check2-circle" aria-hidden="true"></i>{{ __('courier.nav.done') }}</a>
</nav>
EOF

cat > resources/views/courier/home.blade.php <<'EOF'
@extends('courier.layout')

@section('title', __('courier.app.title'))

@section('content')
<h1>{{ __('courier.app.hello', ['name' => auth()->user()->name]) }}</h1>
<p class="muted">{{ __('courier.app.intro') }}</p>
@endsection
EOF

cat > resources/views/courier/denied.blade.php <<'EOF'
@extends('courier.layout')

@section('bare', '1')
@section('title', __('courier.app.title'))

@section('content')
<div class="center">
    <i class="bi bi-slash-circle empty-icon" aria-hidden="true"></i>
    <h1>{{ __('courier.app.title') }}</h1>
    <p class="muted">{{ $blocked ? __('courier.denied.blocked') : __('courier.denied.not_courier') }}</p>
</div>
@endsection
EOF

bk public/css/courier.css
cat > public/css/courier.css <<'EOF'
/* Kuryer Mini App: tma.css ustiga qo'shimchalar. */
.cr-bar { display: flex; align-items: center; justify-content: space-between; gap: .5rem; flex-wrap: wrap; }
.cr-bar form { margin: 0; }
.cr-state { font-weight: 700; }
.cr-state.on { color: #4ade80; }
.cr-state.pause { color: #fbbf24; }
.cr-state.off { opacity: .7; }
.cr-actions { display: flex; gap: .5rem; flex-wrap: wrap; }
.cr-order { display: block; color: inherit; text-decoration: none; }
.cr-order .row { align-items: baseline; }
.cr-cash { font-size: 1.35rem; font-weight: 800; }
.cr-tag { display: inline-block; font-size: .7rem; font-weight: 700; padding: .1rem .5rem; border-radius: 999px; background: rgba(251, 191, 36, .18); color: #fbbf24; margin-left: .35rem; }
.cr-step { width: 100%; font-size: 1.15rem; padding: 1rem 1.25rem; }
.cr-line-off { text-decoration: line-through; opacity: .55; }
.cr-call { font-weight: 700; }
.cr-summary { border-left: 3px solid #4ade80; }
EOF
echo "  yozildi: layout, nav, home, denied, css"

echo ">> 5/7 Tarjimalar (uz, ru, en)"
python3 - <<'PY'
import pathlib

FILES = {
"uz": """<?php

return [
    'app' => [
        'title' => 'Kuryer',
        'hello' => 'Salom, :name!',
        'intro' => "Smenani boshlang va ochiq buyurtmalardan oling.",
    ],
    'nav' => [
        'open' => 'Ochiq',
        'mine' => 'Menda',
        'done' => 'Tugatilgan',
    ],
    'denied' => [
        'not_courier' => "Bu bo'lim faqat kuryerlar uchun. Kuryer bo'lish uchun administratordan taklif havolasini so'rang.",
        'blocked' => "Kuryerlik profilingiz bloklangan. Administrator bilan bog'laning.",
    ],
];
""",
"ru": """<?php

return [
    'app' => [
        'title' => 'Курьер',
        'hello' => 'Здравствуйте, :name!',
        'intro' => 'Начните смену и берите заказы из открытых.',
    ],
    'nav' => [
        'open' => 'Открытые',
        'mine' => 'У меня',
        'done' => 'Завершённые',
    ],
    'denied' => [
        'not_courier' => 'Этот раздел только для курьеров. Чтобы стать курьером, попросите у администратора ссылку-приглашение.',
        'blocked' => 'Ваш профиль курьера заблокирован. Свяжитесь с администратором.',
    ],
];
""",
"en": """<?php

return [
    'app' => [
        'title' => 'Courier',
        'hello' => 'Hello, :name!',
        'intro' => 'Start your shift and take orders from the open list.',
    ],
    'nav' => [
        'open' => 'Open',
        'mine' => 'Mine',
        'done' => 'Done',
    ],
    'denied' => [
        'not_courier' => 'This section is for couriers only. Ask the administrator for an invite link to become a courier.',
        'blocked' => 'Your courier profile is blocked. Contact the administrator.',
    ],
];
""",
}
for locale, body in FILES.items():
    path = pathlib.Path(f"lang/{locale}/courier.php")
    if path.exists():
        print("  mavjud (tegilmadi):", path)
        continue
    path.write_text(body)
    print("  yozildi:", path)
PY

echo ">> 6/7 Test yordamchisi va test"
mkdir -p tests/Concerns
cat > tests/Concerns/MakesCouriers.php <<'EOF'
<?php

namespace Tests\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Testlar uchun kuryer yaratish: couriers qatori to'g'ridan-to'g'ri yoziladi (model/fabrika tafsilotlariga bog'lanmaydi). */
trait MakesCouriers
{
    /** Telegramga ulangan mijoz hisobi + kuryer profili. */
    protected function makeCourier(string $status = 'active', ?int $telegramId = null, bool $onShift = false, string $name = 'Test Courier'): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->forceFill(['telegram_id' => $telegramId ?? random_int(100000, 999999999), 'locale' => 'en'])->save();

        DB::table('couriers')->insert([
            'user_id' => $user->id,
            'phone' => '+998901112233',
            'vehicle' => 'none',
            'status' => $status,
            'on_shift' => $onShift,
            'on_pause' => false,
            'shift_started_at' => $onShift ? now() : null,
            'delivery_rate' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($onShift) {
            DB::table('courier_shifts')->insert([
                'courier_id' => (int) DB::table('couriers')->where('user_id', $user->id)->value('id'),
                'started_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $user->fresh();
    }
}
EOF

cat > tests/Feature/CourierAppAccessTest.php <<'EOF'
<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class CourierAppAccessTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    public function test_an_active_courier_opens_the_app(): void
    {
        $courier = $this->makeCourier(name: 'Jasur');

        $this->actingAs($courier)->get('/courier')->assertOk()->assertSee('Jasur');
    }

    public function test_a_guest_is_sent_to_the_telegram_sign_in_and_returns_afterwards(): void
    {
        $this->get('/courier')->assertRedirect(route('tma.login'));

        $this->assertSame(url('/courier'), session('tma.intended'));
    }

    public function test_an_account_without_telegram_is_sent_to_sign_in(): void
    {
        $this->actingAs(User::factory()->create())->get('/courier')->assertRedirect(route('tma.login'));
    }

    public function test_an_ordinary_customer_is_refused(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['telegram_id' => 123456])->save();

        $this->actingAs($user)->get('/courier')->assertForbidden();
    }

    public function test_a_blocked_courier_is_refused_with_a_clear_message(): void
    {
        $courier = $this->makeCourier('blocked');

        $this->actingAs($courier)->get('/courier')->assertForbidden()->assertSee('blocked');
    }

    public function test_the_courier_is_still_an_ordinary_customer(): void
    {
        $courier = $this->makeCourier();

        $this->assertSame('customer', $courier->role->value);
        $this->actingAs($courier)->get('/tma')->assertOk();
    }
}
EOF
echo "  yozildi: tests/Concerns/MakesCouriers.php, tests/Feature/CourierAppAccessTest.php"

echo ">> 7/7 Tayyor"
cat <<'DONE'

==================== T4.1 TAYYOR ====================
/courier: faqat Telegram orqali kirgan faol kuryer. Boshqalar: kirmagan -> tma.login, mijoz/bloklangan -> 403.
Buyruqlar:
  ./vendor/bin/sail artisan test --filter='CourierAppAccess'
  ./vendor/bin/sail artisan test
Zaxira: storage/app/script-backups/<vaqt>-f4t1
Keyingi: kuryer-f4-t2-smena.sh
=====================================================
DONE
