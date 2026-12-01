@extends('tma.layout')

@section('title', $order->number)
@section('back', route('tma.orders.index'))

@section('content')
<h1>Order {{ $order->number }}</h1>
<p>
    <span class="status status-{{ $order->status->value }}">{{ $order->status->label() }}</span>
    <span class="muted small">{{ $order->created_at->format('d M Y, H:i') }}</span>
</p>

@if ($order->status->step() !== null)
    @php
        $steps = [['Received', 'bi-receipt'], ['Preparing', 'bi-basket'], ['On the way', 'bi-truck'], ['Delivered', 'bi-check-lg']];
        $reached = $order->status->step();
    @endphp
    <div class="panel">
        <ol class="timeline">
            @foreach (array_values($steps) as $index => [$label, $icon])
                <li @class(['done' => $index <= $reached])><i class="bi {{ $icon }}" aria-hidden="true"></i>{{ $label }}</li>
            @endforeach
        </ol>
    </div>
@endif

<div class="panel">
    @foreach ($order->items as $item)
        <div class="row">
            <span>{{ $item->product_name }}<br><span class="muted small">{{ $item->variant_name }} &middot; ${{ $item->price }} x {{ (int) $item->quantity }}</span></span>
            <b>${{ number_format((float) $item->price * (float) $item->quantity, 2) }}</b>
        </div>
        @if ($order->isCancellableByCustomer())
            @include('tma.order-item-edit', ['order' => $order, 'item' => $item])
        @endif
    @endforeach

    <div class="row sep"><span class="muted">Subtotal</span><span>${{ $order->subtotal }}</span></div>
    @if ((float) $order->tax > 0)
        <div class="row"><span class="muted">Tax</span><span>${{ $order->tax }}</span></div>
    @endif
    <div class="row"><span class="muted">Delivery</span><span>{{ (float) $order->delivery_fee === 0.0 ? 'FREE' : '$'.$order->delivery_fee }}</span></div>
    <div class="row total"><span>Total</span><span>${{ $order->total_price }}</span></div>
</div>

@if ($order->isCancellableByCustomer())
    @include('tma.order-item-add', ['order' => $order, 'addable' => $addable ?? collect()])
@endif

<div class="panel">
    <h2 style="margin-top: 0">Delivery to</h2>
    <p>{{ $order->customer_name }}, {{ $order->phone }}<br><span class="muted">{{ $order->address }}</span></p>
    <p class="muted small">
        {{ config('shop.delivery_methods')[$order->delivery_method]['name'] ?? $order->delivery_method }} &middot;
        {{ config('shop.payment_methods')[$order->payment_method]['name'] ?? $order->payment_method }}
    </p>
</div>

@include('tma.order-history', ['order' => $order])

<form method="POST" action="{{ route('tma.orders.reorder', $order) }}" data-once>
    @csrf
    <button type="submit" class="btn btn-soft btn-block"><i class="bi bi-arrow-repeat" aria-hidden="true"></i> Order again</button>
</form>
<a href="{{ route('tma.support') }}" class="btn btn-ghost btn-block"><i class="bi bi-chat-dots" aria-hidden="true"></i> Ask support</a>

@if ($order->isCancellableByCustomer())
    <details class="panel edit">
        <summary>Edit delivery details</summary>
        <form method="POST" action="{{ route('orders.update', $order) }}" data-once>
            @csrf
            @method('PUT')
            <label class="field"><span>Phone</span>
                <input type="tel" name="phone" value="{{ old('phone', $order->phone) }}" minlength="7" maxlength="32" required>
            </label>
            <label class="field"><span>City</span>
                <input type="text" name="city" value="{{ old('city', $order->delivery_city) }}" maxlength="50">
            </label>
            <label class="field"><span>Street address</span>
                <input type="text" name="address" value="{{ old('address', $order->delivery_street) }}" maxlength="150">
            </label>
            <label class="field"><span>Note for the courier</span>
                <textarea name="note" rows="2" maxlength="1000">{{ old('note', $order->note) }}</textarea>
            </label>
            <button type="submit" class="btn btn-block">Save changes</button>
        </form>
    </details>

    <form method="POST" action="{{ route('orders.cancel', $order) }}" data-confirm="Cancel this order?">
        @csrf
        <button type="submit" class="btn btn-danger btn-block">Cancel order</button>
    </form>
@endif
@endsection
