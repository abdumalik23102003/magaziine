@php
    $courier = request()->attributes->get('courier');
    $km = \App\Support\CourierCurrent::distanceKm($order, $courier);
    $tz = (string) config('support.hours.timezone', 'Asia/Tashkent');
    $eta = $order->eta_at?->copy()->timezone($tz)->format('H:i');
    $tel = preg_replace('/[^\d+]/', '', (string) $order->phone) ?? '';
    $map = $order->map_url ?? ('https://www.openstreetmap.org/search?query='.urlencode((string) $order->address));
@endphp
<div class="panel cr-now">
    <div class="row">
        <b>{{ \App\Support\CourierText::orderNumber($order) }}</b>
        <span class="small status status-{{ $order->status->value }}">{{ $order->status->label() }}</span>
    </div>

    <a class="cr-addr" href="{{ url('/courier/orders/'.$order->id) }}">{{ $order->address ?: '—' }}</a>

    <div class="row">
        <span class="muted">{{ $order->customer_name }}</span>
        @if ($order->phone)<span>{{ $order->phone }}</span>@endif
    </div>
    <div class="row">
        <span class="muted small">{{ __('courier.card.cash_due') }}</span>
        <b class="cr-cash">{{ \App\Support\CourierText::money($order->cash_due) }}</b>
    </div>

    @if ($km !== null || $eta !== null)
        <div class="row muted small">
            <span>@if ($km !== null){{ \App\Support\CourierCurrent::distanceText($km) }}@endif</span>
            <span>@if ($eta !== null){{ __('ux_courier.eta', ['time' => $eta]) }}@endif</span>
        </div>
    @endif

    <div class="cr-tools">
        @if ($tel !== '')
            <a class="btn btn-soft" href="tel:{{ $tel }}"><i class="bi bi-telephone" aria-hidden="true"></i> {{ __('ux_courier.call') }}</a>
        @endif
        <a class="btn btn-soft" href="{{ $map }}" target="_blank" rel="noopener"><i class="bi bi-geo-alt" aria-hidden="true"></i> {{ __('ux_courier.map') }}</a>
        @if ($order->hasLocation() && in_array($order->status, [\App\Enums\OrderStatus::Assigned, \App\Enums\OrderStatus::OnTheWay, \App\Enums\OrderStatus::Arrived], true))
            <form method="POST" action="{{ route('courier.orders.location', $order->id) }}" class="cr-inline">
                @csrf
                <button type="submit" class="btn btn-soft"><i class="bi bi-send" aria-hidden="true"></i> {{ __('ux_courier.send_location') }}</button>
            </form>
        @endif
    </div>

    @include('courier._step', ['order' => $order, 'compact' => true])
</div>
