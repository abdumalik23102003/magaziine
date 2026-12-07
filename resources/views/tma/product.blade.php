@extends('tma.layout')

@section('title', $product->name)
@section('back', route('tma.home'))

@section('content')
@php
    $variants = $product->activeVariants->sortBy(fn ($v) => (float) $v->final_price)->values();
    $picked = $variants->first(fn ($v) => (float) $v->stock >= 1);
@endphp

<div class="gallery">
    @forelse ($product->images->sortByDesc('is_main') as $image)
        <div class="thumb"><img src="{{ $image->url }}" alt="{{ $product->name }}"></div>
    @empty
        <div class="thumb"><span aria-hidden="true">🛒</span></div>
    @endforelse
</div>

<div class="title-row">
    <div class="grow">
        <p class="muted small">
            {{ $product->brand->name }}
            @if ($product->rating_count > 0)
                &middot; <span class="stars">★ {{ number_format((float) $product->rating_avg, 1) }}</span> ({{ $product->rating_count }})
            @endif
        </p>
        <h1>{{ $product->name }}</h1>
    </div>
    @include('tma.heart', ['product' => $product])
</div>
@if ($product->description)
    <p class="muted">{{ $product->description }}</p>
@endif

<form method="POST" action="{{ route('cart.items.store') }}" data-ajax>
    @csrf
    <h2>{{ __('Choose a size') }}</h2>
    @foreach ($variants as $variant)
        <label class="option">
            <input type="radio" name="variant_id" value="{{ $variant->id }}" required @checked($picked?->id === $variant->id) @disabled((float) $variant->stock < 1)>
            <span class="grow">
                {{ $variant->name }}
                @if ((float) $variant->stock < 1)
                    <span class="muted small">{{ __('(sold out)') }}</span>
                @endif
            </span>
            <span>
                <span class="price">{{ \App\Support\Money::display($variant->final_price) }}</span>
                @if ($variant->has_discount)
                    <span class="old">{{ \App\Support\Money::display($variant->price) }}</span>
                @endif
            </span>
        </label>
    @endforeach

    <label class="field">
        <span>{{ __('Quantity') }}</span>
        <input type="number" name="quantity" value="1" min="1" max="99" inputmode="numeric">
    </label>

    <button type="submit" class="btn btn-block" @disabled(! $picked)>{{ $picked ? __('Add to cart') : __('Sold out') }}</button>
</form>

<h2>{{ __('Reviews') }}</h2>
@unless ($rated)
    <form method="POST" action="{{ route('tma.reviews.store', $product->slug) }}" class="panel" data-once>
        @csrf
        <div class="rate" role="radiogroup" aria-label="{{ __('Your rating') }}">
            @foreach ([5, 4, 3, 2, 1] as $star)
                <input type="radio" name="rating" id="rate-{{ $star }}" value="{{ $star }}" @checked((int) old('rating') === $star) required>
                <label for="rate-{{ $star }}" aria-label="{{ __(':star stars', ['star' => $star]) }}">★</label>
            @endforeach
        </div>
        <label class="field"><span>{{ __('Your review (optional)') }}</span>
            <textarea name="body" rows="2" maxlength="2000">{{ old('body') }}</textarea>
        </label>
        <button type="submit" class="btn btn-soft btn-small">{{ __('Send review') }}</button>
    </form>
@endunless

@forelse ($reviews as $review)
    <div class="panel">
        <div class="row">
            <b>{{ $review->user?->name ?? __('Customer') }}</b>
            @if ($review->rating)
                <span class="stars">{{ str_repeat('★', $review->rating) }}</span>
            @endif
        </div>
        @if ($review->body !== '')
            <p class="muted small">{{ $review->body }}</p>
        @endif
        @if ($review->user_id === auth()->id())
            <form method="POST" action="{{ route('tma.reviews.destroy', $review) }}" data-confirm="Delete your review?">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-danger btn-small">{{ __('Delete') }}</button>
            </form>
        @endif
    </div>
@empty
    <p class="muted small">{{ __('No reviews yet.') }}</p>
@endforelse
@endsection
