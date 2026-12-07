@extends('tma.layout')

@section('title', 'Cart')
@section('back', route('tma.home'))

@section('content')
<h1>{{ __('Your cart') }}</h1>

@if ($cart['items'] === [])
    <div class="center">
        <i class="bi bi-bag empty-icon" aria-hidden="true"></i>
        <p>{{ __('Your cart is empty.') }}</p>
        <a href="{{ route('tma.home') }}" class="btn">{{ __('Start shopping') }}</a>
    </div>
@else
    @foreach ($cart['items'] as $item)
        <div class="line">
            <div class="thumb">
                @if ($item['img'])
                    <img src="{{ $item['img'] }}" alt="{{ $item['name'] }}">
                @else
                    <span aria-hidden="true">🛒</span>
                @endif
            </div>
            <div class="grow">
                <a href="{{ route('tma.products.show', $slugs[$item['product_id']]) }}"><b>{{ $item['name'] }}</b></a>
                <div class="muted small">{{ $item['variant'] }} &middot; {{ \App\Support\Money::display($item['price']) }}</div>
                <div class="stepper">
                    <form method="POST" action="{{ $item['qty'] > 1 ? route('cart.items.update', $item['id']) : route('cart.items.destroy', $item['id']) }}" data-once>
                        @csrf
                        @method($item['qty'] > 1 ? 'PATCH' : 'DELETE')
                        <input type="hidden" name="quantity" value="{{ $item['qty'] - 1 }}">
                        <button type="submit" class="btn btn-ghost btn-small" aria-label="{{ __('Decrease :name', ['name' => $item['name']]) }}">&minus;</button>
                    </form>
                    <b>{{ $item['qty'] }}</b>
                    <form method="POST" action="{{ route('cart.items.update', $item['id']) }}" data-once>
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="quantity" value="{{ $item['qty'] + 1 }}">
                        <button type="submit" class="btn btn-ghost btn-small" aria-label="{{ __('Increase :name', ['name' => $item['name']]) }}" @disabled($item['qty'] >= $item['max'])>+</button>
                    </form>
                    <form method="POST" action="{{ route('cart.items.destroy', $item['id']) }}" data-once>
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger btn-small">{{ __('Remove') }}</button>
                    </form>
                </div>
            </div>
            <b>{{ \App\Support\Money::display($item['line_total']) }}</b>
        </div>
    @endforeach

    <div class="panel">
        @if ($cart['qualifies'])
            <b class="accent">{{ __('🎁 Free delivery unlocked') }}</b>
        @else
            <span class="small">{{ __('Add') }} <b>{{ \App\Support\Money::display($cart['remaining']) }}</b> {{ __('more for free delivery.') }}</span>
        @endif
        <div class="progress" role="progressbar" aria-label="{{ __('Free delivery progress') }}" aria-valuenow="{{ (int) $cart['progress'] }}" aria-valuemin="0" aria-valuemax="100"><i style="width: {{ min(100, (int) $cart['progress']) }}%"></i></div>
    </div>

    <div class="panel">
    <div class="row"><span class="muted">{{ __('Subtotal') }}</span><span>{{ \App\Support\Money::display($cart['subtotal']) }}</span></div>
    @if ($cart['tax_rate'])
        <div class="row"><span class="muted">{{ __('Tax') }}</span><span>{{ \App\Support\Money::display($cart['tax']) }}</span></div>
    @endif
    <div class="row"><span class="muted">{{ __('Delivery') }}</span><span>{{ $cart['qualifies'] ? __('FREE') : __('at checkout') }}</span></div>
    <div class="row total"><span>{{ __('Total') }}</span><span>{{ \App\Support\Money::display($cart['total']) }}</span></div>
    </div>

    <a href="{{ route('tma.checkout') }}" class="btn btn-block">{{ __('Checkout') }}</a>
@endif
@endsection
