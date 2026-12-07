@extends('tma.layout')

@section('title', 'Favorites')
@section('back', route('tma.home'))

@section('content')
<h1>{{ __('Favorites') }}</h1>

@if ($items === [])
    <div class="center">
        <i class="bi bi-heart empty-icon" aria-hidden="true"></i>
        <p>{{ __('No favorites yet.') }}</p>
        <a href="{{ route('tma.home') }}" class="btn">{{ __('Browse products') }}</a>
    </div>
@else
    @foreach ($items as $item)
        <div class="line">
            <div class="thumb">
                @if ($item['img'])
                    <img src="{{ $item['img'] }}" alt="{{ $item['name'] }}">
                @else
                    <span aria-hidden="true">🛒</span>
                @endif
            </div>
            <div class="grow">
                <a href="{{ route('tma.products.show', $slugs[$item['id']]) }}"><b>{{ $item['name'] }}</b></a>
                <div class="muted small">{{ $item['variant'] }} &middot; {{ \App\Support\Money::display($item['price']) }}</div>
                <div class="stepper">
                    @if ($item['variant_id'])
                        <form method="POST" action="{{ route('cart.items.store') }}" data-ajax>
                            @csrf
                            <input type="hidden" name="variant_id" value="{{ $item['variant_id'] }}">
                            <input type="hidden" name="quantity" value="1">
                            <button type="submit" class="btn btn-small">{{ __('Add to cart') }}</button>
                        </form>
                    @else
                        <span class="muted small">{{ __('Sold out') }}</span>
                    @endif
                    <form method="POST" action="{{ route('wishlist.destroy', $item['id']) }}" data-once>
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger btn-small">{{ __('Remove') }}</button>
                    </form>
                </div>
            </div>
        </div>
    @endforeach

    <form method="POST" action="{{ route('tma.favorites.move') }}" data-once>
        @csrf
        <button type="submit" class="btn btn-block">{{ __('Move all to cart') }}</button>
    </form>
@endif
@endsection
