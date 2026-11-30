@extends('layouts.app')

@section('title', 'Sign in with Telegram - FoodMart')

@section('content')
<div class="mx-auto max-w-md py-10">
    <div class="dark-glass-card rounded-3xl p-8 text-center">
        <i class="bi bi-telegram text-4xl text-primary"></i>

        @if ($account)
            <h1 class="mt-4 font-display font-extrabold text-2xl text-text-crisp">Continue as {{ $account->name }}?</h1>
            <p class="mt-2 text-sm text-text-muted">This one-time link was sent to your Telegram. Do not share it with anyone.</p>

            <form method="POST" action="{{ route('telegram.login.store', $token) }}" class="mt-6">
                @csrf
                <button type="submit" class="water-ripple-target w-full rounded-full bg-primary hover:bg-emerald-400 py-3 font-display text-xs font-bold uppercase tracking-wider text-black transition-colors">Sign in</button>
            </form>
        @else
            <h1 class="mt-4 font-display font-extrabold text-2xl text-text-crisp">This link has expired</h1>
            <p class="mt-2 text-sm text-text-muted">Ask the bot for a new link and open it within 5 minutes.</p>
            <a href="{{ route('home') }}" class="mt-6 inline-block font-bold text-primary hover:underline">Back to the shop</a>
        @endif
    </div>
</div>
@endsection
