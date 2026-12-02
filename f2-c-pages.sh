#!/usr/bin/env bash
# FAZA 2 / C: sahifalarni jonli hodisalarga ulash. Loyiha ildizida ishga tushiring. Qayta ishga tushirsa ham xavfsiz.
set -euo pipefail
test -f artisan || { echo "artisan topilmadi: loyiha ildizida ishga tushiring"; exit 1; }

cat > public/js/live-refresh.js <<'JS'
/*
 * Jonli sahifa yangilash (Blade sahifalar: kuryer, mijoz, TMA). Kerak bo'lgan element:
 *   <div data-live-region="main" data-live-channel="customer.5" data-live-match="42">
 * data-live-channel: bo'shliq bilan ajratilgan private kanallar; data-live-match: faqat shu buyurtma id si uchun (ixtiyoriy).
 * Hodisa kelganda sahifa qayta yuklanadi (tma.js tinglovchilari yangidan o'rnatilishi uchun). Forma maydonida yozayotgan
 * yoki sahifa yashirin bo'lsa, kutadi. Aloqa uzilib tiklansa, o'tkazib yuborilgan hodisalar uchun bir marta yangilaydi.
 */
(function () {
    'use strict';

    var root = document.querySelector('[data-live-region][data-live-channel]');
    if (!root || !window.MagLive) {
        return;
    }

    var channels = (root.getAttribute('data-live-channel') || '').split(/\s+/).filter(Boolean);
    var match = root.getAttribute('data-live-match');
    var timer = null;
    var waiting = false;

    function typing() {
        var el = document.activeElement;

        return !!el && /^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName) && el.type !== 'checkbox' && el.type !== 'radio' && el.type !== 'button' && el.type !== 'submit';
    }

    function refresh() {
        if (document.hidden || typing()) {
            waiting = true;

            return;
        }

        waiting = false;
        window.location.reload();
    }

    function schedule() {
        clearTimeout(timer);
        timer = setTimeout(refresh, 500);
    }

    function onEvent(data) {
        if (match && data && String(data.id) !== String(match)) {
            return;
        }

        schedule();
    }

    channels.forEach(function (name) {
        window.MagLive.private(name, { '*': onEvent });
    });

    document.addEventListener('focusout', function () {
        if (waiting) {
            setTimeout(schedule, 300);
        }
    });

    document.addEventListener('visibilitychange', function () {
        if (!document.hidden && waiting) {
            schedule();
        }
    });

    var wasOffline = false;
    window.MagLive.onStatus(function (status) {
        if (status === 'offline') {
            wasOffline = true;
        } else if (status === 'online' && wasOffline) {
            wasOffline = false;
            schedule();
        }
    });
})();
JS

# live.js dan keyin yuklanadigan skript (ikkalasi defer: tartib saqlanadi)
if ! grep -q 'live-refresh.js' resources/views/partials/live.blade.php; then
  cat > resources/views/partials/live.blade.php <<'BLADE'
@if (\App\Support\Live::enabled())
    <script>window.MAG_LIVE = @json(\App\Support\Live::clientConfig());</script>
    <script src="{{ asset('js/live.js') }}" defer></script>
    <script src="{{ asset('js/live-refresh.js') }}" defer></script>
@endif
BLADE
fi

# Layoutlarga ulash (@stack('scripts') dan oldin)
for L in resources/views/layouts/app.blade.php resources/views/tma/layout.blade.php resources/views/courier/layout.blade.php; do
  if ! grep -q "partials.live" "$L"; then
    cp "$L" "$L.bak-f2c"
    INC="@include('partials.live')" perl -0pi -e 's/^[ \t]*\@stack\(\x27scripts\x27\)[ \t]*\n/    $ENV{INC}\n$&/m' "$L"
  fi
  grep -q "partials.live" "$L" || { echo "XATO: $L ga ulanmadi (zaxira: $L.bak-f2c)"; exit 1; }
done

# Sahifa tarkibini jonli hudud bilan o'rash
wrap() {
  local file="$1" attrs="$2"
  if ! grep -q 'data-live-region' "$file"; then
    cp "$file" "$file.bak-f2c"
    ATTRS="$attrs" perl -0pi -e 's/(\@section\(\x27content\x27\)[ \t]*\n)/$1<div data-live-region="main" style="display:contents" $ENV{ATTRS}>\n/; s/\@endsection[ \t]*\n?\z/<\/div>\n\@endsection\n/' "$file"
  fi
  grep -q 'data-live-region' "$file" || { echo "XATO: $file o'ralmadi (zaxira: $file.bak-f2c)"; exit 1; }
}

COURIER='request()->attributes->get(\x27courier\x27)?->id'
wrap resources/views/pages/order.blade.php   'data-live-channel="customer.{{ auth()->id() }}" data-live-match="{{ $order->id }}"'
wrap resources/views/tma/order.blade.php     'data-live-channel="customer.{{ auth()->id() }}" data-live-match="{{ $order->id }}"'
wrap resources/views/tma/orders.blade.php    'data-live-channel="customer.{{ auth()->id() }}"'
wrap resources/views/courier/open.blade.php  "data-live-channel=\"couriers.open courier.{{ request()->attributes->get('courier')?->id }}\""
wrap resources/views/courier/mine.blade.php  "data-live-channel=\"courier.{{ request()->attributes->get('courier')?->id }}\""
wrap resources/views/courier/order.blade.php "data-live-channel=\"courier.{{ request()->attributes->get('courier')?->id }}\" data-live-match=\"{{ \$order->id }}\""

# Kassa (Livewire): hodisada darhol yangilash, poll esa zaxira
C=resources/views/filament/pages/cashier.blade.php
if ! grep -q "__posLive" "$C"; then
  cp "$C" "$C.bak-f2c"
  REPL=$(cat <<'EOT'
        x-init="window.__posLive && window.__posLive(); window.__posLive = window.MagLive ? MagLive.private('orders.staff', { '*': () => { clearTimeout(window.__posT); window.__posT = setTimeout(() => $wire.refreshOrders(), 300); } }) : null"
        wire:poll.{{ \App\Support\Live::enabled() ? '60s' : '10s' }}="refreshOrders"
EOT
)
  export REPL
  perl -0pi -e 's/^[ \t]*wire:poll\.10s="refreshOrders"[ \t]*\n/$ENV{REPL}\n/m' "$C"
fi
grep -q "__posLive" "$C" || { echo "XATO: kassa sahifasi o'zgarmadi (zaxira: $C.bak-f2c)"; exit 1; }

cat > tests/Feature/LivePagesTest.php <<'PHP'
<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Filament\Pages\Cashier;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class LivePagesTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    private function enableLive(): void
    {
        config(['broadcasting.default' => 'reverb', 'live.enabled' => null, 'live.key' => 'test-key']);
    }

    private function order(User $owner): Order
    {
        return Order::create([
            'user_id' => $owner->id,
            'customer_name' => 'Ali',
            'status' => OrderStatus::Pending,
            'total_price' => '12.00',
            'cash_due' => '12.00',
        ]);
    }

    public function test_customer_order_pages_declare_their_live_channel(): void
    {
        $owner = User::factory()->create();
        $order = $this->order($owner);
        $channel = 'data-live-channel="customer.'.$owner->id.'"';

        $this->actingAs($owner)->get(route('orders.show', $order))->assertOk()
            ->assertSee($channel, false)
            ->assertSee('data-live-match="'.$order->id.'"', false)
            ->assertDontSee('live-refresh.js', false);

        $this->actingAs($owner)->get(route('tma.orders.show', $order))->assertOk()->assertSee($channel, false);
        $this->actingAs($owner)->get(route('tma.orders.index'))->assertOk()->assertSee($channel, false);

        $this->enableLive();

        $this->actingAs($owner)->get(route('orders.show', $order))->assertOk()->assertSee('js/live-refresh.js', false);
        $this->actingAs($owner)->get(route('tma.orders.show', $order))->assertOk()->assertSee('js/live-refresh.js', false);
    }

    public function test_courier_pages_listen_to_the_right_channels(): void
    {
        $user = $this->makeCourier();
        $id = $user->courier->id;

        $this->actingAs($user)->get('/courier/open')->assertOk()
            ->assertSee('data-live-channel="couriers.open courier.'.$id.'"', false)
            ->assertDontSee('live-refresh.js', false);

        $this->actingAs($user)->get('/courier/mine')->assertOk()
            ->assertSee('data-live-channel="courier.'.$id.'"', false);

        $this->enableLive();

        $this->actingAs($user)->get('/courier/open')->assertOk()->assertSee('js/live-refresh.js', false);
    }

    public function test_cashier_polls_slowly_only_when_live_is_on(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(Cashier::class)->assertSeeHtml('wire:poll.10s="refreshOrders"');

        $this->enableLive();

        Livewire::test(Cashier::class)
            ->assertSeeHtml('wire:poll.60s="refreshOrders"')
            ->assertSeeHtml("MagLive.private('orders.staff'");
    }
}
PHP

echo "Tayyor. Endi: ./vendor/bin/sail artisan test --filter=LivePagesTest"
