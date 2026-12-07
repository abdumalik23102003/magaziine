@php($tel = \App\Support\MapLink::tel($order->phone))
<div class="panel cr-order">
    <a class="cr-order-link" href="{{ url('/courier/orders/'.$order->id) }}">
        <div class="row">
            <b>{{ \App\Support\CourierText::orderNumber($order) }}</b>
            <span class="small status status-{{ $order->status->value }}">{{ $order->status->label() }}</span>
        </div>
    </a>
    {{-- Telefon karta havolasidan tashqarida: ichma-ich <a> bo'lmaydi, bosilsa qo'ng'iroq. --}}
    <div class="row">
        <span class="muted">{{ $order->customer_name }}</span>
        @if ($tel)<a href="{{ $tel }}">{{ $order->phone }}</a>@endif
    </div>
    <a class="cr-order-link" href="{{ url('/courier/orders/'.$order->id) }}">
        @if ($order->address)<div class="row"><span class="muted small">{{ $order->address }}</span></div>@endif
        <div class="row total">
            <span class="muted small">{{ __('courier.card.cash_due') }}</span>
            <b class="cr-cash">{{ \App\Support\CourierText::money($order->cash_due) }}</b>
        </div>
    </a>
    @if (($mode ?? '') === 'open')
        <form method="POST" action="{{ route('courier.orders.take', $order->id) }}" data-once style="margin-top:.5rem">
            @csrf
            <button type="submit" class="btn cr-step">{{ __('courier.step.take') }}</button>
        </form>
    @endif
</div>
