@extends('tma.layout')

@section('title', 'Orders')
@section('back', route('tma.home'))

@section('content')
<div data-live-region="main" style="display:contents" data-live-channel="customer.{{ auth()->id() }}">
<h1>{{ __('My orders') }}</h1>

@forelse ($orders as $order)
    <a href="{{ route('tma.orders.show', $order) }}" class="order">
        <div class="row">
            <b>{{ $order->number }}</b>
            <span class="status status-{{ $order->status->value }}">{{ $order->status->label() }}</span>
        </div>
        <div class="row muted small">
            <span>{{ $order->created_at->format('d M Y, H:i') }} &middot; {{ $order->items_count }} {{ $order->items_count === 1 ? 'item' : 'items' }}</span>
            <span>{{ \App\Support\Money::display($order->total_price) }}</span>
        </div>
    </a>
@empty
    <div class="center">
        <i class="bi bi-box-seam empty-icon" aria-hidden="true"></i>
        <p>{{ __('No orders yet.') }}</p>
        <a href="{{ route('tma.home') }}" class="btn">{{ __('Start shopping') }}</a>
    </div>
@endforelse

@if ($orders->hasPages())
    <div class="pager">
        @if ($orders->previousPageUrl())
            <a href="{{ $orders->previousPageUrl() }}" class="btn btn-ghost">{{ __('Newer') }}</a>
        @else
            <span></span>
        @endif
        @if ($orders->nextPageUrl())
            <a href="{{ $orders->nextPageUrl() }}" class="btn btn-ghost">{{ __('Older') }}</a>
        @endif
    </div>
@endif
</div>
@endsection
