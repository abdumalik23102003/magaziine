@php($variant = $product->cardVariant())
@if ($variant)
    <article class="card">
        @if ($variant->has_discount)
            <span class="tag badge">-{{ $variant->discount_percentage }}%</span>
        @endif
        @include('tma.heart', ['product' => $product])
        <a href="{{ route('tma.products.show', $product->slug) }}" class="thumb">
            @if ($product->mainImage)
                <img src="{{ $product->mainImage->url }}" alt="{{ $product->name }}" loading="lazy">
            @else
                <span aria-hidden="true">🛒</span>
            @endif
        </a>
        <h3><a href="{{ route('tma.products.show', $product->slug) }}">{{ $product->name }}</a></h3>
        <div class="meta">
            <span>{{ $variant->name }}</span>
            @if ($product->rating_count > 0)
                <span class="stars">★ {{ number_format((float) $product->rating_avg, 1) }}</span>
            @endif
        </div>
        <div class="buy">
            <span>
                <span class="price">{{ \App\Support\Money::display($variant->final_price) }}</span>
                @if ($variant->has_discount)
                    <span class="old">{{ \App\Support\Money::display($variant->price) }}</span>
                @endif
            </span>
            <form method="POST" action="{{ route('cart.items.store') }}" data-ajax>
                @csrf
                <input type="hidden" name="variant_id" value="{{ $variant->id }}">
                <input type="hidden" name="quantity" value="1">
                @if ((float) $variant->stock >= 1)
                    <button type="submit" class="btn btn-icon" aria-label="{{ __('Add :name to cart', ['name' => $product->name]) }}"><i class="bi bi-plus-lg"></i></button>
                @else
                    <button type="button" class="btn btn-ghost btn-small" disabled>{{ __('Sold out') }}</button>
                @endif
            </form>
        </div>
    </article>
@endif
