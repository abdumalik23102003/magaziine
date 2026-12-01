<?php

namespace App\Support;

use App\Enums\OrderStatus;

/** Kuryer va uning buyurtmalari uchun umumiy qoidalar (bitta joyda). */
final class CourierState
{
    /** Kuryer qo'lidagi faol buyurtma holatlari. @return list<OrderStatus> */
    public static function activeOrderStatuses(): array
    {
        return [OrderStatus::Assigned, OrderStatus::OnTheWay, OrderStatus::Arrived];
    }

    /** @return list<string> */
    public static function activeOrderValues(): array
    {
        return array_map(fn (OrderStatus $status): string => $status->value, self::activeOrderStatuses());
    }

    /** Kuryer profili faolmi (bloklanmagan). Enum yoki oddiy satr bo'lishi mumkin. */
    public static function isActive(object $courier): bool
    {
        $status = $courier->status;
        $status = $status instanceof \BackedEnum ? $status->value : (string) $status;

        return $status === 'active';
    }
}
