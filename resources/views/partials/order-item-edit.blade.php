{{-- Saytdagi buyurtma qatori: son va o'chirish (faqat pending..assigned). --}}
<div class="flex flex-wrap items-center justify-end gap-2 pb-3">
    <form method="POST" action="{{ route('orders.items.update', [$order, $item]) }}" class="flex items-center gap-2">
        @csrf
        @method('PUT')
        <input type="number" name="quantity" value="{{ (int) $item->quantity }}" min="1" max="{{ \App\Services\Orders\CartService::MAX_QTY }}"
            class="w-20 rounded-lg border border-border-glass bg-transparent px-2 py-1 text-sm font-mono text-text-crisp" aria-label="{{ __('checkout.order.quantity') }}">
        <button type="submit" class="rounded-full border border-primary/30 px-3 py-1 text-[11px] font-mono font-bold uppercase tracking-wider text-primary hover:bg-primary hover:text-black transition-colors">{{ __('checkout.order.update') }}</button>
    </form>
    <form method="POST" action="{{ route('orders.items.remove', [$order, $item]) }}" onsubmit="return confirm(@js(__('checkout.order.remove_confirm')))">
        @csrf
        @method('DELETE')
        <button type="submit" class="rounded-full border border-red-400/40 px-3 py-1 text-[11px] font-mono font-bold uppercase tracking-wider text-red-300 hover:bg-red-500/10 transition-colors">{{ __('checkout.order.remove') }}</button>
    </form>
</div>
