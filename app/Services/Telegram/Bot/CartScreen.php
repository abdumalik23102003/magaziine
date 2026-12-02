<?php

namespace App\Services\Telegram\Bot;

use App\Services\CartService;
use App\Services\WishlistService;

/** Savat va sevimlilar (saytdagi bilan bir xil ma'lumot). */
class CartScreen
{
    public function __construct(private CartService $cartService, private WishlistService $wishlist) {}

    public function cart(BotContext $c): void
    {
        $cart = $this->cartService->summary();

        if ($cart['items'] === []) {
            $c->show($c->t('cart.empty'), [[$c->button($c->t('menu.catalog'), 'cat')]]);

            return;
        }

        $lines = [$c->t('cart.title')];
        $rows = [];

        // Telegram klaviaturasi cheklangan: bir ekranda 20 tagacha qator.
        foreach (array_slice($cart['items'], 0, 20) as $index => $item) {
            $number = $index + 1;
            $lines[] = "\n{$number}. <b>".e($item['name']).'</b> ('.e($item['variant']).")\n{$item['qty']} × ".\App\Support\Money::display($item['price']).' = <b>'.\App\Support\Money::display($item['line_total']).'</b>';
            $rows[] = [
                $c->button('➖', "ci:{$item['id']}:".($item['qty'] - 1)),
                $c->button("#{$number}: {$item['qty']}", 'p:'.$item['product_id']),
                $c->button('➕', "ci:{$item['id']}:".($item['qty'] + 1)),
                $c->button('🗑', "ci:{$item['id']}:0"),
            ];
        }

        $lines[] = "\n".$c->t('cart.subtotal', ['amount' => \App\Support\Money::display($cart['subtotal'])]);
        if ($cart['tax_rate']) {
            $lines[] = $c->t('cart.tax', ['amount' => \App\Support\Money::display($cart['tax'])]);
        }
        $lines[] = $cart['qualifies'] ? $c->t('cart.free') : $c->t('cart.remaining', ['amount' => \App\Support\Money::display($cart['remaining'])]);
        $lines[] = $c->t('cart.total', ['amount' => \App\Support\Money::display($cart['total'])]);

        $rows[] = [$c->button($c->t('cart.checkout'), 'co:start')];
        $rows[] = [$c->button($c->t('cart.clear'), 'cclr'), $c->button($c->t('menu.catalog'), 'cat')];
        if ($app = $c->appRow('cart')) {
            $rows[] = $app;
        }

        $c->show(implode("\n", $lines), $rows);
    }

    public function quantity(BotContext $c, int $variantId, int $qty): void
    {
        $this->cartService->set($variantId, $qty);
        $this->cart($c);
    }

    public function clear(BotContext $c, bool $confirmed): void
    {
        if (! $confirmed) {
            $c->show($c->t('cart.confirm_clear'), [[$c->button($c->t('yes'), 'cclr:y'), $c->button($c->t('no'), 'cart')]]);

            return;
        }

        $this->cartService->clear();
        $this->cart($c);
    }

    public function favorites(BotContext $c): void
    {
        $list = $this->wishlist->summary();

        if ($list['items'] === []) {
            $c->show($c->t('favorites.empty'), [[$c->button($c->t('menu.catalog'), 'cat')]]);

            return;
        }

        $lines = [$c->t('favorites.title')];
        $rows = [];
        foreach (array_slice($list['items'], 0, 20) as $index => $item) {
            $number = $index + 1;
            $lines[] = "\n{$number}. <b>".e($item['name']).'</b> ('.e($item['variant']).") — ".\App\Support\Money::display($item['price']);
            $rows[] = [
                $c->button("#{$number} 👁", 'p:'.$item['id']),
                $item['variant_id'] ? $c->button('🛒', 'fa:'.$item['id']) : $c->button('⛔', 'soldout'),
                $c->button('🗑', 'fd:'.$item['id']),
            ];
        }

        $rows[] = [$c->button($c->t('favorites.move_all'), 'fall')];
        $rows[] = [$c->button($c->t('menu.cart'), 'cart'), $c->button($c->t('menu.catalog'), 'cat')];

        $c->show(implode("\n", $lines), $rows);
    }

    public function favoriteToCart(BotContext $c, int $productId): void
    {
        $item = collect($this->wishlist->summary()['items'])->firstWhere('id', $productId);

        if ($item && $item['variant_id']) {
            $this->cartService->add($item['variant_id'], 1);
            $c->toast($c->t('product.added', ['count' => $this->cartService->summary()['count']]));
        }
    }

    public function removeFavorite(BotContext $c, int $productId): void
    {
        $this->wishlist->remove($productId);
        $this->favorites($c);
    }

    public function moveAll(BotContext $c): void
    {
        $moved = $this->wishlist->moveAllToCart($this->cartService);
        $c->toast($c->t('favorites.moved', ['count' => $moved]));
        $this->cart($c);
    }
}
