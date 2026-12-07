@extends('tma.layout')

@section('title', 'Profile')
@section('back', route('tma.home'))

@section('content')
@php($placeholder = $user->isTelegramPlaceholder())
<header class="hello">
    <span class="avatar" id="settings-avatar">
        @if ($user->avatarUrl())
            <img src="{{ $user->avatarUrl() }}" alt="">
        @else
            {{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}
        @endif
    </span>
    <div class="grow">
        <b>{{ $user->name }}</b>
        <span class="muted small">{{ $user->email ?? ($user->telegram_username ? '@'.$user->telegram_username : __('Telegram account')) }}</span>
    </div>
</header>

<a href="{{ route('tma.support') }}" class="btn btn-soft btn-block"><i class="bi bi-chat-dots" aria-hidden="true"></i> {{ __('Chat with support') }}</a>
@if ($user->isCourier())
<form method="POST" action="{{ route('tma.mode') }}" data-once>
    @csrf
    <button type="submit" class="btn btn-soft btn-block">{{ __('bot.menu.to_courier') }}</button>
</form>
@endif

<h2>{{ __('Profile photo') }}</h2>
<div class="panel">
    <form method="POST" action="{{ route('tma.profile.avatar.update') }}" enctype="multipart/form-data" data-once>
        @csrf
        <label class="field"><span>{{ __('JPG, PNG or WebP, up to 4 MB') }}</span>
            <input type="file" name="avatar" id="avatar-input" accept="image/png,image/jpeg,image/webp" required>
        </label>
        <button type="submit" class="btn btn-small">{{ __('Upload') }}</button>
    </form>
    @if ($user->avatar_path)
        <form method="POST" action="{{ route('tma.profile.avatar.destroy') }}" data-confirm="Remove your profile photo?">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-danger btn-small">{{ __('Remove photo') }}</button>
        </form>
    @endif
</div>

<h2>{{ __('My details') }}</h2>
<form method="POST" action="{{ route('profile.update') }}" class="panel" data-once>
    @csrf
    @method('PUT')
    <label class="field"><span>{{ __('Name') }}</span>
        <input type="text" name="name" value="{{ old('name', $user->name) }}" maxlength="120" required>
    </label>
    <label class="field"><span>{{ __('Phone') }}</span>
        <input type="tel" name="phone" value="{{ old('phone', $user->phone) }}" maxlength="32">
    </label>
    <label class="field"><span>{{ __('Address') }}</span>
        <input type="text" name="address" value="{{ old('address', $user->address) }}" maxlength="255">
    </label>
    <button type="submit" class="btn btn-block">{{ __('Save') }}</button>
</form>

<h2>Email</h2>
<form method="POST" action="{{ route('tma.profile.email.store') }}" class="panel" data-once>
    @csrf
    <p class="muted small">
        @if ($user->email)
            {{ $user->email }} &middot; {{ $user->email_verified_at ? 'verified' : 'not verified' }}
        @else
            {{ __('No email added yet.') }}
        @endif
    </p>
    <label class="field"><span>{{ $user->email ? __('New or current email') : 'Email' }}</span>
        <input type="email" name="email" value="{{ old('email', $user->email_verified_at ? '' : $user->email) }}" maxlength="255" autocomplete="email" required>
    </label>
    <button type="submit" class="btn btn-small">{{ __('Send code') }}</button>
</form>

@if ($placeholder)
    <h2>{{ __('Already shop on the website?') }}</h2>
    <form method="POST" action="{{ route('tma.profile.link') }}" class="panel" data-once>
        @csrf
        <p class="muted small">{{ __('Sign in once to use the same account here, in the bot and on the website. Your cart, favorites and orders move with you.') }}</p>
        <label class="field"><span>{{ __('Website email') }}</span>
            <input type="email" name="email" value="{{ $errors->has('link') ? old('email') : '' }}" maxlength="255" autocomplete="username" required>
        </label>
        <label class="field"><span>{{ __('Password') }}</span>
            <input type="password" name="password" maxlength="255" autocomplete="current-password" required>
        </label>
        <button type="submit" class="btn btn-block">{{ __('Connect my account') }}</button>
        <p class="muted small">{{ __('No password (email code, Google or GitHub)? On the website open Settings and press Connect Telegram.') }}</p>
    </form>
@endif

<h2>Telegram</h2>
<div class="panel">
    <form method="POST" action="{{ route('tma.profile.telegram.update') }}" data-once>
        @csrf
        @method('PUT')
        <label class="switch">
            <input type="checkbox" name="telegram_notifications" value="1" @checked($user->telegram_notifications)>
            <span>{{ __('Send me order updates in the bot') }}</span>
        </label>
        <label class="field"><span>{{ __('Bot language') }}</span>
            <select name="locale">
                @foreach (['uz' => "O'zbekcha", 'ru' => 'Русский', 'en' => 'English'] as $code => $name)
                    <option value="{{ $code }}" @selected(($user->locale ?? config('telegram.default_locale')) === $code)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <button type="submit" class="btn btn-small">{{ __('Save') }}</button>
    </form>
    @unless ($placeholder)
        <form method="POST" action="{{ route('tma.profile.telegram.disconnect') }}" data-confirm="Disconnect Telegram from this account?">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-danger btn-small">{{ __('Disconnect Telegram') }}</button>
        </form>
    @endunless
</div>

<h2>{{ __('Appearance') }}</h2>
<div class="panel">
    <p class="label">{{ __('Theme') }}</p>
    <div class="choices" role="group" aria-label="{{ __('Theme') }}">
        @foreach (['dark' => ['account.settings.theme_dark', '#00f59b'], 'mint' => ['account.settings.theme_mint', '#10b981'], 'lavender' => ['account.settings.theme_lavender', '#a78bfa']] as $value => [$name, $color])
            <button type="button" data-pref="theme" data-value="{{ $value }}" aria-pressed="false"><span class="dot" style="background: {{ $color }}"></span>{{ __($name) }}</button>
        @endforeach
    </div>
    @foreach ([
        'font' => [__('account.settings.text_font'), ['jakarta' => 'Jakarta', 'hanken' => 'Hanken', 'inter' => 'Inter', 'atkinson' => __('account.settings.font_atkinson'), 'system' => __('account.settings.font_system'), 'serif' => __('account.settings.font_serif'), 'mono' => 'Mono']],
        'heading' => [__('account.settings.headings'), ['display' => __('account.settings.default'), 'body' => __('account.settings.same_as_text'), 'serif' => 'Serif']],
        'size' => [__('account.settings.text_size'), ['sm' => __('account.settings.size_sm'), 'md' => __('account.settings.size_md'), 'lg' => __('account.settings.size_lg'), 'xl' => __('account.settings.size_xl')]],
        'motion' => [__('account.settings.animations'), ['full' => __('account.settings.full'), 'reduced' => __('account.settings.reduced')]],
        'ambient' => [__('account.settings.ambient'), ['on' => __('account.settings.on'), 'off' => __('account.settings.off')]],
    ] as $key => [$title, $options])
        <p class="label">{{ $title }}</p>
        <div class="choices" role="group" aria-label="{{ $title }}">
            @foreach ($options as $value => $name)
                <button type="button" data-pref="{{ $key }}" data-value="{{ $value }}" aria-pressed="false">{{ $name }}</button>
            @endforeach
        </div>
    @endforeach
    <button type="button" id="settings-reset" class="btn btn-ghost btn-small">{{ __('Reset appearance') }}</button>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('js/pages/settings.js') }}"></script>
@endpush
