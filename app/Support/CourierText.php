<?php

namespace App\Support;

/** Kuryer ilovasidagi matn yordamchilari. */
final class CourierText
{
    /** "12.50" -> "$12.50" (prefiks/suffiks config/courier.php da). */
    public static function money(string|int|float|null $amount): string
    {
        return (string) config('courier.currency_prefix').number_format((float) $amount, 2, '.', '').(string) config('courier.currency_suffix');
    }
}
