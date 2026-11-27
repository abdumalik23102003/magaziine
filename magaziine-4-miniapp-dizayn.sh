set -euo pipefail

fail() { echo "XATO: $1" >&2; echo "Hech narsa o'zgartirilmadi yoki skript to'xtadi: 4-bosqich (Mini App dizayni)" >&2; exit 1; }
has() { [ -f "$1" ] || fail "$1 topilmadi"; NEEDLE="$2" perl -0777 -e 'open my $f, "<", $ARGV[0] or exit 2; my $c = <$f>; exit(index($c, $ENV{NEEDLE}) >= 0 ? 0 : 1)' "$1" || fail "$1: kutilgan joy topilmadi (fayl boshqacha)"; }
same() { [ -f "$1" ] || fail "$1 topilmadi"; [ "$(shasum -a 256 "$1" | cut -d' ' -f1)" = "$2" ] || fail "$1 o'zgargan, ustidan yozilmaydi"; }
swap() { OLD="$2" NEW="$3" perl -0pi -e '$found ||= s/\Q$ENV{OLD}\E/$ENV{NEW}/; END { die "Anchor topilmadi\n" unless $found }' "$1" || fail "$1"; }

[ -f artisan ] && [ -f composer.json ] || fail "Skriptni loyiha ildizida yurgizing (artisan turgan papka)"

if [ -f tests/Feature/TelegramMiniAppTest.php ]; then echo "4-bosqich (Mini App dizayni): allaqachon qo'llangan."; exit 0; fi

IFS= read -r -d '' OLD1 <<'EOF' || true

        if ($discounted) {
            $query->whereHas('activeVariants', fn (Builder $variants) => $variants->where('discount_percentage', '>', 0));
        }

        return view('tma.catalog', [
EOF
IFS= read -r -d '' NEW1 <<'EOF' || true

        $onSale = fn (Builder $variants) => $variants->where('discount_percentage', '>', 0);

        if ($discounted) {
            $query->whereHas('activeVariants', $onSale);
        }

        // Aksiya bloki faqat filtrsiz bosh sahifada.
        $home = ! $category && $search === '' && ! $discounted && $request->integer('page', 1) <= 1;

        return view('tma.catalog', [
EOF
has app/Http/Controllers/Tma/ShopController.php "$OLD1"
IFS= read -r -d '' OLD2 <<'EOF' || true
            'discounted' => $discounted,
        ]);
EOF
IFS= read -r -d '' NEW2 <<'EOF' || true
            'discounted' => $discounted,
            'home' => $home,
            'deals' => $home
                ? Product::query()->active()->forCard()->whereHas('activeVariants', $onSale)->latest('id')->limit(8)->get()
                : collect(),
        ]);
EOF
has app/Http/Controllers/Tma/ShopController.php "$OLD2"
same public/css/tma.css 3193aafb822ac7e15912d9d415bddfcf4a1a9511eb973d98611a48f5da7f6ef5
IFS= read -r -d '' OLD3 <<'EOF' || true
    tg.expand();
  }

  // Telegramda hisob almashgan bo'lsa (cookie eski hisobniki), qayta kiramiz. Server baribir imzoni tekshiradi.
EOF
IFS= read -r -d '' NEW3 <<'EOF' || true
    tg.expand();
  }

  // Telegram sarlavhasi va foni tanlangan mavzu rangida bo'lsin.
  function paintChrome() {
    if (!tg || !tg.initData || !tg.isVersionAtLeast('6.1')) return;
    const color = getComputedStyle(document.documentElement).getPropertyValue('--body-bg-color').trim();
    if (!/^#[0-9a-f]{6}$/i.test(color)) return;
    tg.setBackgroundColor(color);
    tg.setHeaderColor(tg.isVersionAtLeast('6.9') ? color : 'bg_color');
  }
  paintChrome();
  window.addEventListener('fm:prefs', paintChrome);

  // Telegramda hisob almashgan bo'lsa (cookie eski hisobniki), qayta kiramiz. Server baribir imzoni tekshiradi.
EOF
has public/js/pages/tma.js "$OLD3"
[ ! -e resources/views/tma/card.blade.php ] || fail "resources/views/tma/card.blade.php allaqachon mavjud"
IFS= read -r -d '' OLD4 <<'EOF' || true
    <div class="center">
        <p>Your cart is empty.</p>
EOF
IFS= read -r -d '' NEW4 <<'EOF' || true
    <div class="center">
        <i class="bi bi-bag empty-icon" aria-hidden="true"></i>
        <p>Your cart is empty.</p>
EOF
has resources/views/tma/cart.blade.php "$OLD4"
IFS= read -r -d '' OLD5 <<'EOF' || true

    <div class="row"><span class="muted">Subtotal</span><span>${{ $cart['subtotal'] }}</span></div>
EOF
IFS= read -r -d '' NEW5 <<'EOF' || true

    <div class="panel">
        @if ($cart['qualifies'])
            <b class="accent">🎁 Free delivery unlocked</b>
        @else
            <span class="small">Add <b>${{ $cart['remaining'] }}</b> more for free delivery.</span>
        @endif
        <div class="progress" role="progressbar" aria-label="Free delivery progress" aria-valuenow="{{ (int) $cart['progress'] }}" aria-valuemin="0" aria-valuemax="100"><i style="width: {{ min(100, (int) $cart['progress']) }}%"></i></div>
    </div>

    <div class="panel">
    <div class="row"><span class="muted">Subtotal</span><span>${{ $cart['subtotal'] }}</span></div>
EOF
has resources/views/tma/cart.blade.php "$OLD5"
IFS= read -r -d '' OLD6 <<'EOF' || true
    @unless ($cart['qualifies'])
        <p class="muted small">Add ${{ $cart['remaining'] }} more for free delivery.</p>
    @endunless
    <div class="row total"><span>Total</span><span>${{ $cart['total'] }}</span></div>

EOF
IFS= read -r -d '' NEW6 <<'EOF' || true
    <div class="row total"><span>Total</span><span>${{ $cart['total'] }}</span></div>
    </div>

EOF
has resources/views/tma/cart.blade.php "$OLD6"
same resources/views/tma/catalog.blade.php cb8a38f873baa099be8d7531e0080420add1185a925c77cb68ac1d9248ceca60
IFS= read -r -d '' OLD7 <<'EOF' || true
<html lang="en">
EOF
IFS= read -r -d '' NEW7 <<'EOF' || true
<html lang="en" data-theme="dark" data-tone="dark">
EOF
has resources/views/tma/layout.blade.php "$OLD7"
IFS= read -r -d '' OLD8 <<'EOF' || true
    <script src="https://telegram.org/js/telegram-web-app.js?64"></script>
    <link rel="stylesheet" href="{{ asset('css/tma.css') }}">
EOF
IFS= read -r -d '' NEW8 <<'EOF' || true
    <script src="https://telegram.org/js/telegram-web-app.js?64"></script>
    {{-- Sayt bilan bir xil mavzu va shriftlar. Birinchi ochilishda Telegram yorug' bo'lsa, och yashil mavzu. --}}
    <script src="{{ asset('js/prefs.js') }}"></script>
    <script>
        (function () {
            var tg = window.Telegram && window.Telegram.WebApp;
            var saved = null;
            try { saved = localStorage.getItem('fm_prefs'); } catch (e) { /* bloklangan */ }
            if (!saved && tg && tg.initData && tg.colorScheme === 'light') window.FoodMartPrefs.set('theme', 'mint');
        })();
    </script>
    <link href="https://fonts.gstatic.com" rel="preconnect" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Space+Grotesk:wght@300..700&family=Hanken+Grotesk:wght@300..800&family=Inter:wght@400;500;600;700&family=Lora:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;700&family=Atkinson+Hyperlegible:wght@400;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/themes.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tma.css') }}">
EOF
has resources/views/tma/layout.blade.php "$OLD8"
IFS= read -r -d '' OLD9 <<'EOF' || true
<body data-login="{{ route('tma.login') }}" data-back="@yield('back')" @hasSection('bare') data-bare @endif>
    <main class="page">
EOF
IFS= read -r -d '' NEW9 <<'EOF' || true
<body data-login="{{ route('tma.login') }}" data-back="@yield('back')" @hasSection('bare') data-bare @endif>
    <div class="kinetic-ambient-1" aria-hidden="true"></div>
    <div class="kinetic-ambient-2" aria-hidden="true"></div>

    <main class="page">
EOF
has resources/views/tma/layout.blade.php "$OLD9"
IFS= read -r -d '' OLD10 <<'EOF' || true
<div id="tma-login" class="center" data-url="{{ route('tma.auth') }}">
    <h1>FoodMart</h1>
EOF
IFS= read -r -d '' NEW10 <<'EOF' || true
<div id="tma-login" class="center" data-url="{{ route('tma.auth') }}">
    <i class="bi bi-basket2-fill empty-icon" aria-hidden="true"></i>
    <h1>FoodMart</h1>
EOF
has resources/views/tma/login.blade.php "$OLD10"
IFS= read -r -d '' OLD11 <<'EOF' || true
    <a href="{{ route('tma.home') }}" class="{{ request()->routeIs('tma.home', 'tma.products.show') ? 'on' : '' }}"><b aria-hidden="true">🛍</b>Shop</a>
EOF
IFS= read -r -d '' NEW11 <<'EOF' || true
    <a href="{{ route('tma.home') }}" class="{{ request()->routeIs('tma.home', 'tma.products.show') ? 'on' : '' }}"><i class="bi bi-shop" aria-hidden="true"></i>Shop</a>
EOF
has resources/views/tma/nav.blade.php "$OLD11"
IFS= read -r -d '' OLD12 <<'EOF' || true
        <b aria-hidden="true">🛒</b>Cart
EOF
IFS= read -r -d '' NEW12 <<'EOF' || true
        <i class="bi bi-bag" aria-hidden="true"></i>Cart
EOF
has resources/views/tma/nav.blade.php "$OLD12"
IFS= read -r -d '' OLD13 <<'EOF' || true
    <a href="{{ route('tma.orders.index') }}" class="{{ request()->routeIs('tma.orders.*') ? 'on' : '' }}"><b aria-hidden="true">📦</b>Orders</a>
EOF
IFS= read -r -d '' NEW13 <<'EOF' || true
    <a href="{{ route('tma.orders.index') }}" class="{{ request()->routeIs('tma.orders.*') ? 'on' : '' }}"><i class="bi bi-box-seam" aria-hidden="true"></i>Orders</a>
EOF
has resources/views/tma/nav.blade.php "$OLD13"
same resources/views/tma/order.blade.php d42569dd24393aada072cf4354bccdcbf768e2787d62f84c4143ed4e9ca60519
IFS= read -r -d '' OLD14 <<'EOF' || true
    <div class="center">
        <p>No orders yet.</p>
EOF
IFS= read -r -d '' NEW14 <<'EOF' || true
    <div class="center">
        <i class="bi bi-box-seam empty-icon" aria-hidden="true"></i>
        <p>No orders yet.</p>
EOF
has resources/views/tma/orders.blade.php "$OLD14"
[ ! -e tests/Feature/TelegramMiniAppTest.php ] || fail "tests/Feature/TelegramMiniAppTest.php allaqachon mavjud"

swap app/Http/Controllers/Tma/ShopController.php "$OLD1" "$NEW1"
swap app/Http/Controllers/Tma/ShopController.php "$OLD2" "$NEW2"
cat > public/css/tma.css <<'EOF'
/*
 * Telegram Mini App: sayt bilan bir xil "neon" ko'rinish.
 * Ranglar va shriftlar themes.css dagi o'zgaruvchilardan olinadi (dark, mint, lavender).
 */
:root {
  --bg: var(--body-bg-color);
  --card: rgb(var(--c-surface-carbon) / .74);
  --card-solid: rgb(var(--c-surface-carbon));
  --soft: rgb(var(--c-surface-slate));
  --text: rgb(var(--c-text-crisp));
  --muted: rgb(var(--c-text-muted));
  --accent: rgb(var(--c-primary));
  --accent-ink: rgb(var(--c-primary-ink));
  --accent-text: #04120b;
  --line: var(--border-glass);
  --danger: #e5484d;
  --radius: 1.25rem;
}
* { box-sizing: border-box; }
[hidden] { display: none !important; }
body { margin: 0; min-height: 100vh; background: var(--body-bg); background-color: var(--body-bg-color); background-attachment: fixed; color: var(--body-text); font: .9375rem/1.45 var(--font-body); overflow-x: hidden; -webkit-tap-highlight-color: transparent; }
a { color: inherit; text-decoration: none; }
img { max-width: 100%; }
h1, h2, h3, .display, .price, .total { font-family: var(--font-display); color: var(--text); }
h1 { font-size: 1.5rem; line-height: 1.2; margin: .25rem 0 .75rem; letter-spacing: -.01em; }
h2 { font-size: 1.05rem; margin: 1.4rem 0 .6rem; }
.page { position: relative; z-index: 1; max-width: 640px; margin: 0 auto; padding: .875rem .875rem calc(6.5rem + env(safe-area-inset-bottom)); }
.muted { color: var(--muted); }
.small { font-size: .8125rem; }
.accent { color: var(--accent-ink); }

/* Fon yog'dulari (Settings → Ambient o'chirilsa yashirinadi) */
.kinetic-ambient-1, .kinetic-ambient-2 { position: fixed; z-index: 0; width: 26rem; height: 26rem; border-radius: 50%; pointer-events: none; filter: blur(70px); }
.kinetic-ambient-1 { top: -9rem; right: -9rem; background: radial-gradient(circle, rgb(var(--glow) / .22) 0%, transparent 70%); }
.kinetic-ambient-2 { bottom: 2rem; left: -12rem; background: radial-gradient(circle, rgb(var(--glow-2) / .16) 0%, transparent 70%); }

.glass, .card, .line, .order, .option, .panel { background: var(--card); border: 1px solid var(--line); -webkit-backdrop-filter: blur(16px); backdrop-filter: blur(16px); }
.panel { border-radius: var(--radius); padding: 1rem; margin-bottom: .75rem; }
.center { text-align: center; padding: 3.5rem 1rem; }
.empty-icon { font-size: 2.75rem; color: var(--accent-ink); }
.note { margin: 0 0 .625rem; padding: .625rem .875rem; border-radius: 1rem; background: rgb(var(--glow) / .12); border: 1px solid rgb(var(--glow) / .4); }
.note-error { background: rgb(229 72 77 / .12); border-color: var(--danger); }

.btn { display: inline-flex; align-items: center; justify-content: center; gap: .4rem; border: 1px solid transparent; border-radius: 999px; padding: .7rem 1.2rem; background: var(--accent); color: var(--accent-text); font: 700 .8125rem/1.2 var(--font-display); text-transform: uppercase; letter-spacing: .05em; text-align: center; cursor: pointer; box-shadow: 0 .5rem 1.25rem -.5rem rgb(var(--glow) / .55); transition: transform .15s ease, opacity .15s ease; }
.btn:active { transform: scale(.96); }
.btn:disabled { opacity: .45; box-shadow: none; }
.btn-block { display: flex; width: 100%; margin-top: .75rem; padding: .875rem 1.2rem; }
.btn-ghost { background: var(--card); color: var(--text); border-color: var(--line); box-shadow: none; }
.btn-soft { background: rgb(var(--glow) / .12); color: var(--accent-ink); border-color: rgb(var(--glow) / .4); box-shadow: none; }
.btn-danger { background: transparent; color: var(--danger); border-color: var(--danger); box-shadow: none; }
.btn-small { padding: .45rem .8rem; font-size: .75rem; }
.btn-icon { width: 2.25rem; height: 2.25rem; padding: 0; font-size: 1rem; }

input, textarea, select { width: 100%; border: 1px solid var(--line); border-radius: 1rem; padding: .75rem .875rem; background: var(--card-solid); color: var(--text); font: inherit; font-size: max(1rem, 16px); outline: none; }
input:focus, textarea:focus, select:focus { border-color: var(--accent); box-shadow: 0 0 0 .2rem rgb(var(--glow) / .18); }
input[type="radio"], input[type="checkbox"] { width: 1.15rem; height: 1.15rem; flex: none; accent-color: var(--accent); }
input[type="file"] { padding: .5rem; font-size: .8125rem; }
label { display: block; }
.field { margin-bottom: .75rem; }
.field span { display: block; margin-bottom: .3rem; color: var(--muted); font-size: .8125rem; }

/* Bosh sahifa */
.hello { display: flex; align-items: center; gap: .75rem; margin-bottom: .875rem; }
.hello .grow { flex: 1; min-width: 0; }
.hello b { display: block; font: 800 1.15rem/1.25 var(--font-display); color: var(--text); overflow-wrap: anywhere; }
.avatar { display: flex; align-items: center; justify-content: center; flex: none; width: 3rem; height: 3rem; border-radius: 50%; overflow: hidden; background: rgb(var(--glow) / .16); border: 1px solid rgb(var(--glow) / .45); color: var(--accent-ink); font: 800 1.2rem var(--font-display); box-shadow: 0 0 1.2rem rgb(var(--glow) / .3); }
.avatar img { width: 100%; height: 100%; object-fit: cover; }
.hero { position: relative; overflow: hidden; margin-bottom: .875rem; padding: 1.15rem; border-radius: 1.5rem; border: 1px solid rgb(var(--glow) / .4); background: linear-gradient(135deg, rgb(var(--glow) / .26), rgb(var(--glow-2) / .08) 55%, var(--card)); }
.hero h1 { margin: .35rem 0; font-size: 1.45rem; max-width: 15rem; }
.hero p { margin: 0 0 .75rem; max-width: 16rem; }
.hero .art { position: absolute; right: -.5rem; bottom: -1rem; font-size: 5.5rem; line-height: 1; transform: rotate(-10deg); filter: drop-shadow(0 0 1.5rem rgb(var(--glow) / .55)); }
.tag { display: inline-block; padding: .2rem .65rem; border-radius: 999px; background: var(--accent); color: var(--accent-text); font: 800 .6875rem var(--font-display); text-transform: uppercase; letter-spacing: .08em; }
.search { display: flex; gap: .5rem; margin-bottom: .75rem; }
.search input { border-radius: 999px; padding-left: 1.1rem; }
.chips { display: flex; gap: .5rem; overflow-x: auto; margin: 0 -.875rem; padding: 0 .875rem .75rem; scrollbar-width: none; }
.chips a { flex: none; padding: .5rem 1rem; border-radius: 999px; background: var(--card); border: 1px solid var(--line); font-size: .8125rem; font-weight: 600; }
.chips a.on { background: var(--accent); color: var(--accent-text); border-color: var(--accent); font-weight: 800; box-shadow: 0 .35rem 1rem -.35rem rgb(var(--glow) / .7); }
.section-head { display: flex; align-items: baseline; justify-content: space-between; gap: .5rem; margin: .5rem 0 .6rem; }
.section-head h2 { margin: 0; }
.rail { display: flex; gap: .625rem; overflow-x: auto; margin: 0 -.875rem; padding: 0 .875rem .75rem; scroll-snap-type: x mandatory; scroll-padding: 0 .875rem; scrollbar-width: none; }
.rail .card { flex: 0 0 10.5rem; scroll-snap-align: start; }

/* Mahsulot kartasi */
.grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .625rem; }
.card { position: relative; display: flex; flex-direction: column; gap: .35rem; min-width: 0; padding: .625rem; border-radius: var(--radius); }
.thumb { display: flex; align-items: center; justify-content: center; aspect-ratio: 1; border-radius: 1rem; overflow: hidden; background: radial-gradient(circle at 50% 40%, rgb(var(--glow) / .14), rgb(var(--c-surface-slate) / .55)); font-size: 2.5rem; }
.thumb img { width: 100%; height: 100%; object-fit: contain; padding: .35rem; }
.badge { position: absolute; top: .95rem; left: .95rem; z-index: 2; }
.card h3 { margin: .15rem 0 0; font-size: .9rem; line-height: 1.3; overflow-wrap: anywhere; }
.meta { display: flex; justify-content: space-between; gap: .35rem; color: var(--muted); font-size: .75rem; }
.stars { color: #f5b301; white-space: nowrap; }
.buy { display: flex; align-items: center; justify-content: space-between; gap: .4rem; margin-top: auto; }
.buy form { margin: 0; }
.price { font-weight: 800; font-size: 1.05rem; }
.old { margin-left: .35rem; color: var(--muted); text-decoration: line-through; font: 400 .8125rem var(--font-body); }
.pager { display: flex; justify-content: space-between; gap: .5rem; margin-top: .875rem; }

/* Mahsulot sahifasi */
.gallery { display: flex; gap: .5rem; overflow-x: auto; scroll-snap-type: x mandatory; scrollbar-width: none; margin-bottom: .75rem; }
.gallery .thumb { flex: 0 0 100%; scroll-snap-align: center; aspect-ratio: 4 / 3; font-size: 4.5rem; border: 1px solid var(--line); border-radius: 1.5rem; }
.option { display: flex; align-items: center; gap: .625rem; padding: .8rem .875rem; margin-bottom: .5rem; border-radius: 1rem; }
.option:has(input:checked) { border-color: var(--accent); background: rgb(var(--glow) / .12); }
.option .grow { flex: 1; min-width: 0; }

/* Savat va buyurtmalar */
.line { display: flex; gap: .625rem; padding: .625rem; margin-bottom: .5rem; border-radius: var(--radius); }
.line .thumb { flex: 0 0 4.5rem; height: 4.5rem; font-size: 1.6rem; }
.line .grow { flex: 1; min-width: 0; }
.stepper { display: flex; align-items: center; gap: .625rem; margin-top: .5rem; }
.stepper form { margin: 0; }
.progress { height: .5rem; margin-top: .5rem; border-radius: 999px; overflow: hidden; background: var(--soft); }
.progress i { display: block; height: 100%; border-radius: inherit; background: linear-gradient(90deg, rgb(var(--glow-2)), var(--accent)); }
.row { display: flex; justify-content: space-between; gap: .75rem; padding: .3rem 0; }
.sep { border-top: 1px solid var(--line); margin-top: .35rem; padding-top: .625rem; }
.total { border-top: 1px solid var(--line); margin-top: .35rem; padding-top: .625rem; font-size: 1.2rem; font-weight: 800; }
.status { display: inline-block; padding: .15rem .65rem; border-radius: 999px; border: 1px solid currentColor; font-size: .75rem; font-weight: 700; }
.status-pending { color: #d99a00; }
.status-processing, .status-shipped { color: #3b9eff; }
.status-completed { color: #2fb36b; }
.status-cancelled { color: var(--danger); }
.order { display: block; padding: .875rem; margin-bottom: .5rem; border-radius: var(--radius); }
.timeline { display: flex; margin: .25rem 0 0; padding: 0; list-style: none; }
.timeline li { position: relative; flex: 1; text-align: center; color: var(--muted); font-size: .6875rem; }
.timeline li i { position: relative; z-index: 1; display: flex; align-items: center; justify-content: center; width: 2.1rem; height: 2.1rem; margin: 0 auto .3rem; border-radius: 50%; background: var(--soft); border: 1px solid var(--line); font-size: .95rem; }
.timeline li::before { content: ""; position: absolute; top: 1.02rem; left: -50%; width: 100%; height: 2px; background: var(--soft); }
.timeline li:first-child::before { display: none; }
.timeline li.done { color: var(--text); font-weight: 700; }
.timeline li.done i { background: var(--accent); border-color: var(--accent); color: var(--accent-text); box-shadow: 0 0 1rem rgb(var(--glow) / .5); }
.timeline li.done::before { background: var(--accent); }

/* Pastki menyu */
.tabbar { position: fixed; left: .625rem; right: .625rem; bottom: calc(.625rem + env(safe-area-inset-bottom)); z-index: 10; display: flex; max-width: 620px; margin: 0 auto; padding: .3rem; border-radius: 1.5rem; background: rgb(var(--c-surface-carbon) / .86); border: 1px solid var(--line); -webkit-backdrop-filter: blur(20px); backdrop-filter: blur(20px); box-shadow: 0 .75rem 2rem -.75rem rgb(0 0 0 / .45); }
.tabbar a { position: relative; flex: 1; min-width: 0; padding: .45rem .2rem; border-radius: 1.15rem; text-align: center; font-size: .6875rem; font-weight: 600; color: var(--muted); }
.tabbar a i.bi { display: block; font-size: 1.25rem; line-height: 1.35; }
.tabbar a.on { color: var(--accent-ink); background: rgb(var(--glow) / .14); font-weight: 800; }
.count { position: absolute; top: .15rem; left: calc(50% + .4rem); min-width: 1.15rem; padding: 0 .3rem; border-radius: 999px; background: var(--accent); color: var(--accent-text); font-size: .6875rem; font-style: normal; font-weight: 800; line-height: 1.15rem; }
.toast { position: fixed; left: 50%; bottom: calc(5.75rem + env(safe-area-inset-bottom)); transform: translateX(-50%); z-index: 20; width: max-content; max-width: 90%; padding: .625rem 1.1rem; border-radius: 999px; background: var(--accent); color: var(--accent-text); font-weight: 700; font-size: .8125rem; text-align: center; box-shadow: 0 .75rem 2rem -.5rem rgb(var(--glow) / .6); animation: rise .2s ease; }
.toast-error { background: var(--danger); color: #fff; }
@keyframes rise { from { opacity: 0; translate: 0 .5rem; } }
EOF

swap public/js/pages/tma.js "$OLD3" "$NEW3"
mkdir -p resources/views/tma
cat > resources/views/tma/card.blade.php <<'EOF'
@php($variant = $product->cardVariant())
@if ($variant)
    <article class="card">
        @if ($variant->has_discount)
            <span class="tag badge">-{{ $variant->discount_percentage }}%</span>
        @endif
        <a href="{{ route('tma.products.show', $product->slug) }}" class="thumb">
            @if ($product->mainImage)
                <img src="{{ $product->mainImage->url }}" alt="{{ $product->name }}" loading="lazy">
            @else
                <span aria-hidden="true">🛒</span>
            @endif
        </a>
        <h3><a href="{{ route('tma.products.show', $product->slug) }}">{{ $product->name }}</a></h3>
        <div class="meta">
            <span>{{ $variant->name }}</span>
            @if ($product->rating_count > 0)
                <span class="stars">★ {{ number_format((float) $product->rating_avg, 1) }}</span>
            @endif
        </div>
        <div class="buy">
            <span>
                <span class="price">${{ $variant->final_price }}</span>
                @if ($variant->has_discount)
                    <span class="old">${{ $variant->price }}</span>
                @endif
            </span>
            <form method="POST" action="{{ route('cart.items.store') }}" data-ajax>
                @csrf
                <input type="hidden" name="variant_id" value="{{ $variant->id }}">
                <input type="hidden" name="quantity" value="1">
                @if ((float) $variant->stock >= 1)
                    <button type="submit" class="btn btn-icon" aria-label="Add {{ $product->name }} to cart"><i class="bi bi-plus-lg"></i></button>
                @else
                    <button type="button" class="btn btn-ghost btn-small" disabled>Sold out</button>
                @endif
            </form>
        </div>
    </article>
@endif
EOF

swap resources/views/tma/cart.blade.php "$OLD4" "$NEW4"
swap resources/views/tma/cart.blade.php "$OLD5" "$NEW5"
swap resources/views/tma/cart.blade.php "$OLD6" "$NEW6"
cat > resources/views/tma/catalog.blade.php <<'EOF'
@extends('tma.layout')

@section('content')
@php($me = auth()->user())
<header class="hello">
    <span class="avatar" aria-hidden="true">
        @if ($me->avatarUrl())
            <img src="{{ $me->avatarUrl() }}" alt="">
        @else
            {{ mb_strtoupper(mb_substr($me->name, 0, 1)) }}
        @endif
    </span>
    <div class="grow">
        <span class="muted small">Welcome back</span>
        <b>Hi, {{ $me->name }}</b>
    </div>
</header>

@if ($home)
    <section class="hero">
        <span class="tag">Fresh today</span>
        <h1>Organic food, delivered fast</h1>
        <p class="muted small">Free delivery from ${{ number_format((float) config('shop.free_delivery_from'), 0) }}.</p>
        <a href="{{ route('tma.home', ['discounted' => 1]) }}" class="btn btn-small">See deals</a>
        <span class="art" aria-hidden="true">🥑</span>
    </section>
@endif

<form method="GET" action="{{ route('tma.home') }}" class="search" role="search">
    <input type="search" name="q" value="{{ $search }}" maxlength="100" placeholder="Search products" aria-label="Search products">
    @if ($category)
        <input type="hidden" name="category" value="{{ $category->slug }}">
    @endif
    @if ($discounted)
        <input type="hidden" name="discounted" value="1">
    @endif
    <button type="submit" class="btn btn-icon" aria-label="Search" style="width: 3rem; height: auto"><i class="bi bi-search"></i></button>
</form>

<div class="chips">
    <a href="{{ route('tma.home') }}" class="{{ ! $category && ! $discounted ? 'on' : '' }}">All</a>
    <a href="{{ route('tma.home', ['discounted' => 1]) }}" class="{{ $discounted ? 'on' : '' }}">Deals %</a>
    @foreach ($categories as $item)
        <a href="{{ route('tma.home', ['category' => $item->slug]) }}" class="{{ $category?->id === $item->id ? 'on' : '' }}">{{ $item->name }}</a>
    @endforeach
</div>

@if ($deals->isNotEmpty())
    <div class="section-head">
        <h2>Hot deals</h2>
        <a href="{{ route('tma.home', ['discounted' => 1]) }}" class="small accent">View all</a>
    </div>
    <div class="rail">
        @foreach ($deals as $product)
            @include('tma.card', ['product' => $product])
        @endforeach
    </div>
@endif

@if ($products->isEmpty())
    <div class="center">
        <i class="bi bi-search empty-icon" aria-hidden="true"></i>
        <p>Nothing found.</p>
        <a href="{{ route('tma.home') }}" class="btn">Show all products</a>
    </div>
@else
    <div class="section-head">
        <h2>{{ $category?->name ?? ($discounted ? 'Deals' : ($search !== '' ? 'Results' : 'All products')) }}</h2>
        <span class="muted small">{{ $products->total() }} items</span>
    </div>
    <div class="grid">
        @foreach ($products as $product)
            @include('tma.card', ['product' => $product])
        @endforeach
    </div>

    @if ($products->hasPages())
        <div class="pager">
            @if ($products->previousPageUrl())
                <a href="{{ $products->previousPageUrl() }}" class="btn btn-ghost">Previous</a>
            @else
                <span></span>
            @endif
            @if ($products->nextPageUrl())
                <a href="{{ $products->nextPageUrl() }}" class="btn btn-ghost">Next</a>
            @endif
        </div>
    @endif
@endif
@endsection
EOF

swap resources/views/tma/layout.blade.php "$OLD7" "$NEW7"
swap resources/views/tma/layout.blade.php "$OLD8" "$NEW8"
swap resources/views/tma/layout.blade.php "$OLD9" "$NEW9"
swap resources/views/tma/login.blade.php "$OLD10" "$NEW10"
swap resources/views/tma/nav.blade.php "$OLD11" "$NEW11"
swap resources/views/tma/nav.blade.php "$OLD12" "$NEW12"
swap resources/views/tma/nav.blade.php "$OLD13" "$NEW13"
cat > resources/views/tma/order.blade.php <<'EOF'
@extends('tma.layout')

@section('title', $order->number)
@section('back', route('tma.orders.index'))

@section('content')
<h1>Order {{ $order->number }}</h1>
<p>
    <span class="status status-{{ $order->status->value }}">{{ $order->status->label() }}</span>
    <span class="muted small">{{ $order->created_at->format('d M Y, H:i') }}</span>
</p>

@if ($order->status->value !== 'cancelled')
    @php
        $steps = ['pending' => ['Received', 'bi-receipt'], 'processing' => ['Preparing', 'bi-basket'], 'shipped' => ['On the way', 'bi-truck'], 'completed' => ['Delivered', 'bi-check-lg']];
        $reached = array_search($order->status->value, array_keys($steps), true);
    @endphp
    <div class="panel">
        <ol class="timeline">
            @foreach (array_values($steps) as $index => [$label, $icon])
                <li @class(['done' => $index <= $reached])><i class="bi {{ $icon }}" aria-hidden="true"></i>{{ $label }}</li>
            @endforeach
        </ol>
    </div>
@endif

<div class="panel">
    @foreach ($order->items as $item)
        <div class="row">
            <span>{{ $item->product_name }}<br><span class="muted small">{{ $item->variant_name }} &middot; ${{ $item->price }} x {{ (int) $item->quantity }}</span></span>
            <b>${{ number_format((float) $item->price * (float) $item->quantity, 2) }}</b>
        </div>
    @endforeach

    <div class="row sep"><span class="muted">Subtotal</span><span>${{ $order->subtotal }}</span></div>
    @if ((float) $order->tax > 0)
        <div class="row"><span class="muted">Tax</span><span>${{ $order->tax }}</span></div>
    @endif
    <div class="row"><span class="muted">Delivery</span><span>{{ (float) $order->delivery_fee === 0.0 ? 'FREE' : '$'.$order->delivery_fee }}</span></div>
    <div class="row total"><span>Total</span><span>${{ $order->total_price }}</span></div>
</div>

<div class="panel">
    <h2 style="margin-top: 0">Delivery to</h2>
    <p>{{ $order->customer_name }}, {{ $order->phone }}<br><span class="muted">{{ $order->address }}</span></p>
    <p class="muted small">
        {{ config('shop.delivery_methods')[$order->delivery_method]['name'] ?? $order->delivery_method }} &middot;
        {{ config('shop.payment_methods')[$order->payment_method]['name'] ?? $order->payment_method }}
    </p>
</div>

@if ($order->isCancellableByCustomer())
    <form method="POST" action="{{ route('orders.cancel', $order) }}" data-confirm="Cancel this order?">
        @csrf
        <button type="submit" class="btn btn-danger btn-block">Cancel order</button>
    </form>
@endif
@endsection
EOF

swap resources/views/tma/orders.blade.php "$OLD14" "$NEW14"
mkdir -p tests/Feature
cat > tests/Feature/TelegramMiniAppTest.php <<'EOF'
<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TelegramMiniAppTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['name' => 'Mini Buyer']);
        $this->user->forceFill(['telegram_id' => 556])->save();
    }

    public function test_home_uses_the_site_theme_and_shows_deals_only_without_filters(): void
    {
        ProductVariant::factory()
            ->for(Product::factory()->create(['name' => 'Sale Melon', 'slug' => 'sale-melon']))
            ->create(['price' => '10.00', 'discount_percentage' => 20, 'stock' => 5]);

        $this->actingAs($this->user)->get('/tma')
            ->assertOk()
            ->assertSee('css/themes.css', false)
            ->assertSee('js/prefs.js', false)
            ->assertSee('Hi, Mini Buyer')
            ->assertSee('Hot deals')
            ->assertSee('-20%');

        $this->get('/tma?q=melon')->assertOk()->assertSee('Sale Melon')->assertDontSee('Hot deals');
    }
}
EOF

echo "4-bosqich (Mini App dizayni): tayyor (12 fayl)."
