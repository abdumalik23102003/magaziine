<?php

namespace App\Support;

use App\Models\User;

/** Botdagi rejim: kuryer yoki mijoz. Faol kuryer bo'lmagan hisobda har doim mijoz rejimi. */
final class BotMode
{
    public const CUSTOMER = 'customer';

    public const COURIER = 'courier';

    /** Saqlangan qiymat to'g'ri bo'lsa o'sha; bo'sh bo'lsa faol kuryer uchun courier, boshqalar uchun customer. */
    public static function for(User $user): string
    {
        if (! $user->isCourier()) {
            return self::CUSTOMER;
        }

        $saved = (string) $user->getAttribute('bot_mode');

        return in_array($saved, [self::CUSTOMER, self::COURIER], true) ? $saved : self::COURIER;
    }

    /** Rejimni saqlaydi. Kuryer bo'lmagan hisob uchun hech narsa yozilmaydi va mijoz rejimi qaytadi. */
    public static function set(User $user, string $mode): string
    {
        if (! $user->isCourier()) {
            return self::CUSTOMER;
        }

        $mode = $mode === self::COURIER ? self::COURIER : self::CUSTOMER;
        $user->forceFill(['bot_mode' => $mode])->save();

        return $mode;
    }
}
