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
