@inject('tmaCart', 'App\Services\Orders\CartService')
@php($tmaCount = $tmaCart->summary()['count'])
<nav class="tabbar" aria-label="Shop sections">
    <a href="{{ route('tma.home') }}" class="{{ request()->routeIs('tma.home', 'tma.products.show') ? 'on' : '' }}"><i class="bi bi-shop" aria-hidden="true"></i>Shop</a>
    <a href="{{ route('tma.favorites') }}" class="{{ request()->routeIs('tma.favorites') ? 'on' : '' }}"><i class="bi bi-heart" aria-hidden="true"></i>Favorites</a>
    <a href="{{ route('tma.cart') }}" class="{{ request()->routeIs('tma.cart', 'tma.checkout') ? 'on' : '' }}">
        <i class="bi bi-bag" aria-hidden="true"></i>Cart
        <i class="count" id="tma-cart-count" @if (! $tmaCount) hidden @endif>{{ $tmaCount }}</i>
    </a>
    <a href="{{ route('tma.orders.index') }}" class="{{ request()->routeIs('tma.orders.*') ? 'on' : '' }}"><i class="bi bi-box-seam" aria-hidden="true"></i>Orders</a>
    <a href="{{ route('tma.profile') }}" class="{{ request()->routeIs('tma.profile', 'tma.support') ? 'on' : '' }}"><i class="bi bi-person-circle" aria-hidden="true"></i>Profile</a>
</nav>
