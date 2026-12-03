<?php

namespace App\Support;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;
use Illuminate\Support\Collection;

/** Kuryer ilovasi: "joriy buyurtma" tanlash va unga qolgan masofa. */
final class CourierCurrent
{
    /** Kuryer joylashuvi shu daqiqadan eski bo'lsa masofa ko'rsatilmaydi. */
    private const LOCATION_FRESH_MINUTES = 30;

    private static function rank(Order $order): int
    {
        return match ($order->status) {
            OrderStatus::Arrived => 0,
            OrderStatus::OnTheWay => 1,
            OrderStatus::Assigned => 2,
            default => 3,
        };
    }

    /**
     * Joriy buyurtma: avval yetib kelgan, keyin yo'ldagi, keyin tayinlangan; teng bo'lsa eng eskisi.
     *
     * @param  Collection<int, Order>  $orders
     */
    public static function pick(Collection $orders): ?Order
    {
        return $orders
            ->filter(fn (Order $order): bool => self::rank($order) < 3)
            ->sort(fn (Order $a, Order $b): int => [self::rank($a), $a->id] <=> [self::rank($b), $b->id])
            ->first();
    }

    /** Kuryerdan manzilgacha to'g'ri chiziq (km). Lokatsiya yoki yangi joylashuv yo'q bo'lsa null. */
    public static function distanceKm(Order $order, ?Courier $courier): ?float
    {
        if ($courier === null || ! $order->hasLocation() || $courier->last_lat === null || $courier->last_lng === null) {
            return null;
        }

        if ($courier->location_at === null || $courier->location_at->lt(now()->subMinutes(self::LOCATION_FRESH_MINUTES))) {
            return null;
        }

        $lat1 = deg2rad((float) $courier->last_lat);
        $lng1 = deg2rad((float) $courier->last_lng);
        $lat2 = deg2rad((float) $order->delivery_lat);
        $lng2 = deg2rad((float) $order->delivery_lng);

        $a = sin(($lat2 - $lat1) / 2) ** 2 + cos($lat1) * cos($lat2) * sin(($lng2 - $lng1) / 2) ** 2;

        return 6371.0 * 2 * asin(min(1.0, sqrt($a)));
    }

    public static function distanceText(float $km): string
    {
        return $km < 1
            ? (string) __('ux_courier.meters', ['d' => max(10, (int) (round($km * 100) * 10))])
            : (string) __('ux_courier.km', ['d' => number_format($km, 1, '.', '')]);
    }
}
