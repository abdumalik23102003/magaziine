@php($blocks = $this->queue)
<div class="pos-queue">
    @if (collect($blocks)->sum('total') === 0)
        <div class="pos-panel pos-empty pos-allclear">{{ __('ux_cashier.queue_empty') }}</div>
    @endif

    @foreach ($blocks as $key => $block)
        <section class="pos-panel pos-q pos-q-{{ $key }} {{ $block['total'] === 0 ? 'is-empty' : '' }}" wire:key="q-{{ $key }}">
            <div class="pos-q-head">
                <h2 class="pos-h2">{{ __('ux_cashier.sections.'.$key.'.title') }}<span class="pos-count">{{ $block['total'] }}</span></h2>
                <span class="pos-muted">{{ __('ux_cashier.sections.'.$key.'.hint') }}</span>
            </div>

            @if ($block['total'] > 0)
                <div class="pos-orders">
                    @foreach ($block['rows'] as $order)
                        @include('filament.cashier.card', ['order' => $order, 'fresh' => in_array($order->id, $freshIds, true)])
                    @endforeach
                </div>
                @if ($block['total'] > $block['rows']->count())
                    <p class="pos-muted">{{ __('ux_cashier.more', ['n' => $block['total'] - $block['rows']->count()]) }}</p>
                @endif
            @else
                <p class="pos-muted">{{ __('ux_cashier.sections.'.$key.'.empty') }}</p>
            @endif
        </section>
    @endforeach
</div>
