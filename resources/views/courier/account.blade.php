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

@php($hold = app(\App\Services\CourierCustody::class)->holdings([request()->attributes->get('courier')?->id ?? 0])[request()->attributes->get('courier')?->id ?? 0] ?? ['custody' => '0', 'pending' => '0'])
<div class="ca-grid" style="margin-top: .75rem">
    <div class="panel">
        <span class="muted small">{{ __('custody.in_hand') }}</span>
        <b>{{ \App\Support\CourierText::money($hold['custody']) }}</b>
        <span class="muted small">{{ __('custody.in_hand_hint') }}</span>
    </div>
    <div class="panel">
        <span class="muted small">{{ __('custody.pending') }}</span>
        <b>{{ \App\Support\CourierText::money($hold['pending']) }}</b>
        <span class="muted small">{{ __('custody.pending_hint') }}</span>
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

<form method="POST" action="{{ route('courier.mode') }}" data-once style="margin-top: 1.25rem">
    @csrf
    <button type="submit" class="btn btn-soft btn-block">{{ __('bot.menu.to_customer') }}</button>
</form>
@endsection
