@extends('tma.layout')

@section('title', 'Verify email')
@section('back', route('tma.profile'))

@section('content')
<h1>Verify your email</h1>
<p class="muted">We sent a 6-digit code to <b>{{ $email }}</b>. Your email changes only after you enter it.</p>

<form method="POST" action="{{ route('tma.profile.email.confirm') }}" class="panel" data-once>
    @csrf
    <label class="field"><span>6-digit code</span>
        <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="12" pattern="[0-9 ]*" required>
    </label>
    <button type="submit" class="btn btn-block">Verify email</button>
</form>

<form method="POST" action="{{ route('tma.profile.email.store') }}" data-once>
    @csrf
    <input type="hidden" name="email" value="{{ $email }}">
    <button type="submit" class="btn btn-ghost btn-block">Send a new code</button>
</form>
@endsection
