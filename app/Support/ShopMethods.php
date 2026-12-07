<?php

namespace App\Support;

use Illuminate\Support\Facades\Lang;

/** config/shop.php dagi yetkazish va to'lov usullari, nomlari joriy tilda (lang/{uz,ru,en}/checkout.php). */
final class ShopMethods
{
    /**
     * @return array<string, array{name: string, tag: string, text: string, fee: int|float}>
     */
    public static function delivery(): array
    {
        return self::translated((array) config('shop.delivery_methods'), 'checkout.methods');
    }

    /**
     * @return array<string, array{name: string, text: string, icon: string}>
     */
    public static function payment(): array
    {
        return self::translated((array) config('shop.payment_methods'), 'checkout.payments');
    }

    public static function deliveryName(?string $key): string
    {
        return self::delivery()[$key]['name'] ?? (string) $key;
    }

    public static function paymentName(?string $key): string
    {
        return self::payment()[$key]['name'] ?? (string) $key;
    }

    /**
     * @param  array<string, array<string, mixed>>  $methods
     * @return array<string, array<string, mixed>>
     */
    private static function translated(array $methods, string $group): array
    {
        foreach ($methods as $key => $method) {
            $translation = Lang::has("{$group}.{$key}") ? (array) __("{$group}.{$key}") : [];
            $methods[$key] = array_merge($method, $translation);
        }

        return $methods;
    }
}
