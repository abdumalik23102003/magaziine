#!/usr/bin/env bash
set -euo pipefail
ROOT="$(pwd)"
if [ ! -f "$ROOT/artisan" ]; then echo "Loyiha ildizida ishga tushiring"; exit 1; fi
for f in resources/views/courier/mine.blade.php resources/views/courier/order.blade.php resources/views/courier/_order-card.blade.php public/css/courier.css; do
  if [ ! -f "$ROOT/$f" ]; then echo "Fayl yo'q: $f"; exit 1; fi
done
BK="$ROOT/storage/app/script-backups/$(date +%Y%m%d-%H%M%S)"
mkdir -p "$BK"

backup() {
  local f="$1"
  if [ -f "$ROOT/$f" ]; then
    mkdir -p "$BK/$(dirname "$f")"
    cp "$ROOT/$f" "$BK/$f"
  fi
}

# ---------------------------------------------------------------- tarjimalar (uz/ru/en)
for L in uz ru en; do mkdir -p "$ROOT/lang/$L"; backup "lang/$L/ux_courier.php"; done

cat > "$ROOT/lang/uz/ux_courier.php" <<'EOF'
<?php

/* Kuryer ilovasi: bitta joriy buyurtma (FAZA U, TU.3). */
return [
    'next' => 'Keyingi qadam',
    'others' => 'Boshqa buyurtmalar',
    'call' => "Qo'ng'iroq",
    'map' => 'Xarita',
    'km' => ':d km',
    'meters' => ':d m',
    'eta' => 'Vaqt: :time',
];
EOF

cat > "$ROOT/lang/ru/ux_courier.php" <<'EOF'
<?php

/* Приложение курьера: один текущий заказ (ФАЗА U, TU.3). */
return [
    'next' => 'Следующий шаг',
    'others' => 'Другие заказы',
    'call' => 'Позвонить',
    'map' => 'Карта',
    'km' => ':d км',
    'meters' => ':d м',
    'eta' => 'Время: :time',
];
EOF

cat > "$ROOT/lang/en/ux_courier.php" <<'EOF'
<?php

/* Courier app: one current order (PHASE U, TU.3). */
return [
    'next' => 'Next step',
    'others' => 'Other orders',
    'call' => 'Call',
    'map' => 'Map',
    'km' => ':d km',
    'meters' => ':d m',
    'eta' => 'Time: :time',
];
EOF

# ---------------------------------------------------------------- Support: joriy buyurtma va masofa
backup app/Support/CourierCurrent.php
cat > "$ROOT/app/Support/CourierCurrent.php" <<'EOF'
<?php

namespace App\Support;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;
use Illuminate\Support\Collection;

/** Kuryer ilovasi: "joriy buyurtma" tanlash va unga qolgan masofa. */
final class CourierCurrent
{
    /** Kuryer joylashuvi shu daqiqadan eski bo'lsa masofa ko'rsatilmaydi. */
    private const LOCATION_FRESH_MINUTES = 30;

    private static function rank(Order $order): int
    {
        return match ($order->status) {
            OrderStatus::Arrived => 0,
            OrderStatus::OnTheWay => 1,
            OrderStatus::Assigned => 2,
            default => 3,
        };
    }

    /**
     * Joriy buyurtma: avval yetib kelgan, keyin yo'ldagi, keyin tayinlangan; teng bo'lsa eng eskisi.
     *
     * @param  Collection<int, Order>  $orders
     */
    public static function pick(Collection $orders): ?Order
    {
        return $orders
            ->filter(fn (Order $order): bool => self::rank($order) < 3)
            ->sort(fn (Order $a, Order $b): int => [self::rank($a), $a->id] <=> [self::rank($b), $b->id])
            ->first();
    }

    /** Kuryerdan manzilgacha to'g'ri chiziq (km). Lokatsiya yoki yangi joylashuv yo'q bo'lsa null. */
    public static function distanceKm(Order $order, ?Courier $courier): ?float
    {
        if ($courier === null || ! $order->hasLocation() || $courier->last_lat === null || $courier->last_lng === null) {
            return null;
        }

        if ($courier->location_at === null || $courier->location_at->lt(now()->subMinutes(self::LOCATION_FRESH_MINUTES))) {
            return null;
        }

        $lat1 = deg2rad((float) $courier->last_lat);
        $lng1 = deg2rad((float) $courier->last_lng);
        $lat2 = deg2rad((float) $order->delivery_lat);
        $lng2 = deg2rad((float) $order->delivery_lng);

        $a = sin(($lat2 - $lat1) / 2) ** 2 + cos($lat1) * cos($lat2) * sin(($lng2 - $lng1) / 2) ** 2;

        return 6371.0 * 2 * asin(min(1.0, sqrt($a)));
    }

    public static function distanceText(float $km): string
    {
        return $km < 1
            ? (string) __('ux_courier.meters', ['d' => max(10, (int) (round($km * 100) * 10))])
            : (string) __('ux_courier.km', ['d' => number_format($km, 1, '.', '')]);
    }
}
EOF

# ---------------------------------------------------------------- Blade: katta qadam tugmasi
backup resources/views/courier/_step.blade.php
cat > "$ROOT/resources/views/courier/_step.blade.php" <<'EOF'
@php
    $compact = $compact ?? false;
    $next = match ($order->status) {
        \App\Enums\OrderStatus::Assigned => 'on_the_way',
        \App\Enums\OrderStatus::OnTheWay => 'arrived',
        default => null,
    };
@endphp
@if ($next !== null)
    <form method="POST" action="{{ route('courier.orders.advance', $order->id) }}" data-once>
        @csrf
        <span class="muted small cr-next">{{ __('ux_courier.next') }}</span>
        <button type="submit" class="btn cr-step">{{ __('courier.step.'.$next) }}</button>
    </form>
@elseif ($order->status === \App\Enums\OrderStatus::Arrived)
    <form method="POST" action="{{ route('courier.orders.collect', $order->id) }}" data-once>
        @csrf
        @if ($compact)
            <input type="hidden" name="collected_amount" value="{{ $order->cash_due }}">
        @else
            <label>{{ __('courier.collect.amount') }}
                <input type="number" step="0.01" min="0" name="collected_amount" value="{{ $order->cash_due }}">
            </label>
        @endif
        @if ($order->delivery_code)
            <label>{{ __('courier.collect.code') }}
                <input type="text" inputmode="numeric" name="delivery_code" maxlength="16" required>
            </label>
        @endif
        <span class="muted small cr-next">{{ __('ux_courier.next') }}</span>
        <button type="submit" class="btn cr-step">{{ __('courier.step.delivered') }}</button>
    </form>
@endif
EOF

# ---------------------------------------------------------------- Blade: joriy buyurtma kartasi
backup resources/views/courier/_now.blade.php
cat > "$ROOT/resources/views/courier/_now.blade.php" <<'EOF'
@php
    $courier = request()->attributes->get('courier');
    $km = \App\Support\CourierCurrent::distanceKm($order, $courier);
    $tz = (string) config('support.hours.timezone', 'Asia/Tashkent');
    $eta = $order->eta_at?->copy()->timezone($tz)->format('H:i');
    $tel = preg_replace('/[^\d+]/', '', (string) $order->phone) ?? '';
    $map = $order->map_url ?? ('https://www.openstreetmap.org/search?query='.urlencode((string) $order->address));
@endphp
<div class="panel cr-now">
    <div class="row">
        <b>{{ \App\Support\CourierText::orderNumber($order) }}</b>
        <span class="muted small">{{ __('courier.status.'.$order->status->value) }}</span>
    </div>

    <a class="cr-addr" href="{{ url('/courier/orders/'.$order->id) }}">{{ $order->address ?: '—' }}</a>

    <div class="row">
        <span class="muted">{{ $order->customer_name }}</span>
        @if ($order->phone)<span>{{ $order->phone }}</span>@endif
    </div>
    <div class="row">
        <span class="muted small">{{ __('courier.card.cash_due') }}</span>
        <b class="cr-cash">{{ \App\Support\CourierText::money($order->cash_due) }}</b>
    </div>

    @if ($km !== null || $eta !== null)
        <div class="row muted small">
            <span>@if ($km !== null){{ \App\Support\CourierCurrent::distanceText($km) }}@endif</span>
            <span>@if ($eta !== null){{ __('ux_courier.eta', ['time' => $eta]) }}@endif</span>
        </div>
    @endif

    <div class="cr-tools">
        @if ($tel !== '')
            <a class="btn btn-soft" href="tel:{{ $tel }}"><i class="bi bi-telephone" aria-hidden="true"></i> {{ __('ux_courier.call') }}</a>
        @endif
        <a class="btn btn-soft" href="{{ $map }}" target="_blank" rel="noopener"><i class="bi bi-geo-alt" aria-hidden="true"></i> {{ __('ux_courier.map') }}</a>
    </div>

    @include('courier._step', ['order' => $order, 'compact' => true])
</div>
EOF

# ---------------------------------------------------------------- Blade: ikkinchi darajali karta (ichma-ich <a><button> yo'q)
backup resources/views/courier/_order-card.blade.php
cat > "$ROOT/resources/views/courier/_order-card.blade.php" <<'EOF'
<div class="panel cr-order">
    <a class="cr-order-link" href="{{ url('/courier/orders/'.$order->id) }}">
        <div class="row">
            <b>{{ \App\Support\CourierText::orderNumber($order) }}</b>
            <span class="muted small">{{ __('courier.status.'.$order->status->value) }}</span>
        </div>
        <div class="row">
            <span class="muted">{{ $order->customer_name }}</span>
            @if ($order->phone)<span>{{ $order->phone }}</span>@endif
        </div>
        @if ($order->address)<div class="row"><span class="muted small">{{ $order->address }}</span></div>@endif
        <div class="row total">
            <span class="muted small">{{ __('courier.card.cash_due') }}</span>
            <b class="cr-cash">{{ \App\Support\CourierText::money($order->cash_due) }}</b>
        </div>
    </a>
    @if (($mode ?? '') === 'open')
        <form method="POST" action="{{ route('courier.orders.take', $order->id) }}" data-once style="margin-top:.5rem">
            @csrf
            <button type="submit" class="btn cr-step">{{ __('courier.step.take') }}</button>
        </form>
    @endif
</div>
EOF

# ---------------------------------------------------------------- Blade: "Menda" (joriy buyurtma tepada)
backup resources/views/courier/mine.blade.php
cat > "$ROOT/resources/views/courier/mine.blade.php" <<'EOF'
@extends('courier.layout')
@section('title', __('courier.list.mine_title'))
@section('content')
<div data-live-region="main" style="display:contents" data-live-channel="courier.{{ request()->attributes->get('courier')?->id }}">
<h1>{{ __('courier.list.mine_title') }}</h1>
@php($current = \App\Support\CourierCurrent::pick($orders))
@if ($orders->isEmpty())
    <p class="muted">{{ __('courier.list.empty_mine') }}</p>
@else
    @if ($current)
        @include('courier._now', ['order' => $current])
    @endif

    @php($rest = $orders->reject(fn ($row) => $current !== null && $row->id === $current->id))
    @if ($rest->isNotEmpty())
        <h2 class="cr-sub">{{ __('ux_courier.others') }}</h2>
        <div class="cr-list">
            @foreach ($rest as $order)
                @include('courier._order-card', ['order' => $order, 'mode' => 'row'])
            @endforeach
        </div>
    @endif
@endif
</div>
@endsection
EOF

# ---------------------------------------------------------------- Blade: buyurtma sahifasi
backup resources/views/courier/order.blade.php
cat > "$ROOT/resources/views/courier/order.blade.php" <<'EOF'
@extends('courier.layout')
@section('title', \App\Support\CourierText::orderNumber($order))
@section('back', url('/courier/mine'))
@section('content')
@php
    $tel = preg_replace('/[^\d+]/', '', (string) $order->phone) ?? '';
    $map = $order->map_url ?? ('https://www.openstreetmap.org/search?query='.urlencode((string) $order->address));
    $isActive = in_array($order->status, [\App\Enums\OrderStatus::Assigned, \App\Enums\OrderStatus::OnTheWay, \App\Enums\OrderStatus::Arrived], true);
@endphp
<div data-live-region="main" style="display:contents" data-live-channel="courier.{{ request()->attributes->get('courier')?->id }}" data-live-match="{{ $order->id }}">
<div class="panel">
    <div class="row"><span class="muted">{{ __('courier.card.order') }}</span><b>{{ \App\Support\CourierText::orderNumber($order) }}</b></div>
    <div class="row"><span class="muted">{{ __('courier.card.status') }}</span><b>{{ __('courier.status.'.$order->status->value) }}</b></div>
    <div class="row"><span class="muted">{{ __('courier.card.customer') }}</span><b>{{ $order->customer_name }}</b></div>
    @if ($order->phone)
        <div class="row"><span class="muted">{{ __('courier.card.phone') }}</span><span>{{ $order->phone }}</span></div>
    @endif
    @if ($order->address)
        <div class="row"><span class="muted">{{ __('courier.card.address') }}</span><span>{{ $order->address }}</span></div>
    @endif
    <div class="cr-tools">
        @if ($tel !== '')
            <a class="btn btn-soft" href="tel:{{ $tel }}"><i class="bi bi-telephone" aria-hidden="true"></i> {{ __('ux_courier.call') }}</a>
        @endif
        <a class="btn btn-soft" href="{{ $map }}" target="_blank" rel="noopener"><i class="bi bi-geo-alt" aria-hidden="true"></i> {{ __('ux_courier.map') }}</a>
    </div>
</div>

<div class="panel">
    <h2 style="margin-top: 0">{{ __('courier.card.items') }}</h2>
    <ul class="cr-items">
        @foreach ($order->items as $item)
            <li class="cr-item cr-item-wrap @if ($item->is_unavailable) cr-line-off @endif">
                <span>{{ $item->product_name }}@if ($item->variant_name) — {{ $item->variant_name }}@endif</span>
                <span class="muted">×{{ rtrim(rtrim((string) $item->quantity, '0'), '.') }}</span>
                @if ($isActive)
                    @if ($item->is_unavailable)
                        <form method="POST" action="{{ route('courier.orders.items.available', [$order->id, $item->id]) }}" class="cr-inline">
                            @csrf
                            <button type="submit" class="btn btn-soft">{{ __('courier.unavailable.undo') }}</button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('courier.orders.items.unavailable', [$order->id, $item->id]) }}" class="cr-inline">
                            @csrf
                            <select name="reason" required>
                                @foreach ((array) config('courier.unavailable_reasons') as $key)
                                    <option value="{{ $key }}">{{ __('courier.unavailable.'.$key) }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn btn-soft">{{ __('courier.unavailable.mark') }}</button>
                        </form>
                    @endif
                @endif
            </li>
        @endforeach
    </ul>
    <div class="row total"><span>{{ __('courier.card.cash_due') }}</span><b class="cr-cash">{{ \App\Support\CourierText::money($order->cash_due) }}</b></div>
</div>

@if ($isActive)
    <div class="panel cr-stepbar">
        @include('courier._step', ['order' => $order, 'compact' => false])
    </div>
@endif

@if (in_array($order->status, [\App\Enums\OrderStatus::OnTheWay, \App\Enums\OrderStatus::Arrived], true))
    <div class="panel">
        <h3 style="margin: 0 0 .5rem">{{ __('courier.failed.title') }}</h3>
        <form method="POST" action="{{ route('courier.orders.fail', $order->id) }}" data-confirm="{{ __('courier.failed.confirm') }}">
            @csrf
            <label>{{ __('courier.failed.reason') }}
                <select name="reason" required>
                    @foreach ((array) config('courier.failed_reasons') as $key)
                        <option value="{{ $key }}">{{ __('courier.failed.'.$key) }}</option>
                    @endforeach
                </select>
            </label>
            <label>{{ __('courier.failed.note') }}
                <input type="text" name="note" maxlength="500">
            </label>
            <button type="submit" class="btn btn-danger cr-step">{{ __('courier.failed.submit') }}</button>
        </form>
    </div>
@endif

<p class="muted small"><a href="{{ url('/courier/mine') }}">{{ __('courier.card.back') }}</a></p>
</div>
@endsection
EOF

# ---------------------------------------------------------------- CSS (idempotent)
backup public/css/courier.css
if ! grep -q '\[u-tu3\]' "$ROOT/public/css/courier.css"; then
  cat >> "$ROOT/public/css/courier.css" <<'EOF'

/* [u-tu3] Kuryer ilovasi: joriy buyurtma, katta qadam tugmasi, kamida 48px tugmalar */
.page .btn { min-height: 3rem; }
.cr-now { border-color: rgb(var(--glow) / .55); }
.cr-now .cr-addr { display: block; margin: .35rem 0 .6rem; font-size: 1.3rem; font-weight: 800; line-height: 1.3; color: inherit; text-decoration: none; }
.cr-tools { display: grid; grid-template-columns: repeat(auto-fit, minmax(8rem, 1fr)); gap: .5rem; margin: .75rem 0; }
.cr-tools .btn { width: 100%; }
.cr-next { display: block; margin: .5rem 0 .3rem; }
.cr-step { min-height: 3.5rem; }
.cr-stepbar { position: sticky; bottom: calc(5.5rem + env(safe-area-inset-bottom)); z-index: 5; }
.cr-sub { margin: 1rem 0 .5rem; font-size: 1rem; }
.cr-order-link { display: block; color: inherit; text-decoration: none; }
.cr-item-wrap { flex-wrap: wrap; gap: .4rem; align-items: center; }
.cr-inline { margin: 0; display: flex; gap: .25rem; }
.cr-item select { min-height: 3rem; }
EOF
fi

# ---------------------------------------------------------------- test
backup tests/Feature/CourierNowCardTest.php
cat > "$ROOT/tests/Feature/CourierNowCardTest.php" <<'EOF'
<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Support\CourierCurrent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

/** FAZA U, TU.3: kuryer ilovasi, bitta joriy buyurtma. */
class CourierNowCardTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    private function make(int $id, OrderStatus $status): Order
    {
        return (new Order)->forceFill(['id' => $id, 'status' => $status]);
    }

    private function order(User $courierUser, OrderStatus $status, array $extra = []): Order
    {
        $courier = Courier::query()->where('user_id', $courierUser->id)->firstOrFail();

        return Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali Valiyev',
            'phone' => '+998 90 123 45 67',
            'address' => 'Amir Temur ko\'chasi 1',
            'status' => $status,
            'courier_id' => $courier->id,
            'assigned_at' => now(),
            'total_price' => '25.00',
            'cash_due' => '25.00',
        ] + $extra);
    }

    public function test_current_order_prefers_arrived_then_on_the_way_then_oldest_assigned(): void
    {
        $orders = new Collection([
            $this->make(5, OrderStatus::Assigned),
            $this->make(3, OrderStatus::Assigned),
            $this->make(4, OrderStatus::OnTheWay),
            $this->make(9, OrderStatus::Arrived),
        ]);

        $this->assertSame(9, CourierCurrent::pick($orders)->id);
        $this->assertSame(4, CourierCurrent::pick($orders->reject(fn ($o) => $o->id === 9))->id);
        $this->assertSame(3, CourierCurrent::pick($orders->filter(fn ($o) => $o->status === OrderStatus::Assigned))->id);
        $this->assertNull(CourierCurrent::pick(new Collection));
    }

    public function test_distance_needs_both_locations_and_a_fresh_courier_position(): void
    {
        $order = (new Order)->forceFill(['delivery_lat' => '41.3265000', 'delivery_lng' => '69.2285000']);
        $courier = (new Courier)->forceFill(['last_lat' => '41.3111000', 'last_lng' => '69.2797000', 'location_at' => now()]);

        $this->assertEqualsWithDelta(4.6, CourierCurrent::distanceKm($order, $courier), 0.3);

        $courier->location_at = now()->subMinutes(45);
        $this->assertNull(CourierCurrent::distanceKm($order, $courier));

        $this->assertNull(CourierCurrent::distanceKm((new Order)->forceFill([]), (new Courier)->forceFill(['last_lat' => '41.3', 'last_lng' => '69.2', 'location_at' => now()])));
        $this->assertNull(CourierCurrent::distanceKm($order, null));
    }

    public function test_distance_text_uses_meters_below_one_kilometre(): void
    {
        $this->assertSame('850 m', CourierCurrent::distanceText(0.85));
        $this->assertSame('2.4 km', CourierCurrent::distanceText(2.4));
    }

    public function test_mine_page_shows_one_current_card_with_call_map_and_a_big_step(): void
    {
        $user = $this->makeCourier(onShift: true);
        $current = $this->order($user, OrderStatus::OnTheWay);
        $other = $this->order($user, OrderStatus::Assigned);

        $this->actingAs($user)->get('/courier/mine')
            ->assertOk()
            ->assertSee('tel:+998901234567', false)
            ->assertSee('openstreetmap.org', false)
            ->assertSee(__('ux_courier.next'))
            ->assertSee(__('courier.step.arrived'))
            ->assertSee(route('courier.orders.advance', $current->id), false)
            ->assertDontSee(route('courier.orders.advance', $other->id), false)
            ->assertSee(__('ux_courier.others'))
            ->assertSee(url('/courier/orders/'.$other->id), false);
    }

    public function test_list_cards_have_no_button_nested_inside_a_link(): void
    {
        $user = $this->makeCourier(onShift: true);
        $ready = Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali Valiyev',
            'status' => OrderStatus::Ready,
            'total_price' => '25.00',
            'cash_due' => '25.00',
        ]);

        $html = $this->actingAs($user)->get('/courier/open')->assertOk()->getContent();

        $this->assertStringContainsString(route('courier.orders.take', $ready->id), $html);
        $this->assertDoesNotMatchRegularExpression('#<a\b[^>]*>(?:(?!</a>).)*<form#s', $html);
    }

    public function test_collect_form_appears_only_after_arrival(): void
    {
        $user = $this->makeCourier(onShift: true);
        $onTheWay = $this->order($user, OrderStatus::OnTheWay);
        $arrived = $this->order($user, OrderStatus::Arrived);
        $arrived->forceFill(['delivery_code' => '1234'])->save();

        $this->actingAs($user)->get('/courier/orders/'.$onTheWay->id)->assertOk()
            ->assertDontSee(route('courier.orders.collect', $onTheWay->id), false)
            ->assertSee(route('courier.orders.advance', $onTheWay->id), false);

        $this->actingAs($user)->get('/courier/orders/'.$arrived->id)->assertOk()
            ->assertSee(route('courier.orders.collect', $arrived->id), false)
            ->assertSee('name="delivery_code"', false)
            ->assertSee(__('courier.step.delivered'));
    }

    public function test_translations_have_the_same_keys_in_all_languages(): void
    {
        $keys = fn (string $locale): array => array_keys(Arr::dot(require base_path("lang/{$locale}/ux_courier.php")));

        $this->assertSame($keys('uz'), $keys('ru'));
        $this->assertSame($keys('uz'), $keys('en'));
    }
}
EOF

# ---------------------------------------------------------------- docs/progress.md
PL="$(mktemp)"
cat > "$PL" <<'EOF'
use strict;
use warnings;
use File::Path qw(make_path);
use File::Copy qw(copy);

my $root = $ENV{ROOT};
my $bk = $ENV{BK};

# docs/progress.md: "U" qatori va "FAZA U: holat" bloki (har skript to'liq qayta yozadi)
my $pf = "$root/docs/progress.md";
if (-f $pf) {
  open(my $in, '<:raw', $pf) or die "O'qib bo'lmadi\n";
  my $txt = do { local $/; <$in> };
  close $in;
  my $orig = $txt;

  my $block = <<'BLOCK';
<!-- faza-u:start -->
## FAZA U: holat (TZ 7-bo'lim, TU.1-TU.5)

| Band | Holat | Fayl / skript |
| --- | --- | --- |
| TU.1 UX audit | tayyor | `docs/ux-audit.md`, `u-tu1-audit.sh` |
| TU.2 Kassa: "Nima qilish kerak" navbati | tayyor | `u-tu2-kassa.sh` |
| TU.3 Kuryer ilovasi: bitta joriy buyurtma | tayyor | `u-tu3-kuryer.sh` |
| TU.4 Holat so'zlari/ranglari yagona, bo'sh holatlar | keyingi | |
| TU.5 Birinchi kirish ko'rsatmasi | boshlanmagan | |

Keyingi qadam: TU.4 (holat nomlari va ranglari, bo'sh holatlar), so'ng TU.5. FAZA U tugagach F0.
Skriptlar yozilgan, lekin muallif testlarni yurgizib tasdiqlamaguncha "tayyor" faqat kod yozilganini bildiradi.
<!-- faza-u:end -->
BLOCK

  $txt =~ s/^\| \*\*U \(kassa\/kuryer UX\)\*\* \|.*$/| **U (kassa\/kuryer UX)** | **jarayonda** | Tafsilot pastda: "FAZA U: holat" |/m;

  if ($txt =~ /<!-- faza-u:start -->.*?<!-- faza-u:end -->/s) {
    $txt =~ s/<!-- faza-u:start -->.*?<!-- faza-u:end -->\n?/$block/s;
  } else {
    $txt =~ s/\s*\z/\n\n$block/;
  }

  if ($txt ne $orig) {
    make_path("$bk/docs");
    copy($pf, "$bk/docs/progress.md");
    open(my $out, '>:raw', $pf) or die "Yozib bo'lmadi\n";
    print $out $txt;
    close $out;
  }
}
print "docs/progress.md yangilandi.\n";
EOF
ROOT="$ROOT" BK="$BK" perl "$PL"
rm -f "$PL"

echo
echo "TU.3 tayyor (kuryer ilovasi). Yurgizing:"
echo "  ./vendor/bin/sail artisan view:clear"
echo "  ./vendor/bin/sail artisan test --filter=CourierNowCardTest"
echo "  ./vendor/bin/sail artisan test --filter=CourierOrderListTest"
echo "  ./vendor/bin/sail artisan test --filter=CourierUnavailableItemTest"
echo "  ./vendor/bin/sail artisan test --filter=LivePagesTest"
echo "Keyingi: TU.4 (holat so'zlari va ranglari, bo'sh holatlar)."
