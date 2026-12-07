@extends('layouts.app')

@section('title', __('site.title_suffix', ['page' => __('account.profile.title')]))

@section('content')
<x-breadcrumbs :items="[['label' => __('site.crumb.home'), 'url' => route('home')], ['label' => __('site.crumb.profile'), 'url' => null]]" />

<section class="mt-6 dark-glass-card rounded-3xl p-6 md:p-8 flex flex-col md:flex-row md:items-center justify-between gap-6">
    <div class="flex items-center gap-5">
        <x-avatar :user="$user" initial size="w-20 h-20" text="text-3xl" class="shadow-[0_0_24px_var(--primary-glow)]" />
        <div>
            <h1 class="font-display font-extrabold text-2xl sm:text-3xl text-text-crisp">{{ $user->name }}</h1>
            <p class="text-sm text-text-muted">{{ $user->email ?: __('account.profile.no_email') }} &middot; {{ __('account.profile.member_since', ['date' => $user->created_at->translatedFormat('M Y')]) }}</p>
            <a href="{{ route('settings') }}" class="mt-1 inline-block text-xs font-bold text-primary hover:underline">{{ __('account.profile.customize') }}</a>
        </div>
    </div>
    <div class="flex items-center gap-2">
        @if ($user->isStaff())
            <a href="{{ url('/admin') }}" class="rounded-full border border-border-glass px-5 py-2.5 text-xs font-mono font-bold uppercase tracking-wider text-text-muted hover:text-primary hover:border-primary/40 transition-colors">{{ __('account.profile.admin') }}</a>
        @endif
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="rounded-full border border-red-400/40 px-5 py-2.5 text-xs font-mono font-bold uppercase tracking-wider text-red-300 hover:bg-red-500/10 transition-colors">{{ __('account.profile.sign_out') }}</button>
        </form>
    </div>
</section>

<div class="mt-6 grid grid-cols-1 sm:grid-cols-3 gap-4">
    <x-profile-stat :label="__('account.profile.stat_orders')" icon="inventory_2" :value="$stats['orders']" :sub="__('account.profile.stat_orders_sub')" />
    <x-profile-stat :label="__('account.profile.stat_spent')" icon="payments" icon-class="text-accent-electric-lime" :value="\App\Support\Money::display($stats['spent'])" :sub="__('account.profile.stat_spent_sub')" />
    <x-profile-stat :label="__('account.profile.stat_saved')" icon="favorite" :value="$stats['saved']" :sub="__('account.profile.stat_saved_sub')" />
</div>

<div class="mt-8 grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
    <section class="lg:col-span-7 dark-glass-card rounded-3xl p-6">
        <h2 class="font-display font-bold text-xl text-text-crisp">{{ __('account.profile.orders') }}</h2>

        @if ($orders->isNotEmpty())
            <div class="mt-2 divide-y divide-border-glass">
                @foreach ($orders as $order)
                    <x-profile-order :order="$order" />
                @endforeach
            </div>
            {{ $orders->links() }}
        @else
            <p class="mt-4 text-sm text-text-muted">{{ __('account.profile.no_orders') }} <a href="{{ route('catalog.index') }}" class="font-bold text-primary hover:underline">{{ __('account.profile.start_shopping') }}</a></p>
        @endif
    </section>

    <div class="lg:col-span-5 space-y-6">
        <section class="dark-glass-card rounded-3xl p-6">
            <h2 class="font-display font-bold text-xl text-text-crisp mb-5">{{ __('account.profile.details') }}</h2>
            <form method="POST" action="{{ route('profile.update') }}" class="space-y-4">
                @csrf
                @method('PUT')
                <x-field name="name" :label="__('account.full_name')" :value="$user->name" autocomplete="name" required />
                <x-field name="phone" :label="__('account.phone')" type="tel" :value="$user->phone" autocomplete="tel" />
                <x-field name="address" :label="__('account.profile.address')" :value="$user->address" autocomplete="street-address" />
                <button type="submit" class="water-ripple-target rounded-full bg-primary hover:bg-emerald-400 px-6 py-2.5 font-display text-xs font-bold uppercase tracking-wider text-black transition-colors">{{ __('account.profile.save') }}</button>
            </form>
        </section>

        <section class="dark-glass-card rounded-3xl p-6">
            <h2 class="font-display font-bold text-xl text-text-crisp mb-3">{{ __('account.profile.email') }}</h2>

            @if ($user->email)
                <p class="text-sm text-text-crisp">
                    {{ $user->email }}
                    @if ($user->email_verified_at)
                        <span class="ml-2 rounded-full border border-primary/40 bg-primary/10 px-2 py-0.5 text-[10px] font-mono font-bold uppercase tracking-widest text-primary">{{ __('account.profile.verified') }}</span>
                    @else
                        <span class="ml-2 rounded-full border border-red-400/40 bg-red-400/10 px-2 py-0.5 text-[10px] font-mono font-bold uppercase tracking-widest text-red-300">{{ __('account.profile.not_verified') }}</span>
                    @endif
                </p>
            @else
                <p class="text-sm text-text-muted">{{ __('account.profile.no_email_yet') }}</p>
            @endif

            @if ($user->email && ! $user->email_verified_at)
                <form method="POST" action="{{ route('profile.email.store') }}" class="mt-3">
                    @csrf
                    <input type="hidden" name="email" value="{{ $user->email }}">
                    <button type="submit" class="water-ripple-target rounded-full border border-primary/40 bg-primary/10 hover:bg-primary hover:text-black px-5 py-2 font-display text-xs font-bold uppercase tracking-wider text-primary transition-colors">{{ __('account.profile.verify_this') }}</button>
                </form>
            @endif

            <form method="POST" action="{{ route('profile.email.store') }}" class="mt-5 space-y-4">
                @csrf
                <x-field name="email" :label="$user->email ? __('account.profile.new_email') : __('account.email')" type="email" autocomplete="email" required />
                <p class="text-xs text-text-muted">{{ __('account.profile.email_hint') }}</p>
                <button type="submit" class="water-ripple-target rounded-full bg-primary hover:bg-emerald-400 px-6 py-2.5 font-display text-xs font-bold uppercase tracking-wider text-black transition-colors">{{ $user->email ? __('account.profile.change_email') : __('account.profile.add_email') }}</button>
            </form>
        </section>

        <section class="dark-glass-card rounded-3xl p-6">
            <h2 class="font-display font-bold text-xl text-text-crisp mb-5">{{ $user->has_password ? __('account.profile.change_password') : __('account.profile.set_password') }}</h2>
            <form method="POST" action="{{ route('profile.password') }}" class="space-y-4">
                @csrf
                @method('PUT')
                @if ($user->has_password)
                    <x-field name="current_password" :label="__('account.profile.current_password')" type="password" autocomplete="current-password" required />
                @endif
                <x-field name="password" :label="__('account.profile.new_password')" type="password" autocomplete="new-password" required />
                <x-field name="password_confirmation" :label="__('account.profile.repeat_password')" type="password" autocomplete="new-password" required />
                <button type="submit" class="water-ripple-target rounded-full border border-primary/40 bg-primary/10 hover:bg-primary hover:text-black px-6 py-2.5 font-display text-xs font-bold uppercase tracking-wider text-primary transition-colors">{{ __('account.profile.update_password') }}</button>
            </form>
        </section>
    </div>
</div>
@endsection
