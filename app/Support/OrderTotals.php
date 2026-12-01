<?php

namespace App\Support;

/**
 * Buyurtma jami summasi (sentlarda): soliq, yetkazish haqi. Buyurtma berish va tahrirlash bir xil qoidadan foydalanadi:
 * bepul yetkazish chegarasi (shop.free_delivery_from) va usul narxi (shop.delivery_methods).
 */
final class OrderTotals
{
    /**
     * @param  int|null  $fallbackFeeCents  usul noma'lum bo'lsa shu haq saqlanadi
     * @param  int|null  $feeOverrideCents  xodim qo'lda belgilagan haq (qoida o'rniga)
     * @return array{subtotal:int, tax:int, fee:int, total:int}
     */
    public static function for(int $subtotalCents, ?string $deliveryMethod, ?int $fallbackFeeCents = null, ?int $feeOverrideCents = null): array
    {
        $tax = (int) round($subtotalCents * (float) config('shop.tax_rate'));
        $method = $deliveryMethod !== null ? (config('shop.delivery_methods')[$deliveryMethod] ?? null) : null;

        $fee = match (true) {
            $feeOverrideCents !== null => max(0, $feeOverrideCents),
            $method === null => max(0, $fallbackFeeCents ?? 0),
            $subtotalCents >= Money::cents(config('shop.free_delivery_from')) => 0,
            default => Money::cents($method['fee']),
        };

        return ['subtotal' => $subtotalCents, 'tax' => $tax, 'fee' => $fee, 'total' => $subtotalCents + $tax + $fee];
    }
}
