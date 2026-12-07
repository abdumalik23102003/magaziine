@extends('courier.layout')

@section('title', __('courier.app.title'))

@section('content')
@php($money = fn ($amount) => \App\Support\CourierText::money($amount))
<h1>{{ __('courier.app.hello', ['name' => auth()->user()->name]) }}</h1>
<div class="panel ch-hero">
    <span class="muted small">{{ __('courier_home.hand_over') }}</span>
    <span class="ch-big {{ (float) $summary['to_hand_over'] > 0 ? 'owe' : '' }}">{{ $money($summary['to_hand_over']) }}</span>
    @if ((float) $summary['in_transit'] > 0)
        <div class="ch-split">
            <span>{{ __('courier_home.in_hand') }}: <b>{{ $money($summary['in_hand']) }}</b></span>
            <span>{{ __('courier_home.in_transit') }}: <b>{{ $money($summary['in_transit']) }}</b></span>
        </div>
    @endif
</div>

<h2 class="cr-sub">{{ __('courier_home.today') }}</h2>
<div class="ch-counts">
    <div class="panel"><b>{{ $summary['taken'] }}</b><span class="muted small">{{ __('courier_home.taken') }}</span></div>
    <div class="panel"><b>{{ $summary['delivered'] }}</b><span class="muted small">{{ __('courier_home.delivered') }}</span></div>
    <div class="panel"><b>{{ $summary['failed'] }}</b><span class="muted small">{{ __('courier_home.failed') }}</span></div>
    <div class="panel"><b>{{ $summary['active'] }}</b><span class="muted small">{{ __('courier_home.active') }}</span></div>
</div>

<div class="panel ch-money">
    <div class="row"><span class="muted">{{ __('courier_home.collected') }}</span><b>{{ $money($summary['collected']) }}</b></div>
    <div class="row"><span class="muted">{{ __('courier_home.earned_today') }}</span><b>{{ $money($summary['earned_today']) }}</b></div>
    <div class="row"><span class="muted">{{ __('courier_home.earnings_balance') }}</span><b>{{ $money($summary['earnings_balance']) }}</b></div>
</div>

<h2 class="cr-sub">{{ __('courier_home.current') }}</h2>
@if ($summary['current'])
    @include('courier._now', ['order' => $summary['current']])
    @if ($summary['active'] > 1)
        <a class="btn btn-soft btn-block" href="{{ route('courier.mine') }}">{{ __('courier_home.more_active', ['count' => $summary['active'] - 1]) }}</a>
    @endif
@else
    <div class="panel">
        <p class="muted" style="margin-top: 0">{{ __('courier_home.no_current') }}</p>
        <a class="btn btn-block" href="{{ route('courier.open') }}">{{ __('courier_home.go_open') }}</a>
    </div>
@endif
@endsection
