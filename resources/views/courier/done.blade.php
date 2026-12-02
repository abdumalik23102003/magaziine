@extends('courier.layout')
@section('title', __('courier.list.done_title'))
@section('content')
<h1>{{ __('courier.list.done_title') }}</h1>
@if ($orders->isEmpty())
    <p class="muted">{{ __('courier.list.empty_done') }}</p>
@else
    <div class="cr-list">
        @foreach ($orders as $order)
            @include('courier._order-card', ['order' => $order, 'mode' => 'done'])
        @endforeach
    </div>
@endif
@endsection
