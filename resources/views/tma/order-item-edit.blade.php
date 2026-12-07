{{-- Mini App: buyurtma qatori tahriri. Sayt marshrutlariga yuboriladi (Mini App ham shu sessiya bilan ishlaydi). --}}
<div class="row" style="gap:.5rem;justify-content:flex-end">
    <form method="POST" action="{{ route('orders.items.update', [$order, $item]) }}" data-once style="display:flex;gap:.4rem;align-items:center">
        @csrf
        @method('PUT')
        <input type="number" name="quantity" value="{{ (int) $item->quantity }}" min="1" max="{{ \App\Services\Orders\CartService::MAX_QTY }}" style="width:4.5rem" aria-label="{{ __('Quantity') }}">
        <button type="submit" class="btn btn-soft">{{ __('Update') }}</button>
    </form>
    <form method="POST" action="{{ route('orders.items.remove', [$order, $item]) }}" data-confirm="Remove this item?">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn btn-danger">{{ __('Remove') }}</button>
    </form>
</div>
