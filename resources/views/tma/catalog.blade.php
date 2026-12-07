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
        <span class="muted small">{{ __('Welcome back') }}</span>
        <b>{{ __('Hi, :name', ['name' => $me->name]) }}</b>
    </div>
</header>

@if ($home)
    <section class="hero">
        <span class="tag">{{ __('Fresh today') }}</span>
        <h1>{{ __('Organic food, delivered fast') }}</h1>
        <p class="muted small">{{ __('Free delivery from :value.', ['value' => \App\Support\Money::display((float) config('shop.free_delivery_from'))]) }}</p>
        <a href="{{ route('tma.home', ['discounted' => 1]) }}" class="btn btn-small">{{ __('See deals') }}</a>
        <span class="art" aria-hidden="true">🥑</span>
    </section>
@endif

<form method="GET" action="{{ route('tma.home') }}" class="search" role="search">
    <input type="search" name="q" value="{{ $search }}" maxlength="100" placeholder="{{ __('Search products') }}" aria-label="{{ __('Search products') }}">
    @if ($category)
        <input type="hidden" name="category" value="{{ $category->slug }}">
    @endif
    @if ($discounted)
        <input type="hidden" name="discounted" value="1">
    @endif
    <button type="submit" class="btn btn-icon" aria-label="{{ __('Search') }}" style="width: 3rem; height: auto"><i class="bi bi-search"></i></button>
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
    <a href="{{ route('tma.home') }}" class="{{ ! $category && ! $discounted ? 'on' : '' }}">{{ __('All') }}</a>
    <a href="{{ route('tma.home', ['discounted' => 1]) }}" class="{{ $discounted ? 'on' : '' }}">{{ __('Deals %') }}</a>
    @foreach ($categories as $item)
        <a href="{{ route('tma.home', ['category' => $item->slug]) }}" class="{{ $category?->id === $item->id ? 'on' : '' }}">{{ $item->name }}</a>
    @endforeach
</div>

@if ($deals->isNotEmpty())
    <div class="section-head">
        <h2>{{ __('Hot deals') }}</h2>
        <a href="{{ route('tma.home', ['discounted' => 1]) }}" class="small accent">{{ __('View all') }}</a>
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
        <p>{{ __('Nothing found.') }}</p>
        <a href="{{ route('tma.home') }}" class="btn">{{ __('Show all products') }}</a>
    </div>
@else
    <div class="section-head">
        <h2>{{ $category?->name ?? ($discounted ? __('Deals') : ($search !== '' ? __('Results') : __('All products'))) }}</h2>
        <span class="muted small">{{ __(':value items', ['value' => $products->total()]) }}</span>
    </div>
    <div class="grid">
        @foreach ($products as $product)
            @include('tma.card', ['product' => $product])
        @endforeach
    </div>

    @if ($products->hasPages())
        <div class="pager">
            @if ($products->previousPageUrl())
                <a href="{{ $products->previousPageUrl() }}" class="btn btn-ghost">{{ __('Previous') }}</a>
            @else
                <span></span>
            @endif
            @if ($products->nextPageUrl())
                <a href="{{ $products->nextPageUrl() }}" class="btn btn-ghost">{{ __('Next') }}</a>
            @endif
        </div>
    @endif
@endif
@endsection
