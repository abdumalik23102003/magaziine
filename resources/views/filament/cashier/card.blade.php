<div class="fi-section" style="padding: .75rem" wire:key="order-{{ $order->id }}">
    <a href="{{ $this->orderUrl($order) }}"><strong>{{ $order->number }}</strong></a>
    @if ($fresh) <x-filament::badge color="danger">Yangi</x-filament::badge> @endif
    <x-filament::badge :color="$order->status->getColor()">{{ $order->status->getLabel() }}</x-filament::badge>
    <div>{{ $order->customer_name }} · {{ \App\Support\CourierText::money($order->total_price) }}</div>
</div>
