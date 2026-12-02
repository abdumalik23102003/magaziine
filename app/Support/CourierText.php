<?php

namespace App\Support;

/** Kuryer ilovasidagi matn yordamchilari. */
final class CourierText
{
    /** "12.50" -> "$12.50" (prefiks/suffiks config/courier.php da). */
    public static function money(string|int|float|null $amount): string
    {
        return (string) config('courier.currency_prefix')
            .number_format((float) $amount, 2, '.', '')
            .(string) config('courier.currency_suffix');
    }

    /** Buyurtma raqami: order.number bo'lsa o'sha, aks holda FM-00042. */
    public static function orderNumber(object $order): string
    {
        $number = $order->number ?? null;
        if ($number !== null && $number !== '') {
            return (string) $number;
        }

        return 'FM-'.str_pad((string) $order->getKey(), 5, '0', STR_PAD_LEFT);
    }
}
