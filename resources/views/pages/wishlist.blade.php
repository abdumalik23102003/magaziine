@extends('layouts.app')

@section('title', __('site.title_suffix', ['page' => __('shop.wishlist.title')]))

@section('content')
<x-breadcrumbs :items="[['label' => __('site.crumb.home'), 'url' => route('home')], ['label' => __('site.crumb.favorites'), 'url' => null]]" />

<header class="mt-6 mb-8 flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="font-display font-extrabold text-3xl sm:text-4xl text-text-crisp">{{ __('shop.wishlist.heading') }}</h1>
        <p class="mt-1 text-sm text-text-muted">{{ trans_choice('shop.products', $products->count()) }}</p>
    </div>

    @if ($products->isNotEmpty())
        <div class="flex items-center gap-2">
            <form method="POST" action="{{ route('wishlist.move') }}">
                @csrf
                <button type="submit" class="water-ripple-target rounded-full bg-primary hover:bg-emerald-400 px-5 py-2.5 font-display text-xs font-bold uppercase tracking-wider text-black transition-colors">{{ __('shop.wishlist.move_all') }}</button>
            </form>
            <form method="POST" action="{{ route('wishlist.clear') }}">
                @csrf
                @method('DELETE')
                <button type="submit" class="rounded-full border border-border-glass px-5 py-2.5 text-xs font-mono text-text-muted hover:text-red-400 hover:border-red-400/40 transition-colors">{{ __('shop.wishlist.clear') }}</button>
            </form>
        </div>
    @endif
</header>

@if ($products->isNotEmpty())
    <x-product-grid :products="$products" />
@else
    <div class="dark-glass-card rounded-3xl p-12 text-center">
        <p class="font-display font-bold text-xl text-text-crisp">{{ __('shop.wishlist.empty') }}</p>
        <p class="mt-2 text-sm text-text-muted">{{ __('shop.wishlist.empty_text') }}</p>
        <a href="{{ route('catalog.index') }}" class="mt-6 inline-flex rounded-full bg-primary px-6 py-2.5 text-xs font-display font-bold uppercase tracking-wider text-black hover:bg-emerald-400 transition-colors">{{ __('shop.wishlist.explore') }}</a>
    </div>
@endif
@endsection
