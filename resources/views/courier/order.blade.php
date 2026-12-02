@extends('courier.layout')
@section('title', \App\Support\CourierText::orderNumber($order))
@section('back', url('/courier/mine'))
@section('content')
<div data-live-region="main" style="display:contents" data-live-channel="courier.{{ request()->attributes->get('courier')?->id }}" data-live-match="{{ $order->id }}">
<div class="panel">
    <div class="row"><span class="muted">{{ __('courier.card.order') }}</span><b>{{ \App\Support\CourierText::orderNumber($order) }}</b></div>
    <div class="row"><span class="muted">{{ __('courier.card.status') }}</span><b>{{ __('courier.status.'.$order->status->value) }}</b></div>
    <div class="row"><span class="muted">{{ __('courier.card.customer') }}</span><b>{{ $order->customer_name }}</b></div>
    @if ($order->phone)
        <div class="row"><span class="muted">{{ __('courier.card.phone') }}</span><a class="cr-call" href="tel:{{ $order->phone }}">{{ $order->phone }}</a></div>
    @endif
    @if ($order->address)
        <div class="row"><span class="muted">{{ __('courier.card.address') }}</span><span>{{ $order->address }}</span></div>
    @endif
</div>

<div class="panel">
    <h2 style="margin-top: 0">{{ __('courier.card.items') }}</h2>
    <ul class="cr-items">
        @foreach ($order->items as $item)
            @php($editable = in_array($order->status, [\App\Enums\OrderStatus::Assigned, \App\Enums\OrderStatus::OnTheWay, \App\Enums\OrderStatus::Arrived], true))
            <li class="cr-item @if ($item->is_unavailable) cr-line-off @endif" style="flex-wrap:wrap; gap:.4rem">
                <span>{{ $item->product_name }}@if ($item->variant_name) — {{ $item->variant_name }}@endif</span>
                <span class="muted">×{{ rtrim(rtrim((string) $item->quantity, '0'), '.') }}</span>
                @if ($editable)
                    @if ($item->is_unavailable)
                        <form method="POST" action="{{ route('courier.orders.items.available', [$order->id, $item->id]) }}" style="margin:0">
                            @csrf
                            <button type="submit" class="btn btn-soft" style="padding:.25rem .6rem; font-size:.85rem">{{ __('courier.unavailable.undo') }}</button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('courier.orders.items.unavailable', [$order->id, $item->id]) }}" style="margin:0; display:flex; gap:.25rem">
                            @csrf
                            <select name="reason" required style="padding:.25rem .4rem; font-size:.85rem">
                                @foreach ((array) config('courier.unavailable_reasons') as $key)
                                    <option value="{{ $key }}">{{ __('courier.unavailable.'.$key) }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn btn-soft" style="padding:.25rem .6rem; font-size:.85rem">{{ __('courier.unavailable.mark') }}</button>
                        </form>
                    @endif
                @endif
            </li>
        @endforeach
    </ul>
    <div class="row total"><span>{{ __('courier.card.cash_due') }}</span><b class="cr-cash">{{ \App\Support\CourierText::money($order->cash_due) }}</b></div>
</div>

@if (in_array($order->status, [\App\Enums\OrderStatus::OnTheWay, \App\Enums\OrderStatus::Arrived], true))
    <div class="panel">
        <h2 style="margin-top: 0">{{ __('courier.collect.title') }}</h2>
        <form method="POST" action="{{ route('courier.orders.collect', $order->id) }}" data-once>
            @csrf
            <label>{{ __('courier.collect.amount') }}
                <input type="number" step="0.01" min="0" name="collected_amount" value="{{ $order->cash_due }}">
            </label>
            @if ($order->delivery_code)
                <label>{{ __('courier.collect.code') }}
                    <input type="text" inputmode="numeric" name="delivery_code" maxlength="16" required>
                </label>
            @endif
            <button type="submit" class="btn cr-step">{{ __('courier.step.delivered') }}</button>
        </form>

        <hr>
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
