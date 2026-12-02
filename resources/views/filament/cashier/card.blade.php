@php
    $canConfirm = app(\App\Services\CashierService::class)->canConfirm($order);
    $canAssign = auth()->user()?->can('assignCourier', \App\Models\Order::class) && app(\App\Services\OrderAssignmentService::class)->canAssign($order);
    $color = $order->status->getColor();
@endphp
<div class="pos-order pos-tone-{{ $color }} {{ $fresh ? 'is-fresh' : '' }}" wire:key="order-{{ $order->id }}" @if ($fresh) wire:mouseenter="markSeen({{ $order->id }})" @endif>
    <div class="pos-order-head">
        <a href="{{ $this->orderUrl($order) }}" class="pos-order-no">{{ $order->number }}</a>
        <span class="pos-order-badges">
            @if ($fresh) <x-filament::badge color="danger" size="sm">Yangi</x-filament::badge> @endif
            <x-filament::badge :color="$color" size="sm">{{ $order->status->getLabel() }}</x-filament::badge>
        </span>
    </div>

    <div class="pos-order-line">
        <span>{{ $order->customer_name }}</span>
        @if ($order->phone) <a href="tel:{{ $order->phone }}" class="pos-muted">{{ $order->phone }}</a> @endif
    </div>

    <div class="pos-order-line pos-muted">
        <span>{{ $order->courier?->user?->name ?? "Kuryer yo'q" }}</span>
        <span>{{ $order->created_at?->copy()->timezone(\App\Support\LocalDay::timezone())->format('H:i') }}</span>
    </div>

    <div class="pos-order-ids">
        @foreach ($order->items as $item)
            <span class="pos-id" title="{{ $item->product_name }} / {{ $item->variant_name }}">
                P{{ $item->variant?->product_id ?? '?' }}·V{{ $item->product_variant_id ?? '?' }} ×{{ rtrim(rtrim((string) $item->quantity, '0'), '.') }}
            </span>
        @endforeach
    </div>

    <div class="pos-order-sum">
        <strong>{{ \App\Support\CourierText::money($order->total_price) }}</strong>
        @if ($order->payment_status === \App\Enums\PaymentStatus::Collected)
            <x-filament::badge color="warning" size="sm">Kuryerda: {{ \App\Support\CourierText::money($order->collected_amount) }}</x-filament::badge>
        @elseif ($order->payment_status === \App\Enums\PaymentStatus::Confirmed)
            <x-filament::badge color="success" size="sm">Tasdiqlangan</x-filament::badge>
        @endif
    </div>

    <div class="pos-order-actions">
        @if ($canConfirm)
            <button type="button" class="pos-btn pos-btn-green" wire:click="mountAction('confirm', { order: {{ $order->id }} })">✓ Tasdiqlash</button>
        @endif
        @if ($canAssign)
            <button type="button" class="pos-btn pos-btn-blue" wire:click="mountAction('assign', { order: {{ $order->id }} })">
                {{ $order->courier_id ? 'Kuryerni almashtirish' : 'Kuryer biriktirish' }}
            </button>
        @endif
        <a href="{{ $this->orderUrl($order) }}" class="pos-btn pos-btn-ghost">Ko'rish</a>
    </div>
</div>
