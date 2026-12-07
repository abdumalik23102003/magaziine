@extends('layouts.app')

@section('title', __('site.title_suffix', ['page' => __('account.code.page_title')]))

@section('content')
<div class="mx-auto max-w-md py-10">
    <div class="dark-glass-card rounded-3xl p-8">
        <h1 class="font-display font-extrabold text-3xl text-text-crisp">{{ __('account.code.title') }}</h1>
        <p class="mt-1 text-sm text-text-muted">{{ __('account.code.intro') }}</p>

        <form method="POST" action="{{ route('login.code.store') }}" class="mt-8 space-y-5">
            @csrf
            <x-field name="email" :label="__('account.email')" type="email" autocomplete="email" required />

            <button type="submit" class="water-ripple-target w-full rounded-full bg-primary hover:bg-emerald-400 py-3 font-display text-xs font-bold uppercase tracking-wider text-black transition-colors">{{ __('account.code.send') }}</button>
        </form>

        <p class="mt-6 text-center text-sm text-text-muted">
            {{ __('account.code.prefer_password') }} <a href="{{ route('login') }}" class="font-bold text-primary hover:underline">{{ __('account.sign_in') }}</a>
        </p>
    </div>
</div>
@endsection
