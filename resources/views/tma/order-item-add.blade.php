@if ($addable->isNotEmpty())
    <form method="POST" action="{{ route('orders.items.add', $order) }}" data-once class="panel">
        @csrf
        @error('variant_id')<p class="muted small">{{ $message }}</p>@enderror
        @error('quantity')<p class="muted small">{{ $message }}</p>@enderror
        @error('order')<p class="muted small">{{ $message }}</p>@enderror
        <label class="field"><span>{{ __('Add an item') }}</span>
            <select name="variant_id" required>
                @foreach ($addable as $variant)
                    <option value="{{ $variant->id }}">{{ $variant->product?->name }} — {{ $variant->name }} ({{ \App\Support\Money::display($variant->final_price) }})</option>
                @endforeach
            </select>
        </label>
        <label class="field"><span>{{ __('Quantity') }}</span>
            <input type="number" name="quantity" value="1" min="1" max="{{ \App\Services\Orders\CartService::MAX_QTY }}">
        </label>
        <button type="submit" class="btn btn-block">{{ __('Add') }}</button>
    </form>
@endif
