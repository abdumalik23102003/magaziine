@extends('courier.layout')
@section('title', \App\Support\CourierText::orderNumber($order))
@section('back', url('/courier/mine'))
@section('content')
@php
    $tel = \App\Support\MapLink::tel($order->phone);
    $map = $order->map_url ?? \App\Support\MapLink::search($order->address);
    $isActive = in_array($order->status, [\App\Enums\OrderStatus::Assigned, \App\Enums\OrderStatus::OnTheWay, \App\Enums\OrderStatus::Arrived], true);
@endphp
<div data-live-region="main" style="display:contents" data-live-channel="courier.{{ request()->attributes->get('courier')?->id }}" data-live-match="{{ $order->id }}">
<div class="panel">
    <div class="row"><span class="muted">{{ __('courier.card.order') }}</span><b>{{ \App\Support\CourierText::orderNumber($order) }}</b></div>
    <div class="row"><span class="muted">{{ __('courier.card.status') }}</span><b class="status status-{{ $order->status->value }}">{{ $order->status->label() }}</b></div>
    <div class="row"><span class="muted">{{ __('courier.card.customer') }}</span><b>{{ $order->customer_name }}</b></div>
    @if ($order->phone)
        <div class="row"><span class="muted">{{ __('courier.card.phone') }}</span><a href="{{ $tel }}">{{ $order->phone }}</a></div>
    @endif
    @if ($order->address)
        <div class="row"><span class="muted">{{ __('courier.card.address') }}</span>@if ($map)<a href="{{ $map }}" target="_blank" rel="noopener">{{ $order->address }}</a>@else<span>{{ $order->address }}</span>@endif</div>
    @endif
    <div class="cr-tools">
        @if ($tel)
            <a class="btn btn-soft" href="{{ $tel }}"><i class="bi bi-telephone" aria-hidden="true"></i> {{ __('ux_courier.call') }}</a>
        @endif
        @if ($map)
            <a class="btn btn-soft" href="{{ $map }}" target="_blank" rel="noopener"><i class="bi bi-geo-alt" aria-hidden="true"></i> {{ __('ux_courier.map') }}</a>
        @endif
        @if ($order->hasLocation() && in_array($order->status, [\App\Enums\OrderStatus::Assigned, \App\Enums\OrderStatus::OnTheWay, \App\Enums\OrderStatus::Arrived], true))
            <form method="POST" action="{{ route('courier.orders.location', $order->id) }}" class="cr-inline">
                @csrf
                <button type="submit" class="btn btn-soft"><i class="bi bi-send" aria-hidden="true"></i> {{ __('ux_courier.send_location') }}</button>
            </form>
        @endif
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
