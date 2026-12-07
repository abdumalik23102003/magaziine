@php
    $color = $order->status->getColor();
    $main = $this->mainAction($order);
    $menu = $this->menuItems($order);
    $names = $order->items->take(2)->map(fn ($item): string => $item->product_name.' ×'.((float) $item->quantity))->implode(', ');
    $rest = max(0, $order->items->count() - 2);
@endphp
<div class="pos-order pos-tone-{{ $color }} {{ $fresh ? 'is-fresh' : '' }}" wire:key="order-{{ $order->id }}" @if ($fresh) wire:mouseenter="markSeen({{ $order->id }})" @endif>
    <div class="pos-order-head">
        <a href="{{ $this->orderUrl($order) }}" class="pos-order-no">{{ $order->number }}</a>
        <span class="pos-order-badges">
            @if ($fresh) <x-filament::badge color="danger" size="sm">{{ __('ux_cashier.card.new') }}</x-filament::badge> @endif
            <x-filament::badge :color="$color" size="sm">{{ $order->status->getLabel() }}</x-filament::badge>
        </span>
    </div>

    <div class="pos-order-line">
        <span>{{ $order->customer_name }}</span>
        @if ($order->phone) <a href="{{ \App\Support\MapLink::tel($order->phone) }}" class="pos-muted">{{ $order->phone }}</a> @endif
    </div>

    <div class="pos-order-line pos-muted">
        <span>{{ $order->courier?->user?->name ?? __('ux_cashier.card.no_courier') }}</span>
        <span>{{ $order->created_at?->copy()->timezone(\App\Support\LocalDay::timezone())->format('H:i') }}</span>
    </div>

    @if ($names !== '')
        <div class="pos-order-items pos-muted">{{ $names }}@if ($rest > 0) {{ __('ux_cashier.card.more_items', ['n' => $rest]) }}@endif</div>
    @endif

    <div class="pos-order-sum">
        <strong>{{ \App\Support\CourierText::money($order->total_price) }}</strong>
        @if ($order->payment_status === \App\Enums\PaymentStatus::Collected)
            <x-filament::badge color="warning" size="sm">{{ __('ux_cashier.card.courier_cash', ['sum' => \App\Support\CourierText::money($order->collected_amount)]) }}</x-filament::badge>
        @elseif ($order->payment_status === \App\Enums\PaymentStatus::Confirmed)
            <x-filament::badge color="success" size="sm">{{ __('ux_cashier.card.confirmed') }}</x-filament::badge>
        @endif
    </div>

    <div class="pos-order-actions">
        @if ($main === null)
            <a href="{{ $this->orderUrl($order) }}" class="pos-btn pos-btn-ghost pos-order-main">{{ __('ux_cashier.menu.view') }}</a>
        @elseif ($main['type'] === 'call')
            <a href="{{ $main['href'] }}" class="pos-btn pos-btn-blue pos-order-main">📞 {{ $main['label'] }}</a>
        @elseif ($main['type'] === 'advance')
            <button type="button" class="pos-btn pos-btn-{{ $main['tone'] }} pos-order-main" wire:loading.attr="disabled"
                wire:click="mountAction('advance', { order: {{ $order->id }}, to: '{{ $main['to'] }}' })">{{ $main['label'] }}</button>
        @elseif ($main['type'] === 'assign')
            <button type="button" class="pos-btn pos-btn-{{ $main['tone'] }} pos-order-main"
                wire:click="mountAction('assign', { order: {{ $order->id }} })">{{ $main['label'] }}</button>
        @elseif ($main['type'] === 'confirm')
            <button type="button" class="pos-btn pos-btn-{{ $main['tone'] }} pos-order-main"
                wire:click="mountAction('confirm', { order: {{ $order->id }} })">✓ {{ $main['label'] }}</button>
        @endif

        <div class="pos-menu" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape.window="open = false">
            <button type="button" class="pos-btn pos-btn-ghost pos-menu-btn" x-on:click="open = ! open" aria-label="{{ __('ux_cashier.menu.more') }}">⋯</button>
            <div class="pos-menu-list" x-show="open" x-cloak style="display: none">
                @foreach ($menu as $item)
                    @if ($item['type'] === 'link')
                        <a href="{{ $item['href'] }}" class="pos-menu-item">{{ $item['label'] }}</a>
                    @else
                        <button type="button" class="pos-menu-item {{ $item['danger'] ? 'is-danger' : '' }}" x-on:click="open = false"
                            wire:click="mountAction('{{ $item['action'] }}', { order: {{ $order->id }} })">{{ $item['label'] }}</button>
                    @endif
                @endforeach
            </div>
        </div>
    </div>
</div>
