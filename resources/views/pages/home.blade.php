@extends('layouts.app')

@section('title', __('site.title'))

{{-- Styles & script that ONLY the home page needs (hero physics sphere) --}}
@push('styles')
    <link rel="stylesheet" href="{{ asset('css/pages/home.css') }}">
@endpush

@push('scripts')
    <script src="{{ asset('js/pages/home-physics.js') }}"></script>
@endpush

@section('content')
{{-- Bazadan: $featured, $discounted, $categories (HomeController). --}}

    @include('partials.home-hero')
    @include('partials.home-trust')
    @include('partials.home-categories')

    @if ($featured->isNotEmpty())
        @include('partials.home-products', [
            'eyebrow' => __('home.featured.eyebrow'), 'title' => __('home.featured.title'),
            'sub' => __('home.featured.sub'),
            'cta' => __('home.featured.cta'), 'href' => route('catalog.index'),
            'items' => $featured,
        ])
    @endif

    <x-brand-carousel :brands="$brandCarousel" />

    @if ($discounted->isNotEmpty())
        @include('partials.home-products', [
            'eyebrow' => __('home.discounted.eyebrow'), 'title' => __('home.discounted.title'),
            'sub' => __('home.discounted.sub'),
            'cta' => __('home.discounted.cta'), 'href' => route('catalog.index', ['discounted' => 1]),
            'items' => $discounted,
        ])
    @endif

    @include('partials.home-blog')
    @include('partials.home-app')
@endsection
