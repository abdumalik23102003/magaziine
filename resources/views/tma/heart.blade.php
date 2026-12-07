@php($saved = in_array($product->id, $favorites ?? [], true))
<form method="POST" action="{{ route('wishlist.toggle', $product->id) }}" class="heart" data-fav="{{ $product->id }}">
    @csrf
    <button type="submit" @class(['on' => $saved]) aria-pressed="{{ $saved ? 'true' : 'false' }}" aria-label="{{ __('Favorite :name', ['name' => $product->name]) }}">
        <i class="bi {{ $saved ? 'bi-heart-fill' : 'bi-heart' }}" aria-hidden="true"></i>
    </button>
</form>
