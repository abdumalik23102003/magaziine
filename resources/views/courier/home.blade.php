@extends('courier.layout')

@section('title', __('courier.app.title'))

@section('content')
<h1>{{ __('courier.app.hello', ['name' => auth()->user()->name]) }}</h1>
<p class="muted">{{ __('courier.app.intro') }}</p>
@endsection
