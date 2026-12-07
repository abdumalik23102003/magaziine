@extends('layouts.app')

@section('title', __('site.title_suffix', ['page' => __('account.telegram.login_title')]))

@section('content')
<div class="mx-auto max-w-md py-10">
    <div class="dark-glass-card rounded-3xl p-8 text-center">
        <i class="bi bi-telegram text-4xl text-primary"></i>

        @if ($account)
            <h1 class="mt-4 font-display font-extrabold text-2xl text-text-crisp">{{ __('account.telegram.continue_as', ['name' => $account->name]) }}</h1>
            <p class="mt-2 text-sm text-text-muted">{{ __('account.telegram.login_hint') }}</p>

            <form method="POST" action="{{ route('telegram.login.store', $token) }}" class="mt-6">
                @csrf
                <button type="submit" class="water-ripple-target w-full rounded-full bg-primary hover:bg-emerald-400 py-3 font-display text-xs font-bold uppercase tracking-wider text-black transition-colors">{{ __('account.sign_in') }}</button>
            </form>
        @else
            <h1 class="mt-4 font-display font-extrabold text-2xl text-text-crisp">{{ __('account.telegram.expired') }}</h1>
            <p class="mt-2 text-sm text-text-muted">{{ __('account.telegram.expired_hint') }}</p>
            <a href="{{ route('home') }}" class="mt-6 inline-block font-bold text-primary hover:underline">{{ __('account.telegram.back') }}</a>
        @endif
    </div>
</div>
@endsection
