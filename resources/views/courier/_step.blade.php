@php
    $compact = $compact ?? false;
    $next = match ($order->status) {
        \App\Enums\OrderStatus::Assigned => 'on_the_way',
        \App\Enums\OrderStatus::OnTheWay => 'arrived',
        default => null,
    };
@endphp
@if ($next !== null)
    <form method="POST" action="{{ route('courier.orders.advance', $order->id) }}" data-once @if ($next === 'on_the_way') data-geo @endif>
        @csrf
        @if ($next === 'on_the_way')
            <input type="hidden" name="lat">
            <input type="hidden" name="lng">
        @endif
        <span class="muted small cr-next">{{ __('ux_courier.next') }}</span>
        <button type="submit" class="btn cr-step">{{ __('courier.step.'.$next) }}</button>
    </form>
@elseif ($order->status === \App\Enums\OrderStatus::Arrived)
    <form method="POST" action="{{ route('courier.orders.collect', $order->id) }}" data-once>
        @csrf
        @if ($compact)
            <input type="hidden" name="collected_amount" value="{{ $order->cash_due }}">
        @else
            <label>{{ __('courier.collect.amount') }}
                <input type="number" step="0.01" min="0" name="collected_amount" value="{{ $order->cash_due }}">
            </label>
        @endif
        @if ($order->delivery_code)
            <label>{{ __('courier.collect.code') }}
                <input type="text" inputmode="numeric" name="delivery_code" maxlength="16" required>
            </label>
        @endif
        <span class="muted small cr-next">{{ __('ux_courier.next') }}</span>
        <button type="submit" class="btn cr-step">{{ __('courier.step.delivered') }}</button>
    </form>
@endif
