@extends('layouts.app')

@section('title', __('site.title_suffix', ['page' => __('account.login.title')]))

@section('content')
<div class="mx-auto max-w-md py-10">
    <div class="dark-glass-card rounded-3xl p-8">
        <h1 class="font-display font-extrabold text-3xl text-text-crisp">{{ __('account.login.title') }}</h1>
        <p class="mt-1 text-sm text-text-muted">{{ __('account.login.intro') }}</p>

        @error('auth')
            <p class="mt-4 rounded-xl border border-red-400/40 bg-red-400/10 px-4 py-3 text-sm text-red-300">{{ $message }}</p>
        @enderror

        <form method="POST" action="{{ route('login.store') }}" class="mt-8 space-y-5">
            @csrf
            <x-field name="email" :label="__('account.email')" type="email" autocomplete="email" required />
            <x-field name="password" :label="__('account.password')" type="password" autocomplete="current-password" required />

            <label class="flex items-center gap-3 text-sm text-text-crisp cursor-pointer">
                <input type="checkbox" name="remember" value="1" class="h-4 w-4 rounded border-border-glass bg-surface-carbon text-primary focus:ring-primary/30">
                {{ __('account.login.remember') }}
            </label>

            <button type="submit" class="water-ripple-target w-full rounded-full bg-primary hover:bg-emerald-400 py-3 font-display text-xs font-bold uppercase tracking-wider text-black transition-colors">{{ __('account.sign_in') }}</button>
        </form>

        @include('partials.demo.login-accounts', ['fill' => true])

        @include('pages.auth.partials.alternatives')

        <p class="mt-6 text-center text-sm text-text-muted">
            {{ __('account.login.new_here') }} <a href="{{ route('register') }}" class="font-bold text-primary hover:underline">{{ __('account.login.create') }}</a>
        </p>
    </div>
</div>
@endsection
