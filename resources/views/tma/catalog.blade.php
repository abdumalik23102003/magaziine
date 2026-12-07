@extends('tma.layout')

@section('content')
@php($me = auth()->user())
<header class="hello">
    <span class="avatar" aria-hidden="true">
        @if ($me->avatarUrl())
            <img src="{{ $me->avatarUrl() }}" alt="">
        @else
            {{ mb_strtoupper(mb_substr($me->name, 0, 1)) }}
        @endif
    </span>
    <div class="grow">
        <span class="muted small">Welcome back</span>
        <b>Hi, {{ $me->name }}</b>
    </div>
</header>

@if ($home)
    <section class="hero">
        <span class="tag">Fresh today</span>
        <h1>Organic food, delivered fast</h1>
        <p class="muted small">Free delivery from {{ \App\Support\Money::display((float) config('shop.free_delivery_from')) }}.</p>
        <a href="{{ route('tma.home', ['discounted' => 1]) }}" class="btn btn-small">See deals</a>
        <span class="art" aria-hidden="true">🥑</span>
    </section>
@endif

<form method="GET" action="{{ route('tma.home') }}" class="search" role="search">
    <input type="search" name="q" value="{{ $search }}" maxlength="100" placeholder="Search products" aria-label="Search products">
    @if ($category)
        <input type="hidden" name="category" value="{{ $category->slug }}">
    @endif
    @if ($discounted)
        <input type="hidden" name="discounted" value="1">
    @endif
    <button type="submit" class="btn btn-icon" aria-label="Search" style="width: 3rem; height: auto"><i class="bi bi-search"></i></button>
</form>

@php($pointSelection = app(\App\Services\Apartments\ApartmentSelection::class))
@php($points = $pointSelection->options())
@php($chosenPoint = $pointSelection->chosen())
@if ($points->count() > 1)
    <form method="GET" action="{{ route('tma.home') }}" class="search" style="margin-top:.5rem">
        @if ($category)<input type="hidden" name="category" value="{{ $category->slug }}">@endif
        @if ($search !== '')<input type="hidden" name="q" value="{{ $search }}">@endif
        @if ($discounted)<input type="hidden" name="discounted" value="1">@endif
        <select name="punkt" aria-label="{{ __('geo.label') }}" onchange="this.form.submit()" style="flex:1">
            <option value="auto" @selected((string) $chosenPoint === 'auto')>{{ __('geo.label') }}: {{ __('geo.auto') }}</option>
            @foreach ($points as $point)
                <option value="{{ $point->id }}" @selected((string) $chosenPoint === (string) $point->id)>{{ $point->name }}</option>
            @endforeach
        </select>
    </form>
@endif

<div class="chips">
    <a href="{{ route('tma.home') }}" class="{{ ! $category && ! $discounted ? 'on' : '' }}">All</a>
    <a href="{{ route('tma.home', ['discounted' => 1]) }}" class="{{ $discounted ? 'on' : '' }}">Deals %</a>
    @foreach ($categories as $item)
        <a href="{{ route('tma.home', ['category' => $item->slug]) }}" class="{{ $category?->id === $item->id ? 'on' : '' }}">{{ $item->name }}</a>
    @endforeach
</div>

@if ($deals->isNotEmpty())
    <div class="section-head">
        <h2>Hot deals</h2>
        <a href="{{ route('tma.home', ['discounted' => 1]) }}" class="small accent">View all</a>
    </div>
    <div class="rail">
        @foreach ($deals as $product)
            @include('tma.card', ['product' => $product])
        @endforeach
    </div>
@endif

@if ($products->isEmpty())
    <div class="center">
        <i class="bi bi-search empty-icon" aria-hidden="true"></i>
        <p>Nothing found.</p>
        <a href="{{ route('tma.home') }}" class="btn">Show all products</a>
    </div>
@else
    <div class="section-head">
        <h2>{{ $category?->name ?? ($discounted ? 'Deals' : ($search !== '' ? 'Results' : 'All products')) }}</h2>
        <span class="muted small">{{ $products->total() }} items</span>
    </div>
    <div class="grid">
        @foreach ($products as $product)
            @include('tma.card', ['product' => $product])
        @endforeach
    </div>

    @if ($products->hasPages())
        <div class="pager">
            @if ($products->previousPageUrl())
                <a href="{{ $products->previousPageUrl() }}" class="btn btn-ghost">Previous</a>
            @else
                <span></span>
            @endif
            @if ($products->nextPageUrl())
                <a href="{{ $products->nextPageUrl() }}" class="btn btn-ghost">Next</a>
            @endif
        </div>
    @endif
@endif
@endsection
