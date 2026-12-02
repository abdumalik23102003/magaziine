@extends('courier.layout')
@section('title', __('courier.list.mine_title'))
@section('content')
<h1>{{ __('courier.list.mine_title') }}</h1>
@if ($orders->isEmpty())
    <p class="muted">{{ __('courier.list.empty_mine') }}</p>
@else
    <div class="cr-list">
        @foreach ($orders as $order)
            @include('courier._order-card', ['order' => $order, 'mode' => 'mine'])
        @endforeach
    </div>
@endif
@endsection
