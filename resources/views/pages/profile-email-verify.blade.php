@extends('layouts.app')

@section('title', __('site.title_suffix', ['page' => __('account.verify.title')]))

@section('content')
<div class="mx-auto max-w-md py-10">
    <div class="dark-glass-card rounded-3xl p-8">
        <h1 class="font-display font-extrabold text-3xl text-text-crisp">{{ __('account.verify.title') }}</h1>
        <p class="mt-1 text-sm text-text-muted">{!! __('account.code_sent_to', ['email' => '<span class="font-bold text-text-crisp">'.e($email).'</span>', 'minutes' => \App\Services\Accounts\LoginCodeService::TTL_MINUTES]) !!} {{ __('account.verify.intro_suffix') }}</p>

        @if ($errors->has('email'))
            <p class="mt-4 rounded-xl border border-red-400/40 bg-red-400/10 px-4 py-3 text-sm text-red-300">{{ $errors->first('email') }}</p>
        @endif

        <form method="POST" action="{{ route('profile.email.confirm') }}" class="mt-8 space-y-5">
            @csrf
            <x-field name="code" :label="__('account.code_label')" autocomplete="one-time-code" inputmode="numeric" maxlength="12" pattern="[0-9 ]*" required />

            <button type="submit" class="water-ripple-target w-full rounded-full bg-primary hover:bg-emerald-400 py-3 font-display text-xs font-bold uppercase tracking-wider text-black transition-colors">{{ __('account.verify.submit') }}</button>
        </form>

        <form method="POST" action="{{ route('profile.email.store') }}" class="mt-5 text-center">
            @csrf
            <input type="hidden" name="email" value="{{ $email }}">
            <button type="submit" class="text-sm font-bold text-primary hover:underline">{{ __('account.send_new_code') }}</button>
        </form>

        <p class="mt-4 text-center text-sm text-text-muted">
            {{ __('account.wrong_email') }} <a href="{{ route('profile') }}" class="font-bold text-primary hover:underline">{{ __('account.verify.back') }}</a>
        </p>
    </div>
</div>
@endsection
