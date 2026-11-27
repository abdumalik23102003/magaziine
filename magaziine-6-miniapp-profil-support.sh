set -euo pipefail

fail() { echo "XATO: $1" >&2; echo "Hech narsa o'zgartirilmadi yoki skript to'xtadi: 6-bosqich (Mini App: profil, sozlamalar, support)" >&2; exit 1; }
has() { [ -f "$1" ] || fail "$1 topilmadi"; NEEDLE="$2" perl -0777 -e 'open my $f, "<", $ARGV[0] or exit 2; my $c = <$f>; exit(index($c, $ENV{NEEDLE}) >= 0 ? 0 : 1)' "$1" || fail "$1: kutilgan joy topilmadi (fayl boshqacha)"; }
same() { [ -f "$1" ] || fail "$1 topilmadi"; [ "$(shasum -a 256 "$1" | cut -d' ' -f1)" = "$2" ] || fail "$1 o'zgargan, ustidan yozilmaydi"; }
swap() { OLD="$2" NEW="$3" perl -0pi -e '$found ||= s/\Q$ENV{OLD}\E/$ENV{NEW}/; END { die "Anchor topilmadi\n" unless $found }' "$1" || fail "$1"; }

[ -f artisan ] && [ -f composer.json ] || fail "Skriptni loyiha ildizida yurgizing (artisan turgan papka)"

if [ -f resources/views/tma/support.blade.php ]; then echo "6-bosqich (Mini App: profil, sozlamalar, support): allaqachon qo'llangan."; exit 0; fi

IFS= read -r -d '' OLD1 <<'EOF' || true
        $request->validate([
            'avatar' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.AvatarService::MAX_KB, 'dimensions:max_width=8000,max_height=8000'],
        ]);
EOF
IFS= read -r -d '' NEW1 <<'EOF' || true
        $request->validate(['avatar' => AvatarService::uploadRules()]);
EOF
has app/Http/Controllers/SettingsController.php "$OLD1"
[ ! -e app/Http/Controllers/Tma/ProfileController.php ] || fail "app/Http/Controllers/Tma/ProfileController.php allaqachon mavjud"
IFS= read -r -d '' OLD2 <<'EOF' || true
    public const MAX_KB = 4096;

EOF
IFS= read -r -d '' NEW2 <<'EOF' || true
    public const MAX_KB = 4096;

    /** @return array<int, string> Sayt va Mini App uchun bitta yuklash qoidasi. */
    public static function uploadRules(): array
    {
        return ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.self::MAX_KB, 'dimensions:max_width=8000,max_height=8000'];
    }

EOF
has app/Services/AvatarService.php "$OLD2"
[ -f public/css/tma.css ] || fail "public/css/tma.css topilmadi"
[ ! -e public/js/pages/tma-support.js ] || fail "public/js/pages/tma-support.js allaqachon mavjud"
[ ! -e resources/views/tma/disconnected.blade.php ] || fail "resources/views/tma/disconnected.blade.php allaqachon mavjud"
IFS= read -r -d '' OLD3 <<'EOF' || true
    <a href="{{ route('tma.orders.index') }}" class="{{ request()->routeIs('tma.orders.*') ? 'on' : '' }}"><i class="bi bi-box-seam" aria-hidden="true"></i>Orders</a>
</nav>
EOF
IFS= read -r -d '' NEW3 <<'EOF' || true
    <a href="{{ route('tma.orders.index') }}" class="{{ request()->routeIs('tma.orders.*') ? 'on' : '' }}"><i class="bi bi-box-seam" aria-hidden="true"></i>Orders</a>
    <a href="{{ route('tma.profile') }}" class="{{ request()->routeIs('tma.profile', 'tma.support') ? 'on' : '' }}"><i class="bi bi-person-circle" aria-hidden="true"></i>Profile</a>
</nav>
EOF
has resources/views/tma/nav.blade.php "$OLD3"
IFS= read -r -d '' OLD4 <<'EOF' || true
</form>

EOF
IFS= read -r -d '' NEW4 <<'EOF' || true
</form>
<a href="{{ route('tma.support') }}" class="btn btn-ghost btn-block"><i class="bi bi-chat-dots" aria-hidden="true"></i> Ask support</a>

EOF
has resources/views/tma/order.blade.php "$OLD4"
[ ! -e resources/views/tma/profile.blade.php ] || fail "resources/views/tma/profile.blade.php allaqachon mavjud"
[ ! -e resources/views/tma/support.blade.php ] || fail "resources/views/tma/support.blade.php allaqachon mavjud"
IFS= read -r -d '' OLD5 <<'EOF' || true
use App\Http\Controllers\Tma\OrderController;
use App\Http\Controllers\Tma\ReviewController;
EOF
IFS= read -r -d '' NEW5 <<'EOF' || true
use App\Http\Controllers\Tma\OrderController;
use App\Http\Controllers\Tma\ProfileController;
use App\Http\Controllers\Tma\ReviewController;
EOF
has routes/tma.php "$OLD5"
IFS= read -r -d '' OLD6 <<'EOF' || true
    Route::view('login', 'tma.login')->name('login');
    Route::post('auth', [AuthController::class, 'store'])->middleware('throttle:20,1,tma-auth')->name('auth');
EOF
IFS= read -r -d '' NEW6 <<'EOF' || true
    Route::view('login', 'tma.login')->name('login');
    Route::view('disconnected', 'tma.disconnected')->name('disconnected');
    Route::post('auth', [AuthController::class, 'store'])->middleware('throttle:20,1,tma-auth')->name('auth');
EOF
has routes/tma.php "$OLD6"
IFS= read -r -d '' OLD7 <<'EOF' || true

        Route::get('favorites', [FavoriteController::class, 'index'])->name('favorites');
EOF
IFS= read -r -d '' NEW7 <<'EOF' || true

        Route::view('support', 'tma.support')->name('support');

        Route::get('profile', [ProfileController::class, 'show'])->name('profile');
        Route::post('profile/avatar', [ProfileController::class, 'updateAvatar'])->middleware('throttle:10,1,tma-avatar')->name('profile.avatar.update');
        Route::delete('profile/avatar', [ProfileController::class, 'destroyAvatar'])->name('profile.avatar.destroy');
        Route::put('profile/telegram', [ProfileController::class, 'updateTelegram'])->name('profile.telegram.update');
        Route::delete('profile/telegram', [ProfileController::class, 'disconnect'])->name('profile.telegram.disconnect');
        Route::post('profile/link', [ProfileController::class, 'link'])->middleware('throttle:5,1,tma-link')->name('profile.link');

        Route::get('favorites', [FavoriteController::class, 'index'])->name('favorites');
EOF
has routes/tma.php "$OLD7"
IFS= read -r -d '' OLD8 <<'EOF' || true
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
EOF
IFS= read -r -d '' NEW8 <<'EOF' || true
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
EOF
has tests/Feature/TelegramMiniAppTest.php "$OLD8"
IFS= read -r -d '' OLD9 <<'EOF' || true
    }
}
EOF
IFS= read -r -d '' NEW9 <<'EOF' || true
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
}
EOF
has tests/Feature/TelegramMiniAppTest.php "$OLD9"

swap app/Http/Controllers/SettingsController.php "$OLD1" "$NEW1"
mkdir -p app/Http/Controllers/Tma
cat > app/Http/Controllers/Tma/ProfileController.php <<'EOF'
<?php

namespace App\Http\Controllers\Tma;

use App\Http\Controllers\Controller;
use App\Services\AvatarService;
use App\Services\TelegramAuthService;
use App\Services\TelegramLinkService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Mini App profili va sozlamalari. Ism, telefon va manzil saytdagi profile.update orqali saqlanadi
 * (bitta qoida), mavzu va shrift esa brauzerda (public/js/prefs.js).
 */
class ProfileController extends Controller
{
    public function show(Request $request): View
    {
        return view('tma.profile', ['user' => $request->user()]);
    }

    public function updateAvatar(Request $request, AvatarService $avatars): RedirectResponse
    {
        $request->validate(['avatar' => AvatarService::uploadRules()]);

        $avatars->store($request->user(), $request->file('avatar'));

        return redirect()->route('tma.profile')->with('status', 'Profile photo updated.');
    }

    public function destroyAvatar(Request $request, AvatarService $avatars): RedirectResponse
    {
        $avatars->remove($request->user());

        return redirect()->route('tma.profile')->with('status', 'Profile photo removed.');
    }

    public function updateTelegram(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'telegram_notifications' => ['nullable', 'boolean'],
            'locale' => ['required', Rule::in((array) config('telegram.locales'))],
        ]);

        $request->user()->forceFill([
            'telegram_notifications' => $request->boolean('telegram_notifications'),
            'locale' => $data['locale'],
        ])->save();

        return redirect()->route('tma.profile')->with('status', 'Telegram settings saved.');
    }

    /** Telegramda ochilgan vaqtinchalik hisobni mavjud sayt hisobiga qo'shadi (email va parol bilan). */
    public function link(Request $request, TelegramLinkService $links, TelegramAuthService $telegram): RedirectResponse
    {
        $current = $request->user();

        abort_unless($current->isTelegramPlaceholder(), 403);

        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $guard = Auth::guard('web');

        if (! $guard->validate($credentials)) {
            return redirect()->route('tma.profile')
                ->withInput($request->only('email'))
                ->withErrors(['link' => 'These details do not match an account.']);
        }

        $account = $guard->getLastAttempted();

        // Boshqa Telegramga ulangan hisob jimgina o'tkazib yuborilmaydi.
        if ($account->telegram_id !== null) {
            return redirect()->route('tma.profile')
                ->withErrors(['link' => 'This account is connected to another Telegram. Disconnect it there first.']);
        }

        $account = $links->link($account, (int) $current->telegram_id, $current->telegram_username);
        $telegram->login($request, $account);

        return redirect()->route('tma.profile')->with('status', 'Accounts connected. Your cart, favorites and orders are now together.');
    }

    public function disconnect(Request $request, TelegramLinkService $links): RedirectResponse
    {
        $links->disconnect($request->user());

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('tma.disconnected');
    }
}
EOF

swap app/Services/AvatarService.php "$OLD2" "$NEW2"
cat >> public/css/tma.css <<'EOF'

/* Profil, sozlamalar, support */
.hello .grow { overflow-wrap: anywhere; }
.choices { display: grid; grid-template-columns: repeat(auto-fit, minmax(6.5rem, 1fr)); gap: .5rem; margin-bottom: .875rem; }
.choices button { padding: .6rem .5rem; border-radius: 1rem; border: 1px solid var(--line); background: var(--soft); color: var(--text); font: 600 .8125rem/1.3 var(--font-body); cursor: pointer; }
.choices button[aria-pressed="true"] { border-color: var(--accent); background: rgb(var(--glow) / .16); box-shadow: 0 0 0 1px var(--accent); }
.choices .dot { display: block; width: 1.25rem; height: 1.25rem; margin: 0 auto .3rem; border-radius: 50%; border: 1px solid var(--line); }
.label { margin: 0 0 .4rem; color: var(--muted); font-size: .8125rem; }
.switch { display: flex; align-items: center; gap: .625rem; margin-bottom: .875rem; }
.switch input { width: 1.25rem; height: 1.25rem; flex: none; accent-color: var(--accent); }
.chat { display: flex; flex-direction: column; gap: .5rem; margin-bottom: .75rem; }
.bubble { max-width: 82%; align-self: flex-start; padding: .6rem .875rem; border-radius: 1.15rem 1.15rem 1.15rem .35rem; background: var(--card); border: 1px solid var(--line); white-space: pre-wrap; overflow-wrap: anywhere; }
.bubble time { display: block; margin-top: .15rem; color: var(--muted); font-size: .6875rem; }
.bubble-mine { align-self: flex-end; border-radius: 1.15rem 1.15rem .35rem 1.15rem; background: rgb(var(--glow) / .16); border-color: rgb(var(--glow) / .45); }
.bubble-system { align-self: center; max-width: 95%; background: transparent; border-style: dashed; color: var(--muted); font-size: .8125rem; text-align: center; }
EOF

mkdir -p public/js/pages
cat > public/js/pages/tma-support.js <<'EOF'
// Mini App support chati: saytdagi support/chat JSON yo'llari bilan ishlaydi.
(function () {
  const root = document.getElementById('tma-support');
  if (!root) return;

  const tg = window.Telegram && window.Telegram.WebApp;
  const list = document.getElementById('tma-messages');
  const empty = document.getElementById('tma-support-empty');
  const hint = document.getElementById('tma-support-hint');
  const closeButton = document.getElementById('tma-support-close');
  const form = document.getElementById('tma-support-form');
  const input = form.querySelector('textarea');
  const send = form.querySelector('[type="submit"]');
  const toast = document.getElementById('tma-toast');
  const every = Math.max(3, Number(root.dataset.every) || 4) * 1000;
  const seen = new Set();
  let last = 0;
  let queue = Promise.resolve();

  function say(message) {
    if (!toast) return;
    toast.textContent = message;
    toast.classList.add('toast-error');
    toast.hidden = false;
    setTimeout(() => { toast.hidden = true; }, 2500);
  }

  async function request(url, options) {
    const res = await fetch(url, Object.assign({ credentials: 'same-origin' }, options, {
      headers: Object.assign({
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
      }, (options || {}).headers),
    }));
    if (res.status === 419) {
      window.location.reload();
      throw new Error('Reloading...');
    }
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(data.message || 'Something went wrong.');
    return data;
  }

  // Matn faqat textContent bilan qo'yiladi (HTML sifatida o'qilmaydi).
  function bubble(message) {
    const el = document.createElement('div');
    el.className = 'bubble';
    if (message.sender_type === 'customer') el.classList.add('bubble-mine');
    if (message.sender_type === 'system') el.classList.add('bubble-system');
    el.textContent = message.body;

    if (message.created_at) {
      const time = document.createElement('time');
      time.textContent = new Date(message.created_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
      el.appendChild(time);
    }
    return el;
  }

  function render(data) {
    let added = false;
    data.messages.forEach((message) => {
      if (seen.has(message.id)) return;
      seen.add(message.id);
      last = Math.max(last, message.id);
      list.appendChild(bubble(message));
      added = true;
    });
    empty.hidden = seen.size > 0;
    hint.hidden = Boolean(data.working);
    closeButton.hidden = !data.conversation;
    if (added) form.scrollIntoView({ block: 'end', behavior: 'smooth' });
  }

  function clear() {
    list.textContent = '';
    seen.clear();
    last = 0;
  }

  // So'rovlar navbat bilan ketadi, bitta xabar ikki marta chizilmaydi.
  function load() {
    queue = queue.then(async () => {
      const url = last ? root.dataset.messages + '?open=1&after=' + last : root.dataset.show + '?open=1';
      render(await request(url));
    }).catch(() => { /* keyingi urinishda */ });
    return queue;
  }

  function loop() {
    setTimeout(async () => {
      if (!document.hidden) await load();
      loop();
    }, every);
  }

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    const body = input.value.trim();
    if (!body || send.disabled) return;
    send.disabled = true;

    try {
      await request(root.dataset.send, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ body }),
      });
      input.value = '';
      await load();
    } catch (e) {
      say(e.message);
    } finally {
      send.disabled = false;
    }
  });

  function closeChat() {
    queue = queue.then(async () => {
      const data = await request(root.dataset.close, { method: 'POST' });
      clear();
      render(data);
    }).catch((e) => say(e.message));
  }

  closeButton.addEventListener('click', () => {
    const question = 'Close this chat?';
    if (tg && tg.initData && tg.showConfirm && tg.isVersionAtLeast('6.2')) {
      tg.showConfirm(question, (yes) => { if (yes) closeChat(); });
    } else if (window.confirm(question)) {
      closeChat();
    }
  });

  load().then(loop);
})();
EOF

mkdir -p resources/views/tma
cat > resources/views/tma/disconnected.blade.php <<'EOF'
@extends('tma.layout')

@section('title', 'Disconnected')
@section('bare', '1')

@section('content')
<div class="center">
    <i class="bi bi-person-check empty-icon" aria-hidden="true"></i>
    <h1>Telegram disconnected</h1>
    <p class="muted">Your website account is unchanged. Opening the shop again starts a new account for this Telegram.</p>
    <a href="{{ route('tma.login') }}" class="btn">Open the shop again</a>
</div>
@endsection
EOF

swap resources/views/tma/nav.blade.php "$OLD3" "$NEW3"
swap resources/views/tma/order.blade.php "$OLD4" "$NEW4"
mkdir -p resources/views/tma
cat > resources/views/tma/profile.blade.php <<'EOF'
@extends('tma.layout')

@section('title', 'Profile')
@section('back', route('tma.home'))

@section('content')
@php($placeholder = $user->isTelegramPlaceholder())
<header class="hello">
    <span class="avatar" id="settings-avatar">
        @if ($user->avatarUrl())
            <img src="{{ $user->avatarUrl() }}" alt="">
        @else
            {{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}
        @endif
    </span>
    <div class="grow">
        <b>{{ $user->name }}</b>
        <span class="muted small">{{ $user->email ?? ($user->telegram_username ? '@'.$user->telegram_username : 'Telegram account') }}</span>
    </div>
</header>

<a href="{{ route('tma.support') }}" class="btn btn-soft btn-block"><i class="bi bi-chat-dots" aria-hidden="true"></i> Chat with support</a>

<h2>Profile photo</h2>
<div class="panel">
    <form method="POST" action="{{ route('tma.profile.avatar.update') }}" enctype="multipart/form-data" data-once>
        @csrf
        <label class="field"><span>JPG, PNG or WebP, up to 4 MB</span>
            <input type="file" name="avatar" id="avatar-input" accept="image/png,image/jpeg,image/webp" required>
        </label>
        <button type="submit" class="btn btn-small">Upload</button>
    </form>
    @if ($user->avatar_path)
        <form method="POST" action="{{ route('tma.profile.avatar.destroy') }}" data-confirm="Remove your profile photo?">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-danger btn-small">Remove photo</button>
        </form>
    @endif
</div>

<h2>My details</h2>
<form method="POST" action="{{ route('profile.update') }}" class="panel" data-once>
    @csrf
    @method('PUT')
    <label class="field"><span>Name</span>
        <input type="text" name="name" value="{{ old('name', $user->name) }}" maxlength="120" required>
    </label>
    <label class="field"><span>Email{{ $user->email === null ? ' (optional)' : '' }}</span>
        <input type="email" name="email" value="{{ old('email', $user->email) }}" maxlength="255" @required($user->email !== null)>
    </label>
    <label class="field"><span>Phone</span>
        <input type="tel" name="phone" value="{{ old('phone', $user->phone) }}" maxlength="32">
    </label>
    <label class="field"><span>Address</span>
        <input type="text" name="address" value="{{ old('address', $user->address) }}" maxlength="255">
    </label>
    <button type="submit" class="btn btn-block">Save</button>
</form>

@if ($placeholder)
    <h2>Already shop on the website?</h2>
    <form method="POST" action="{{ route('tma.profile.link') }}" class="panel" data-once>
        @csrf
        <p class="muted small">Sign in once to use the same account here, in the bot and on the website. Your cart, favorites and orders move with you.</p>
        <label class="field"><span>Website email</span>
            <input type="email" name="email" value="{{ old('email') }}" maxlength="255" autocomplete="username" required>
        </label>
        <label class="field"><span>Password</span>
            <input type="password" name="password" maxlength="255" autocomplete="current-password" required>
        </label>
        <button type="submit" class="btn btn-block">Connect my account</button>
        <p class="muted small">No password (email code, Google or GitHub)? On the website open Settings and press Connect Telegram.</p>
    </form>
@endif

<h2>Telegram</h2>
<div class="panel">
    <form method="POST" action="{{ route('tma.profile.telegram.update') }}" data-once>
        @csrf
        @method('PUT')
        <label class="switch">
            <input type="checkbox" name="telegram_notifications" value="1" @checked($user->telegram_notifications)>
            <span>Send me order updates in the bot</span>
        </label>
        <label class="field"><span>Bot language</span>
            <select name="locale">
                @foreach (['uz' => "O'zbekcha", 'ru' => 'Русский', 'en' => 'English'] as $code => $name)
                    <option value="{{ $code }}" @selected(($user->locale ?? config('telegram.default_locale')) === $code)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <button type="submit" class="btn btn-small">Save</button>
    </form>
    @unless ($placeholder)
        <form method="POST" action="{{ route('tma.profile.telegram.disconnect') }}" data-confirm="Disconnect Telegram from this account?">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-danger btn-small">Disconnect Telegram</button>
        </form>
    @endunless
</div>

<h2>Appearance</h2>
<div class="panel">
    <p class="label">Theme</p>
    <div class="choices" role="group" aria-label="Theme">
        @foreach (['dark' => ['Dark', '#00f59b'], 'mint' => ['Light mint', '#10b981'], 'lavender' => ['Light lavender', '#a78bfa']] as $value => [$name, $color])
            <button type="button" data-pref="theme" data-value="{{ $value }}" aria-pressed="false"><span class="dot" style="background: {{ $color }}"></span>{{ $name }}</button>
        @endforeach
    </div>
    @foreach ([
        'font' => ['Text font', ['jakarta' => 'Jakarta', 'hanken' => 'Hanken', 'inter' => 'Inter', 'atkinson' => 'Easy read', 'system' => 'System', 'serif' => 'Serif', 'mono' => 'Mono']],
        'heading' => ['Headings', ['display' => 'Default', 'body' => 'Same as text', 'serif' => 'Serif']],
        'size' => ['Text size', ['sm' => 'Small', 'md' => 'Default', 'lg' => 'Large', 'xl' => 'Extra large']],
        'motion' => ['Animations', ['full' => 'Full', 'reduced' => 'Reduced']],
        'ambient' => ['Background glow', ['on' => 'On', 'off' => 'Off']],
    ] as $key => [$title, $options])
        <p class="label">{{ $title }}</p>
        <div class="choices" role="group" aria-label="{{ $title }}">
            @foreach ($options as $value => $name)
                <button type="button" data-pref="{{ $key }}" data-value="{{ $value }}" aria-pressed="false">{{ $name }}</button>
            @endforeach
        </div>
    @endforeach
    <button type="button" id="settings-reset" class="btn btn-ghost btn-small">Reset appearance</button>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('js/pages/settings.js') }}"></script>
@endpush
EOF

mkdir -p resources/views/tma
cat > resources/views/tma/support.blade.php <<'EOF'
@extends('tma.layout')

@section('title', 'Support')
@section('back', route('tma.profile'))

@section('content')
<div id="tma-support"
     data-show="{{ route('support.chat.show', [], false) }}"
     data-messages="{{ route('support.chat.messages', [], false) }}"
     data-send="{{ route('support.chat.store', [], false) }}"
     data-close="{{ route('support.chat.close', [], false) }}"
     data-every="{{ (int) config('support.polling.open') }}">
    <h1>Support</h1>
    <p id="tma-support-hint" class="note" hidden>We are offline right now. Write anyway and we will answer soon.</p>
    <p id="tma-support-empty" class="muted small">Ask us anything about your order. Replies appear here and in the bot.</p>
    <div id="tma-messages" class="chat" aria-live="polite"></div>

    <form id="tma-support-form" class="panel">
        <label class="field"><span>Your message</span>
            <textarea name="body" rows="2" maxlength="{{ (int) config('support.max_length') }}" required></textarea>
        </label>
        <button type="submit" class="btn btn-block"><i class="bi bi-send" aria-hidden="true"></i> Send</button>
    </form>
    <button type="button" id="tma-support-close" class="btn btn-ghost btn-block" hidden>Close this chat</button>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('js/pages/tma-support.js') }}"></script>
@endpush
EOF

swap routes/tma.php "$OLD5" "$NEW5"
swap routes/tma.php "$OLD6" "$NEW6"
swap routes/tma.php "$OLD7" "$NEW7"
swap tests/Feature/TelegramMiniAppTest.php "$OLD8" "$NEW8"
swap tests/Feature/TelegramMiniAppTest.php "$OLD9" "$NEW9"
echo "6-bosqich (Mini App: profil, sozlamalar, support): tayyor (12 fayl)."
