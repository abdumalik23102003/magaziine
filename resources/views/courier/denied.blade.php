@extends('courier.layout')

@section('bare', '1')
@section('title', __('courier.app.title'))

@section('content')
<div class="center">
    <i class="bi bi-slash-circle empty-icon" aria-hidden="true"></i>
    <h1>{{ __('courier.app.title') }}</h1>
    <p class="muted">{{ $blocked ? __('courier.denied.blocked') : __('courier.denied.not_courier') }}</p>
</div>
@endsection
