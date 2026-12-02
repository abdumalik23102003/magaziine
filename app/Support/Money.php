<?php

namespace App\Support;

/**
 * Pulni butun sent (int) ko'rinishida hisoblaymiz: float xatolari bo'lmasin.
 * S1 bosqichi: bazadagi qiymat so'mda (masalan 15000.00), hisob-kitob (cents) o'zgarmaydi,
 * mijozga esa faqat display() orqali "15 000 so'm" ko'rinadi.
 */
final class Money
{
    public static function cents(string|int|float|null $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    public static function format(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    /** Hisoblangan narxni butun so'mga yaxlitlaydi (chegirma foizi, soliq va h.k.). */
    public static function roundSom(string|int|float|null $amount): int
    {
        return (int) round((float) $amount);
    }

    /** Valyuta qo'shimchasi: lang/{uz,ru,en}/money.php dagi suffix. */
    public static function suffix(): string
    {
        return (string) __('money.suffix');
    }

    /** 1250000 -> "1 250 000 so'm" (bo'sh joy ajratgich, kasr yo'q, suffiks tilga qarab). */
    public static function display(string|int|float|null $amount): string
    {
        $value = self::roundSom($amount);
        $sign = $value < 0 ? '-' : '';

        return $sign.number_format(abs($value), 0, '', ' ').' '.self::suffix();
    }
}
