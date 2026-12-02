#!/usr/bin/env bash
set -euo pipefail
ROOT="$(pwd)"
if [ ! -f "$ROOT/artisan" ]; then echo "Loyiha ildizida ishga tushiring"; exit 1; fi

# Reverb paketi o'rnatilmagan bo'lsa to'xtaymiz (BROADCAST_CONNECTION=reverb paketsiz ishlamaydi).
if ! grep -q '"laravel/reverb"' "$ROOT/composer.json"; then
  echo "Avval Reverb paketini o'rnating, keyin skriptni qayta yurgizing:"
  echo "  ./vendor/bin/sail composer require laravel/reverb"
  exit 1
fi

BK="$ROOT/storage/app/script-backups/$(date +%Y%m%d-%H%M%S)"
mkdir -p "$BK"

backup() {
  local f="$1"
  if [ -f "$ROOT/$f" ]; then
    mkdir -p "$BK/$(dirname "$f")"
    cp "$ROOT/$f" "$BK/$f"
  fi
}

# ------------------------------------------------------- config/broadcasting.php
if [ -f "$ROOT/config/broadcasting.php" ]; then
  if ! grep -q "'reverb'" "$ROOT/config/broadcasting.php"; then
    echo "config/broadcasting.php bor, lekin 'reverb' ulanishi yo'q. Qo'lda qo'shing yoki faylni o'chirib qayta yurgizing."
    exit 1
  fi
else
  cat > "$ROOT/config/broadcasting.php" <<'EOF'
<?php

return [

    /* Default "null": testlar va BROADCAST_CONNECTION berilmagan muhit hech qayerga ulanmaydi. */
    'default' => env('BROADCAST_CONNECTION', 'null'),

    'connections' => [

        /* Laravel Reverb (websocket). REVERB_HOST: Laravel hodisani yuboradigan manzil (Sail da "reverb" konteyneri). */
        'reverb' => [
            'driver' => 'reverb',
            'key' => env('REVERB_APP_KEY'),
            'secret' => env('REVERB_APP_SECRET'),
            'app_id' => env('REVERB_APP_ID'),
            'options' => [
                'host' => env('REVERB_HOST'),
                'port' => env('REVERB_PORT', 443),
                'scheme' => env('REVERB_SCHEME', 'https'),
                'useTLS' => env('REVERB_SCHEME', 'https') === 'https',
            ],
            'client_options' => [],
        ],

        'log' => [
            'driver' => 'log',
        ],

        'null' => [
            'driver' => 'null',
        ],

    ],

];
EOF
fi

# ----------------------------------------------------------- routes/channels.php
if [ ! -f "$ROOT/routes/channels.php" ]; then
  cat > "$ROOT/routes/channels.php" <<'EOF'
<?php

use Illuminate\Support\Facades\Broadcast;

/*
 * Jonli kanallar (Reverb). Avtorizatsiya: POST /broadcasting/auth (web sessiya).
 * Kanallar keyingi sessiyada qo'shiladi: orders.staff, courier.{id}, customer.{id}.
 */
EOF
fi

# --------------------------------------------------------------------- config/live.php
backup config/live.php
cat > "$ROOT/config/live.php" <<'EOF'
<?php

return [

    /* null bo'lsa BROADCAST_CONNECTION=reverb bo'yicha avtomatik; LIVE_ENABLED=false bilan majburan o'chiriladi. */
    'enabled' => env('LIVE_ENABLED'),

    /* Brauzer ulanadigan websocket: server tomoni REVERB_HOST dan farq qilishi mumkin (Sail da "reverb" va "localhost"). */
    'key' => env('REVERB_APP_KEY'),
    'host' => env('LIVE_WS_HOST'),
    'port' => (int) env('LIVE_WS_PORT', env('REVERB_PORT', 8080)),

    /* http -> ws, https -> wss (https saytda faqat wss ishlaydi). */
    'scheme' => env('LIVE_WS_SCHEME', env('REVERB_SCHEME', 'http')),

];
EOF

# ---------------------------------------------------------------- app/Support/Live.php
mkdir -p "$ROOT/app/Support"
backup app/Support/Live.php
cat > "$ROOT/app/Support/Live.php" <<'EOF'
<?php

namespace App\Support;

/** Jonli yangilanish (Reverb) sozlamalari: sahifalar shu orqali brauzerga ulanish ma'lumotini oladi. */
final class Live
{
    /** Jonli rejim yoqilganmi (kalit bor va Reverb tanlangan). Yoqilmasa sahifalar eski poll bilan ishlaydi. */
    public static function enabled(): bool
    {
        $flag = config('live.enabled');
        $on = $flag === null ? config('broadcasting.default') === 'reverb' : (bool) $flag;

        return $on && filled(config('live.key'));
    }

    /** window.MAG_LIVE uchun (public/js/live.js o'qiydi). @return array<string, mixed> */
    public static function clientConfig(): array
    {
        return [
            'key' => (string) config('live.key'),
            'host' => config('live.host') ?: null,
            'port' => (int) config('live.port'),
            'scheme' => config('live.scheme') === 'https' ? 'wss' : 'ws',
            'authEndpoint' => '/broadcasting/auth',
            'csrf' => csrf_token(),
        ];
    }
}
EOF

# ------------------------------------------------------- Blade partial
mkdir -p "$ROOT/resources/views/partials"
backup resources/views/partials/live.blade.php
cat > "$ROOT/resources/views/partials/live.blade.php" <<'EOF'
@if (\App\Support\Live::enabled())
    <script>window.MAG_LIVE = @json(\App\Support\Live::clientConfig());</script>
    <script src="{{ asset('js/live.js') }}" defer></script>
@endif
EOF

# ------------------------------------------------------- public/js/live.js
mkdir -p "$ROOT/public/js"
backup public/js/live.js
cat > "$ROOT/public/js/live.js" <<'EOF'
/*
 * Jonli yangilanish mijozi (Laravel Reverb, Pusher protokoli). Hech qanday bog'liqlik va build kerak emas.
 * window.MAG_LIVE (partials/live.blade.php) bo'lmasa hech narsa qilmaydi: sahifa avvalgi poll bilan ishlayveradi.
 *
 *   var stop = MagLive.private('orders.staff', { 'order.status': function (data) { ... } });
 *   MagLive.onStatus(function (s) { ... });   // idle | connecting | online | offline
 *
 * Har hodisa window da "maglive:event" (detail: channel, event, data), holat "maglive:status" sifatida ham keladi.
 */
(function () {
    'use strict';

    var cfg = window.MAG_LIVE;
    if (!cfg || !cfg.key || !('WebSocket' in window) || !window.fetch) {
        return;
    }

    var channels = {}; // nom -> { handlers: { hodisa: [fn] }, subscribed, pending }
    var statusListeners = [];
    var socket = null;
    var socketId = null;
    var status = 'idle';
    var attempts = 0;
    var timer = null;

    function parse(text) {
        try {
            return JSON.parse(text);
        } catch (e) {
            return null;
        }
    }

    function setStatus(next) {
        if (status === next) {
            return;
        }
        status = next;
        statusListeners.slice().forEach(function (fn) {
            try { fn(next); } catch (e) { /* tinglovchi xatosi boshqalarga to'sqinlik qilmasin */ }
        });
        window.dispatchEvent(new CustomEvent('maglive:status', { detail: { status: next } }));
    }

    function url() {
        var host = cfg.host || window.location.hostname;

        return cfg.scheme + '://' + host + ':' + cfg.port + '/app/' + encodeURIComponent(cfg.key)
            + '?protocol=7&client=mag-live&version=1.0.0';
    }

    function send(event, data) {
        if (socket && socket.readyState === 1) {
            socket.send(JSON.stringify({ event: event, data: data }));
        }
    }

    function schedule() {
        clearTimeout(timer);
        var delay = Math.min(30000, 1000 * Math.pow(2, attempts));
        attempts += 1;
        timer = setTimeout(connect, delay + Math.random() * 500);
    }

    function connect() {
        if (socket && (socket.readyState === 0 || socket.readyState === 1)) {
            return;
        }

        setStatus('connecting');

        try {
            socket = new WebSocket(url());
        } catch (e) {
            setStatus('offline');
            schedule();

            return;
        }

        socket.onmessage = function (message) { handle(message.data); };
        socket.onerror = function () {
            try { socket.close(); } catch (e) { /* yopilgan */ }
        };
        socket.onclose = function () {
            socketId = null;
            Object.keys(channels).forEach(function (name) {
                channels[name].subscribed = false;
                channels[name].pending = false;
            });
            setStatus('offline');
            schedule();
        };
    }

    function subscribe(name) {
        var channel = channels[name];
        var sid = socketId;
        if (!channel || !sid || channel.subscribed || channel.pending) {
            return;
        }

        var guarded = name.indexOf('private-') === 0 || name.indexOf('presence-') === 0;
        if (!guarded) {
            send('pusher:subscribe', { channel: name });
            channel.subscribed = true;

            return;
        }

        channel.pending = true;

        fetch(cfg.authEndpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-CSRF-TOKEN': cfg.csrf || '',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: new URLSearchParams({ socket_id: sid, channel_name: name }).toString()
        }).then(function (response) {
            if (!response.ok) {
                throw new Error('auth ' + response.status);
            }

            return response.json();
        }).then(function (body) {
            // Auth paytida ulanish almashgan bo'lsa, eskirgan imzo yuborilmaydi.
            if (socketId === sid && channels[name]) {
                send('pusher:subscribe', { auth: body.auth, channel: name });
                channel.subscribed = true;
            }
        }).catch(function () {
            // Ruxsat yo'q yoki tarmoq xatosi: sahifa poll bilan ishlayveradi.
        }).then(function () {
            channel.pending = false;
        });
    }

    function handle(raw) {
        var message = parse(raw);
        if (!message) {
            return;
        }

        var data = typeof message.data === 'string' ? parse(message.data) : message.data;

        if (message.event === 'pusher:connection_established') {
            socketId = data && data.socket_id;
            attempts = 0;
            setStatus('online');
            Object.keys(channels).forEach(subscribe);

            return;
        }

        if (message.event === 'pusher:ping') {
            send('pusher:pong', {});

            return;
        }

        var channel = message.channel && channels[message.channel];
        if (!channel || message.event.indexOf('pusher') === 0) {
            return;
        }

        (channel.handlers[message.event] || []).concat(channel.handlers['*'] || []).forEach(function (fn) {
            try { fn(data, message.event); } catch (e) { /* tinglovchi xatosi boshqalarga to'sqinlik qilmasin */ }
        });

        window.dispatchEvent(new CustomEvent('maglive:event', {
            detail: { channel: message.channel, event: message.event, data: data }
        }));
    }

    function listen(name, events) {
        var channel = channels[name] || (channels[name] = { handlers: {}, subscribed: false, pending: false });
        var added = [];

        Object.keys(events || {}).forEach(function (event) {
            (channel.handlers[event] = channel.handlers[event] || []).push(events[event]);
            added.push([event, events[event]]);
        });

        connect();
        subscribe(name);

        return function stop() {
            var current = channels[name];
            if (!current) {
                return;
            }

            added.forEach(function (pair) {
                var list = current.handlers[pair[0]] || [];
                var index = list.indexOf(pair[1]);
                if (index !== -1) {
                    list.splice(index, 1);
                }
            });

            var left = Object.keys(current.handlers).some(function (event) { return current.handlers[event].length > 0; });
            if (!left) {
                send('pusher:unsubscribe', { channel: name });
                delete channels[name];
            }
        };
    }

    // Tab qaytganda uzilgan ulanish kutmasdan tiklanadi.
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden && Object.keys(channels).length > 0 && status === 'offline') {
            clearTimeout(timer);
            attempts = 0;
            connect();
        }
    });

    window.MagLive = {
        private: function (name, events) { return listen('private-' + name, events); },
        public: function (name, events) { return listen(name, events); },
        status: function () { return status; },
        onStatus: function (fn) {
            statusListeners.push(fn);
            fn(status);
        }
    };
})();
EOF

# ------------------------------------------------- anchorli tahrirlar (idempotent)
PL="$(mktemp)"
cat > "$PL" <<'EOF'
use strict;
use warnings;
use File::Path qw(make_path);
use File::Copy qw(copy);
use File::Basename qw(dirname);

my $root = $ENV{ROOT};
my $bk = $ENV{BK};

my @edits = (

  # ---- /broadcasting/auth marshruti va routes/channels.php
  ['bootstrap/app.php',
   q~    )
    ->withMiddleware(function (Middleware $middleware): void {~,
   q~    )
    ->withBroadcasting(__DIR__.'/../routes/channels.php')
    ->withMiddleware(function (Middleware $middleware): void {~],

  # ---- Filament admin: jonli mijoz (faqat Reverb yoqilganda chiqadi)
  ['app/Providers/Filament/AdminPanelProvider.php',
   q~            ->renderHook(\Filament\View\PanelsRenderHook::HEAD_END, fn () => view('filament.partials.panel-theme'))~,
   q~            ->renderHook(\Filament\View\PanelsRenderHook::HEAD_END, fn () => view('filament.partials.panel-theme'))
            ->renderHook(\Filament\View\PanelsRenderHook::BODY_END, fn () => view('partials.live'))~],

  # ---- Sail: Reverb va navbat konteynerlari
  ['compose.yaml',
   q~    mailpit:
        image: 'axllent/mailpit:latest'~,
   q~    reverb:
        image: 'sail-8.5/app'
        command: 'php artisan reverb:start --host=0.0.0.0 --port=8080'
        ports:
            - '${REVERB_PORT:-8080}:8080'
        environment:
            WWWUSER: '${WWWUSER}'
            LARAVEL_SAIL: 1
        volumes:
            - '.:/var/www/html'
        networks:
            - sail
        depends_on:
            - laravel.test
    queue:
        image: 'sail-8.5/app'
        command: 'php artisan queue:listen --tries=1 --timeout=60'
        environment:
            WWWUSER: '${WWWUSER}'
            LARAVEL_SAIL: 1
        volumes:
            - '.:/var/www/html'
        networks:
            - sail
        depends_on:
            - laravel.test
            - mysql
    mailpit:
        image: 'axllent/mailpit:latest'~],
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
print "bootstrap/app.php, admin panel va compose.yaml yangilandi.\n";
EOF
ROOT="$ROOT" BK="$BK" perl "$PL"
rm -f "$PL"

# ------------------------------------------------------------ .env va .env.example
gen() { openssl rand -hex 16 2>/dev/null || head -c 16 /dev/urandom | od -An -tx1 | tr -d ' \n'; }

add_env() { # fayl, kalit, qiymat: faqat kalit yo'q bo'lsa qo'shadi
  local file="$1" key="$2" value="$3"
  if ! grep -q "^${key}=" "$file"; then
    printf '%s=%s\n' "$key" "$value" >> "$file"
  fi
}

for ENVFILE in .env.example .env; do
  [ -f "$ROOT/$ENVFILE" ] || continue
  backup "$ENVFILE"

  perl -pi -e 's/^BROADCAST_CONNECTION=log\s*$/BROADCAST_CONNECTION=reverb\n/' "$ROOT/$ENVFILE"

  if ! grep -q '^REVERB_APP_KEY=' "$ROOT/$ENVFILE"; then
    printf '\n# Jonli yangilanish (Laravel Reverb). Productionda kalitlarni almashtiring.\n' >> "$ROOT/$ENVFILE"
  fi

  if [ "$ENVFILE" = ".env.example" ]; then
    ID="local"; KEY="local-dev-key"; SECRET="local-dev-secret"
  else
    ID="$(head -c 6 /dev/urandom | od -An -tu4 | tr -d ' \n' | cut -c1-6)"; KEY="$(gen)"; SECRET="$(gen)"
  fi

  add_env "$ROOT/$ENVFILE" REVERB_APP_ID "$ID"
  add_env "$ROOT/$ENVFILE" REVERB_APP_KEY "$KEY"
  add_env "$ROOT/$ENVFILE" REVERB_APP_SECRET "$SECRET"
  # Laravel hodisani shu manzilga yuboradi (Sail: reverb konteyneri). Brauzer LIVE_WS_HOST ga ulanadi.
  add_env "$ROOT/$ENVFILE" REVERB_HOST "reverb"
  add_env "$ROOT/$ENVFILE" REVERB_PORT "8080"
  add_env "$ROOT/$ENVFILE" REVERB_SCHEME "http"
  add_env "$ROOT/$ENVFILE" REVERB_SERVER_HOST "0.0.0.0"
  add_env "$ROOT/$ENVFILE" REVERB_SERVER_PORT "8080"
  add_env "$ROOT/$ENVFILE" LIVE_WS_HOST "localhost"
done

# ------------------------------------------------------------------ hujjat
mkdir -p "$ROOT/docs"
backup docs/live.md
cat > "$ROOT/docs/live.md" <<'EOF'
# Jonli yangilanish (FAZA 2)

Reverb (websocket) + `public/js/live.js` (Pusher protokoli, build kerak emas). Reverb yoki websocket ishlamasa sahifalar eski `wire:poll` bilan ishlayveradi.

## Ishga tushirish (Sail)

    ./vendor/bin/sail up -d            # reverb (8080) va queue konteynerlari ham ko'tariladi
    ./vendor/bin/sail artisan config:clear

Hodisalar `ShouldBroadcast` (navbat orqali): `queue` konteyneri ishlab turishi shart.

## .env

| Kalit | Ma'no |
| --- | --- |
| `BROADCAST_CONNECTION=reverb` | jonli rejim yoqiladi (`log`/`null` bo'lsa o'chiq) |
| `REVERB_APP_ID/KEY/SECRET` | Reverb ilovasi (productionda almashtiring) |
| `REVERB_HOST/PORT/SCHEME` | Laravel hodisani yuboradigan manzil (Sail: `reverb`:8080) |
| `LIVE_WS_HOST` | brauzer ulanadigan host (bo'sh bo'lsa sayt hosti) |
| `LIVE_WS_PORT`, `LIVE_WS_SCHEME` | brauzer porti va `http`/`https` (https saytda `wss`) |
| `LIVE_ENABLED=false` | majburan o'chirish |

## Brauzerda (JS)

    MagLive.private('orders.staff', { 'order.status': function (data) { ... } });
    MagLive.onStatus(function (s) { /* idle | connecting | online | offline */ });

Hodisalar `window` da `maglive:event` va `maglive:status` sifatida ham keladi (Livewire/Alpine uchun).

Kanal avtorizatsiyasi: `POST /broadcasting/auth` (web sessiya), kanallar `routes/channels.php` da.
EOF

# ------------------------------------------------------------------ test
backup tests/Feature/LiveSetupTest.php
cat > "$ROOT/tests/Feature/LiveSetupTest.php" <<'EOF'
<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Live;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LiveSetupTest extends TestCase
{
    use RefreshDatabase;

    private function enableLive(): void
    {
        config(['broadcasting.default' => 'reverb', 'live.enabled' => null, 'live.key' => 'test-key']);
    }

    public function test_live_is_off_by_default_in_tests(): void
    {
        $this->assertSame('null', config('broadcasting.default'));
        $this->assertFalse(Live::enabled());
    }

    public function test_live_needs_reverb_and_a_key(): void
    {
        config(['broadcasting.default' => 'reverb', 'live.enabled' => null, 'live.key' => null]);
        $this->assertFalse(Live::enabled());

        $this->enableLive();
        $this->assertTrue(Live::enabled());

        config(['live.enabled' => false]);
        $this->assertFalse(Live::enabled());
    }

    public function test_client_config_maps_scheme_and_port(): void
    {
        $this->enableLive();
        config(['live.scheme' => 'http', 'live.port' => 8080, 'live.host' => null]);

        $config = Live::clientConfig();
        $this->assertSame('ws', $config['scheme']);
        $this->assertSame(8080, $config['port']);
        $this->assertNull($config['host']);
        $this->assertSame('/broadcasting/auth', $config['authEndpoint']);

        config(['live.scheme' => 'https', 'live.host' => 'live.example.com']);

        $config = Live::clientConfig();
        $this->assertSame('wss', $config['scheme']);
        $this->assertSame('live.example.com', $config['host']);
    }

    public function test_admin_panel_loads_the_live_client_only_when_enabled(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->get('/admin')->assertOk()->assertDontSee('MAG_LIVE', false);

        $this->enableLive();

        $this->get('/admin')->assertOk()
            ->assertSee('MAG_LIVE', false)
            ->assertSee('js/live.js', false);
    }

    public function test_live_client_script_exists(): void
    {
        $this->assertFileExists(public_path('js/live.js'));
        $this->assertStringContainsString('window.MagLive', (string) file_get_contents(public_path('js/live.js')));
    }

    public function test_broadcast_auth_rejects_guests(): void
    {
        if (! class_exists(\Laravel\Reverb\ReverbServiceProvider::class)) {
            $this->markTestSkipped('laravel/reverb o\'rnatilmagan.');
        }

        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test',
            'broadcasting.connections.reverb.options.host' => 'localhost',
            'broadcasting.connections.reverb.options.port' => 8080,
            'broadcasting.connections.reverb.options.scheme' => 'http',
            'broadcasting.connections.reverb.options.useTLS' => false,
        ]);

        $this->post('/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => 'private-orders.staff'])
            ->assertForbidden();
    }
}
EOF

echo
echo "FAZA 2, sessiya A (T2.1) tayyor. Yurgizing:"
echo "  ./vendor/bin/sail up -d            # reverb va queue konteynerlari yangi qo'shildi"
echo "  ./vendor/bin/sail artisan config:clear"
echo "  ./vendor/bin/sail artisan test --filter=LiveSetupTest"
echo "Tekshiruv: sail logs reverb  (\"Starting server on 0.0.0.0:8080\"), admin panelda brauzer konsolida MagLive.status()."
