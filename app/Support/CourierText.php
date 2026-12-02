<?php

namespace App\Support;

/** Kuryer ilovasidagi matn yordamchilari. */
final class CourierText
{
    /** "15000.00" -> "15 000 so'm" (yagona format: Money::display). */
    public static function money(string|int|float|null $amount): string
    {
        return Money::display($amount);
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
