@extends('courier.layout')
@section('title', __('courier.list.open_title'))
@section('content')
<h1>{{ __('courier.list.open_title') }}</h1>
@if ($orders->isEmpty())
    <p class="muted">{{ __('courier.list.empty_open') }}</p>
@else
    <div class="cr-list">
        @foreach ($orders as $order)
            @include('courier._order-card', ['order' => $order, 'mode' => 'open'])
        @endforeach
    </div>
@endif
@endsection
