@extends('tma.layout')

@section('title', 'Merge accounts')
@section('back', $cancel)

@section('content')
@include('partials.link-steps', ['current' => 2])
<h1>Merge your accounts?</h1>
<p class="muted">The code proved that you own <b>{{ $email }}</b>, and this email already belongs to another account. Merging keeps one account and moves everything into it: orders, cart, favorites, reviews and chats. This cannot be undone.</p>

@foreach ([['This account', $current, $currentSummary, $keep === 'current'], ['Account with this email', $other, $otherSummary, $keep === 'other']] as [$label, $account, $stats, $kept])
    <div class="panel">
        <p class="muted">{{ $label }}</p>
        <p><b>{{ $account->name }}</b></p>
        <p class="muted">{{ $stats['orders'] }} orders &middot; {{ $stats['favorites'] }} favorites &middot; {{ $stats['cart_items'] }} in cart</p>
        <p class="muted">{{ $kept ? 'This one is kept' : 'Merged into the other and removed' }}</p>
    </div>
@endforeach

<form method="POST" action="{{ $action }}" data-once>
    @csrf
    <button type="submit" class="btn btn-block">Merge accounts</button>
</form>

<a href="{{ $cancel }}" class="btn btn-ghost btn-block">Cancel</a>
@endsection
