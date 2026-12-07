@extends('tma.layout')

@section('bare', '1')

@section('content')
<div id="tma-login" class="center" data-url="{{ route('tma.auth') }}">
    <i class="bi bi-basket2-fill empty-icon" aria-hidden="true"></i>
    <h1>FoodMart</h1>
    <p id="tma-status" class="muted" role="status">{{ __('Signing you in...') }}</p>
    <button type="button" id="tma-retry" class="btn" hidden>{{ __('Try again') }}</button>
    <noscript><p>{{ __('JavaScript is required.') }}</p></noscript>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('js/pages/tma-login.js') }}"></script>
@endpush
