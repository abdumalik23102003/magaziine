@php
    $next = match ($order->status) {
        \App\Enums\OrderStatus::Assigned => 'on_the_way',
        \App\Enums\OrderStatus::OnTheWay => 'arrived',
        \App\Enums\OrderStatus::Arrived => 'delivered',
        default => null,
    };
@endphp
<a class="panel cr-order" href="{{ url('/courier/orders/'.$order->id) }}">
    <div class="row">
        <b>{{ \App\Support\CourierText::orderNumber($order) }}</b>
        <span class="muted small">{{ __('courier.status.'.$order->status->value) }}</span>
    </div>
    <div class="row">
        <span class="muted">{{ $order->customer_name }}</span>
        @if ($order->phone)<span class="cr-call">{{ $order->phone }}</span>@endif
    </div>
    @if ($order->address)<div class="row"><span class="muted small">{{ $order->address }}</span></div>@endif
    <div class="row total">
        <span class="muted small">{{ __('courier.card.cash_due') }}</span>
        <b class="cr-cash">{{ \App\Support\CourierText::money($order->cash_due) }}</b>
    </div>
    @if (($mode ?? '') === 'open')
        <form method="POST" action="{{ route('courier.orders.take', $order->id) }}" data-once style="margin-top:.5rem">
            @csrf
            <button type="submit" class="btn cr-step">{{ __('courier.step.take') }}</button>
        </form>
    @elseif (($mode ?? '') === 'mine' && $next)
        <form method="POST" action="{{ route('courier.orders.advance', $order->id) }}" data-once style="margin-top:.5rem">
            @csrf
            <button type="submit" class="btn cr-step">{{ __('courier.step.'.$next) }}</button>
        </form>
    @endif
</a>
