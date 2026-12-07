@extends('tma.layout')

@section('title', 'Disconnected')
@section('bare', '1')

@section('content')
<div class="center">
    <i class="bi bi-person-check empty-icon" aria-hidden="true"></i>
    <h1>{{ __('Telegram disconnected') }}</h1>
    <p class="muted">{{ __('Your website account is unchanged. Opening the shop again starts a new account for this Telegram.') }}</p>
    <a href="{{ route('tma.login') }}" class="btn">{{ __('Open the shop again') }}</a>
</div>
@endsection
