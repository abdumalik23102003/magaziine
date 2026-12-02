@extends('courier.layout')
@section('title', __('courier.list.mine_title'))
@section('content')
<div data-live-region="main" style="display:contents" data-live-channel="courier.{{ request()->attributes->get('courier')?->id }}">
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
</div>
@endsection
