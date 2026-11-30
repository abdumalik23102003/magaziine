<?php

namespace App\Services\Telegram\Bot;

use Illuminate\Support\Facades\Lang;

/** config/shop.php dagi nomlarning tarjimasi (tarjima bo'lmasa configdagi nom). */
final class Labels
{
    public static function delivery(string $key): string
    {
        return self::translate('delivery', $key, (string) (config("shop.delivery_methods.{$key}.name") ?? $key));
    }

    public static function payment(string $key): string
    {
        return self::translate('payment', $key, (string) (config("shop.payment_methods.{$key}.name") ?? $key));
    }

    private static function translate(string $group, string $key, string $fallback): string
    {
        return Lang::has("bot.{$group}.{$key}") ? (string) __("bot.{$group}.{$key}") : $fallback;
    }
}
