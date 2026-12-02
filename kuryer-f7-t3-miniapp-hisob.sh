#!/usr/bin/env bash
set -euo pipefail
ROOT="$(pwd)"
if [ ! -f "$ROOT/artisan" ]; then echo "Loyiha ildizida ishga tushiring"; exit 1; fi
if [ ! -f "$ROOT/app/Services/CourierLedger.php" ]; then echo "Avval kuryer-f7-t1-ledger.sh ni ishga tushiring"; exit 1; fi
BK="$ROOT/storage/app/script-backups/$(date +%Y%m%d-%H%M%S)"
bk() { mkdir -p "$ROOT/$(dirname "$1")"; if [ -f "$ROOT/$1" ]; then mkdir -p "$BK/$(dirname "$1")"; cp "$ROOT/$1" "$BK/$1"; fi; }
patch() { bk "$1"; F="$1" A="$2" R="$3" perl -0pi -e 'BEGIN{$a=$ENV{A};$r=$ENV{R}} $i=index($_,$a); die "Anchor topilmadi: $ENV{F}\n" if $i<0; substr($_,$i,length($a))=$r' "$ROOT/$1"; }

bk app/Http/Controllers/Courier/AccountController.php
cat > "$ROOT/app/Http/Controllers/Courier/AccountController.php" <<'EOF'
<?php

namespace App\Http\Controllers\Courier;

use App\Http\Controllers\Controller;
use App\Services\CourierLedger;
use Illuminate\Http\Request;
use Illuminate\Contracts\View\View;

/** Kuryer hisobi (Mini App): qarz, ish haqi qoldig'i, bugungi daromad va oxirgi yozuvlar. */
class AccountController extends Controller
{
    public function show(Request $request, CourierLedger $ledger): View
    {
        $courier = $request->attributes->get('courier');

        return view('courier.account', [
            'debt' => $ledger->cashDebt($courier),
            'balance' => $ledger->earningsBalance($courier),
            'today' => $ledger->earnedToday($courier),
            'history' => $ledger->history($courier, 30),
        ]);
    }
}
EOF

bk resources/views/courier/account.blade.php
cat > "$ROOT/resources/views/courier/account.blade.php" <<'EOF'
@extends('courier.layout')

@section('title', __('courier_account.title'))

@section('content')
@php($tz = (string) config('support.hours.timezone', 'Asia/Tashkent'))
<style>
    .ca-hero { text-align: center; }
    .ca-hero .big { display: block; margin: .25rem 0; font-size: 2rem; font-weight: 800; font-family: var(--font-display); }
    .ca-hero .big.owe { color: var(--danger); }
    .ca-grid { display: grid; grid-template-columns: 1fr 1fr; gap: .75rem; }
    .ca-grid .panel { margin-bottom: 0; }
    .ca-grid b { display: block; margin-top: .2rem; font-size: 1.15rem; }
    .ca-plus { color: var(--accent-ink); font-weight: 700; }
    .ca-minus { color: var(--danger); font-weight: 700; }
    .ca-row { display: flex; justify-content: space-between; gap: .75rem; padding: .55rem 0; border-top: 1px solid var(--line); }
    .ca-row:first-of-type { border-top: 0; }
</style>

<h1>{{ __('courier_account.title') }}</h1>

<div class="panel ca-hero">
    <span class="muted small">{{ __('courier_account.debt') }}</span>
    <span class="big {{ (float) $debt > 0 ? 'owe' : '' }}">{{ \App\Support\CourierText::money($debt) }}</span>
    <span class="muted small">{{ __('courier_account.debt_hint') }}</span>
</div>

<div class="ca-grid">
    <div class="panel">
        <span class="muted small">{{ __('courier_account.today') }}</span>
        <b>{{ \App\Support\CourierText::money($today) }}</b>
    </div>
    <div class="panel">
        <span class="muted small">{{ __('courier_account.balance') }}</span>
        <b>{{ \App\Support\CourierText::money($balance) }}</b>
    </div>
</div>

<h2 style="margin-top: 1.25rem">{{ __('courier_account.history') }}</h2>
<div class="panel">
    @forelse ($history as $tx)
        <div class="ca-row">
            <div>
                <div>{{ $tx->type->label() }}</div>
                <div class="muted small">
                    {{ $tx->created_at->copy()->timezone($tz)->format('d.m H:i') }}
                    @if ($tx->note) · {{ $tx->note }} @endif
                </div>
            </div>
            <div class="{{ (float) $tx->amount >= 0 ? 'ca-plus' : 'ca-minus' }}">
                {{ (float) $tx->amount >= 0 ? '+' : '−' }}{{ \App\Support\CourierText::money(abs((float) $tx->amount)) }}
            </div>
        </div>
    @empty
        <p class="muted">{{ __('courier_account.empty') }}</p>
    @endforelse
</div>
@endsection
EOF

if ! grep -qF "AccountController" "$ROOT/routes/courier.php"; then
patch routes/courier.php "    // [courier-routes]" "    Route::get('account', [\App\Http\Controllers\Courier\AccountController::class, 'show'])->name('account');

    // [courier-routes]"
fi

if ! grep -qF "courier.account" "$ROOT/resources/views/courier/nav.blade.php"; then
patch resources/views/courier/nav.blade.php "</nav>" "    <a href=\"{{ route('courier.account') }}\" class=\"{{ request()->is('courier/account') ? 'on' : '' }}\"><i class=\"bi bi-wallet2\" aria-hidden=\"true\"></i>{{ __('courier_account.title') }}</a>
</nav>"
fi

bk tests/Feature/CourierAccountPageTest.php
cat > "$ROOT/tests/Feature/CourierAccountPageTest.php" <<'EOF'
<?php

namespace Tests\Feature;

use App\Enums\CourierTransactionType as Type;
use App\Models\Courier;
use App\Models\User;
use App\Services\CourierLedger;
use App\Support\CourierText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class CourierAccountPageTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    public function test_the_courier_sees_debt_pay_balance_and_history(): void
    {
        $user = $this->makeCourier();
        $courier = Courier::query()->where('user_id', $user->id)->firstOrFail();
        $ledger = app(CourierLedger::class);
        $ledger->record($courier, Type::Collect, '120.00');
        $ledger->record($courier, Type::Handover, '90.00');
        $ledger->record($courier, Type::Earning, '20.00');
        $ledger->record($courier, Type::Bonus, '5.00', 'Reja bajarildi');

        $this->actingAs($user)->get('/courier/account')
            ->assertOk()
            ->assertSee(CourierText::money('30.00'))
            ->assertSee(CourierText::money('25.00'))
            ->assertSee('Reja bajarildi');
    }

    public function test_the_page_shows_only_the_own_entries(): void
    {
        $mine = $this->makeCourier(name: 'Men');
        $other = $this->makeCourier(name: 'Boshqa');
        $otherCourier = Courier::query()->where('user_id', $other->id)->firstOrFail();
        app(CourierLedger::class)->record($otherCourier, Type::Bonus, '77.00', 'Begona yozuv');

        $this->actingAs($mine)->get('/courier/account')->assertOk()->assertDontSee('Begona yozuv');
    }

    public function test_an_empty_account_renders(): void
    {
        $this->actingAs($this->makeCourier())->get('/courier/account')->assertOk();
    }

    public function test_a_customer_is_refused(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['telegram_id' => 555111])->save();

        $this->actingAs($user)->get('/courier/account')->assertForbidden();
    }

    public function test_the_tab_bar_links_to_the_account(): void
    {
        $this->actingAs($this->makeCourier())->get('/courier/open')->assertOk()->assertSee('/courier/account');
    }
}
EOF

echo
echo "T7.3 tayyor. Ishga tushiring:"
echo "./vendor/bin/sail bin pint --dirty"
echo "./vendor/bin/sail artisan test --filter=CourierAccountPageTest"
