@extends('courier.layout')

@section('title', __('courier_account.title'))

@section('content')
@php($tz = \App\Support\LocalDay::timezone())
@php($money = fn ($amount) => \App\Support\CourierText::money($amount))
<style>
    .ca-row { display: flex; justify-content: space-between; align-items: baseline; gap: .75rem; padding: .55rem 0; border-top: 1px solid var(--line); }
    .ca-row:first-of-type { border-top: 0; }
    .ca-row .muted.small { display: block; }
    .ca-plus { color: var(--accent-ink); font-weight: 700; }
    .ca-minus { color: var(--danger); font-weight: 700; }
</style>

<h1>{{ __('courier_account.title') }}</h1>

<h2 class="cr-sub">{{ __('courier_account.cash_section') }}</h2>
<div class="panel ch-hero">
    <span class="muted small">{{ __('courier_home.hand_over') }}</span>
    <span class="ch-big {{ (float) $debt > 0 ? 'owe' : '' }}">{{ $money($debt) }}</span>
    @if ((float) $inTransit > 0)
        <div class="ch-split">
            <span>{{ __('courier_home.in_hand') }}: <b>{{ $money($inHand) }}</b></span>
            <span>{{ __('courier_home.in_transit') }}: <b>{{ $money($inTransit) }}</b></span>
        </div>
    @endif
</div>

<h2 class="cr-sub">{{ __('courier_account.pay_section') }}</h2>
<div class="panel">
    <div class="ca-row">
        <div>{{ __('courier_account.balance') }}<span class="muted small">{{ __('courier_account.balance_hint') }}</span></div>
        <b>{{ $money($balance) }}</b>
    </div>
    <div class="ca-row">
        <div>{{ __('courier_account.today') }}<span class="muted small">{{ __('courier_account.today_hint') }}</span></div>
        <b>{{ $money($today) }}</b>
    </div>
    <div class="ca-row">
        <div>{{ __('custody.pending') }}<span class="muted small">{{ __('custody.pending_hint') }}</span></div>
        <b>{{ $money($pending) }}</b>
    </div>
</div>

<h2 class="cr-sub">{{ __('courier_account.history') }}</h2>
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
                {{ (float) $tx->amount >= 0 ? '+' : '−' }}{{ $money(abs((float) $tx->amount)) }}
            </div>
        </div>
    @empty
        <p class="muted">{{ __('courier_account.empty') }}</p>
    @endforelse
</div>

<form method="POST" action="{{ route('courier.mode') }}" data-once style="margin-top: 1.25rem">
    @csrf
    <button type="submit" class="btn btn-soft btn-block">{{ __('bot.menu.to_customer') }}</button>
</form>
@endsection
