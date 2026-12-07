@extends('tma.layout')

@section('title', 'Verify email')
@section('back', route('tma.profile'))

@section('content')
<h1>{{ __('Verify your email') }}</h1>
<p class="muted">{{ __('We sent a 6-digit code to') }} <b>{{ $email }}</b>{{ __('. Your email changes only after you enter it.') }}</p>

<form method="POST" action="{{ route('tma.profile.email.confirm') }}" class="panel" data-once>
    @csrf
    <label class="field"><span>{{ __('6-digit code') }}</span>
        <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="12" pattern="[0-9 ]*" required>
    </label>
    <button type="submit" class="btn btn-block">{{ __('Verify email') }}</button>
</form>

<form method="POST" action="{{ route('tma.profile.email.store') }}" data-once>
    @csrf
    <input type="hidden" name="email" value="{{ $email }}">
    <button type="submit" class="btn btn-ghost btn-block">{{ __('Send a new code') }}</button>
</form>
@endsection
