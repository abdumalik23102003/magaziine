{{-- Saytdagi buyurtmaga mahsulot qo'shish. $addable: OrderItemChanges::addable() --}}
@if ($addable->isNotEmpty())
    <form method="POST" action="{{ route('orders.items.add', $order) }}" class="mt-4 flex flex-wrap items-center gap-2 border-t border-border-glass pt-4">
        @csrf
        @error('variant_id')<p class="w-full text-xs text-red-400" role="alert">{{ $message }}</p>@enderror
        @error('quantity')<p class="w-full text-xs text-red-400" role="alert">{{ $message }}</p>@enderror
        @error('order')<p class="w-full text-xs text-red-400" role="alert">{{ $message }}</p>@enderror
        <select name="variant_id" required class="min-w-0 flex-1 rounded-lg border border-border-glass bg-transparent px-2 py-2 text-sm text-text-crisp">
            @foreach ($addable as $variant)
                <option value="{{ $variant->id }}">{{ $variant->product?->name }} — {{ $variant->name }} ({{ \App\Support\Money::display($variant->final_price) }})</option>
            @endforeach
        </select>
        <input type="number" name="quantity" value="1" min="1" max="{{ \App\Services\Orders\CartService::MAX_QTY }}"
            class="w-20 rounded-lg border border-border-glass bg-transparent px-2 py-2 text-sm font-mono text-text-crisp" aria-label="{{ __('checkout.order.quantity') }}">
        <button type="submit" class="rounded-full bg-primary px-5 py-2 font-display text-xs font-bold uppercase tracking-wider text-black">{{ __('checkout.order.add_item') }}</button>
    </form>
@endif
