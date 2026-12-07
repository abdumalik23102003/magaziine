@extends('layouts.app')

@section('title', __('site.title_suffix', ['page' => __('account.merge.title')]))

@section('content')
<div class="mx-auto max-w-lg py-10">
    <div class="dark-glass-card rounded-3xl p-8">
@include('partials.link-steps', ['current' => 2])
        <h1 class="font-display font-extrabold text-3xl text-text-crisp">{{ __('account.merge.heading') }}</h1>
        <p class="mt-1 text-sm text-text-muted">
            {!! __('account.merge.intro', ['email' => '<span class="font-bold text-text-crisp">'.e($email).'</span>']) !!}
            {{ __('account.merge.intro_steps') }}
        </p>

        <div class="mt-6 grid gap-4 sm:grid-cols-2">
            @foreach ([[__('account.merge.this_account'), $current, $currentSummary, $keep === 'current'], [__('account.merge.other_account'), $other, $otherSummary, $keep === 'other']] as [$label, $account, $stats, $kept])
                <div class="rounded-2xl border border-border-glass p-4 text-sm">
                    <p class="text-[10px] font-mono font-bold uppercase tracking-widest text-primary">{{ $label }}</p>
                    <p class="mt-1 font-bold text-text-crisp">{{ $account->name }}</p>
                    <p class="text-text-muted">{{ __('account.merge.stats', ['orders' => $stats['orders'], 'favorites' => $stats['favorites'], 'cart' => $stats['cart_items']]) }}</p>
                    <p class="mt-2 text-xs font-bold {{ $kept ? 'text-primary' : 'text-text-muted' }}">{{ $kept ? __('account.merge.kept') : __('account.merge.removed') }}</p>
                </div>
            @endforeach
        </div>

        <form method="POST" action="{{ $action }}" class="mt-8">
            @csrf
            <button type="submit" class="water-ripple-target w-full rounded-full bg-primary hover:bg-emerald-400 py-3 font-display text-xs font-bold uppercase tracking-wider text-black transition-colors">{{ __('account.merge.submit') }}</button>
        </form>

        <p class="mt-4 text-center text-sm text-text-muted">
            <a href="{{ $cancel }}" class="font-bold text-primary hover:underline">{{ __('account.merge.cancel') }}</a>
        </p>
    </div>
</div>
@endsection
