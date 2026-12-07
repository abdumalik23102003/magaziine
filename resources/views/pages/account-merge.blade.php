@extends('layouts.app')

@section('title', 'Merge accounts - FoodMart')

@section('content')
<div class="mx-auto max-w-lg py-10">
    <div class="dark-glass-card rounded-3xl p-8">
@include('partials.link-steps', ['current' => 2])
        <h1 class="font-display font-extrabold text-3xl text-text-crisp">Merge your accounts?</h1>
        <p class="mt-1 text-sm text-text-muted">
            The code proved that you own <span class="font-bold text-text-crisp">{{ $email }}</span>, and this email already belongs to another account.
            Step 2 of 3: check which account is kept. Merging keeps <b>one</b> account and moves everything into it: orders, cart, favorites, reviews and support chats. This cannot be undone.
        </p>

        <div class="mt-6 grid gap-4 sm:grid-cols-2">
            @foreach ([['This account', $current, $currentSummary, $keep === 'current'], ['Account with this email', $other, $otherSummary, $keep === 'other']] as [$label, $account, $stats, $kept])
                <div class="rounded-2xl border border-border-glass p-4 text-sm">
                    <p class="text-[10px] font-mono font-bold uppercase tracking-widest text-primary">{{ $label }}</p>
                    <p class="mt-1 font-bold text-text-crisp">{{ $account->name }}</p>
                    <p class="text-text-muted">{{ $stats['orders'] }} orders &middot; {{ $stats['favorites'] }} favorites &middot; {{ $stats['cart_items'] }} in cart</p>
                    <p class="mt-2 text-xs font-bold {{ $kept ? 'text-primary' : 'text-text-muted' }}">{{ $kept ? 'This one is kept' : 'Merged into the other and removed' }}</p>
                </div>
            @endforeach
        </div>

        <form method="POST" action="{{ $action }}" class="mt-8">
            @csrf
            <button type="submit" class="water-ripple-target w-full rounded-full bg-primary hover:bg-emerald-400 py-3 font-display text-xs font-bold uppercase tracking-wider text-black transition-colors">Merge accounts</button>
        </form>

        <p class="mt-4 text-center text-sm text-text-muted">
            <a href="{{ $cancel }}" class="font-bold text-primary hover:underline">Cancel, keep them separate</a>
        </p>
    </div>
</div>
@endsection
