<?php

namespace App\Http\Controllers\Tma;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\Orders\CartService;
use App\Services\Orders\WishlistService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/** Sevimlilar (saytdagi va botdagi bilan bitta ro'yxat). */
class FavoriteController extends Controller
{
    public function index(WishlistService $wishlist): View
    {
        $favorites = $wishlist->summary();

        return view('tma.favorites', [
            'items' => $favorites['items'],
            'slugs' => Product::query()->whereIn('id', array_column($favorites['items'], 'id'))->pluck('slug', 'id'),
        ]);
    }

    public function moveToCart(WishlistService $wishlist, CartService $cart): RedirectResponse
    {
        $moved = $wishlist->moveAllToCart($cart);

        return redirect()->route('tma.cart')->with('status', $moved === 1 ? __('1 item moved to cart') : __(':count items moved to cart', ['count' => $moved]));
    }
}
