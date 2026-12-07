<?php

namespace App\Services\Orders;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Apartments\ApartmentResolution;
use App\Support\Money;
use App\Support\OrderTotals;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function __construct(private CartService $cart) {}

    /**
     * Savatdan buyurtma yaratadi. Hammasi bitta tranzaksiyada: narxlar serverdan olinadi,
     * ombor qoldig'i shartli UPDATE bilan kamayadi (bir vaqtda ikki kishi oxirgi donani ololmaydi).
     *
     * @param  array{name:string, phone:string, address:string, delivery_method:string, payment_method:string, note?:?string, delivery?:array<string, mixed>}  $data
     */
    public function place(User $user, array $data): Order
    {
        return DB::transaction(function () use ($user, $data): Order {
            $summary = $this->cart->summary();

            if ($summary['items'] === []) {
                throw ValidationException::withMessages(['cart' => __('Your cart is empty.')]);
            }

            $subtotal = $summary['subtotal_cents'];
            $resolution = ($data['apartment'] ?? null) instanceof ApartmentResolution ? $data['apartment'] : null;
            $apartmentId = $resolution?->ok() ? $resolution->apartment->id : null;
            ['tax' => $tax, 'fee' => $fee] = OrderTotals::for($subtotal, $data['delivery_method']);

            $order = Order::query()->create([
                'user_id' => $user->id,
                'customer_name' => $data['name'],
                'status' => OrderStatus::Pending,
                'subtotal' => Money::format($subtotal),
                'tax' => Money::format($tax),
                'delivery_fee' => Money::format($fee),
                'total_price' => Money::format($subtotal + $tax + $fee),
                // Hozircha ikkala to'lov usulida pulni kuryer yig'adi; online to'lov qo'shilganda bu 0 bo'ladi.
                'cash_due' => Money::format($subtotal + $tax + $fee),
                'payment_status' => PaymentStatus::Unpaid,
                'delivery_method' => $data['delivery_method'],
                'payment_method' => $data['payment_method'],
                'phone' => $data['phone'],
                'address' => $data['address'],
                'note' => $data['note'] ?? null,
            ] + Arr::only($data['delivery'] ?? [], Order::DELIVERY_FIELDS) + $this->apartmentFields($resolution));

            foreach ($summary['items'] as $line) {
                $updated = ProductVariant::query()
                    ->whereKey($line['id'])
                    ->where('stock', '>=', $line['qty'])
                    ->decrement('stock', $line['qty']);

                if ($updated === 0) {
                    throw ValidationException::withMessages([
                        'cart' => "Sorry, \"{$line['name']}\" just ran out of stock. Please review your cart.",
                    ]);
                }

                $this->takeApartmentStock($apartmentId, (int) $line['id'], $line['qty'], (string) $line['name']);

                $order->items()->create([
                    'product_variant_id' => $line['id'],
                    'product_name' => $line['name'],
                    'variant_name' => $line['variant'],
                    'price' => $line['price'],
                    'quantity' => $line['qty'],
                ]);
            }

            $this->cart->clear();

            return $order;
        });
    }

    /**
     * Aniqlangan punkt va yo'l ma'lumoti (TZ TG.5). Punkt aniqlanmagan bo'lsa bo'sh: apartment_id odatdagi (joriy/Asosiy) bo'ladi.
     *
     * @return array<string, mixed>
     */
    private function apartmentFields(?ApartmentResolution $resolution): array
    {
        if ($resolution === null || ! $resolution->ok()) {
            return [];
        }

        return [
            'apartment_id' => $resolution->apartment->id,
            'route_distance_m' => $resolution->route?->distanceM,
            'route_duration_s' => $resolution->route?->durationS,
            'route_source' => $resolution->route?->source,
        ];
    }

    /** Punktdagi qoldiqni (apartment_product.stock, null bo'lmasa) kamaytiradi; yetmasa buyurtma bekor bo'ladi. */
    private function takeApartmentStock(?int $apartmentId, int $variantId, int|float|string $qty, string $name): void
    {
        if ($apartmentId === null) {
            return;
        }

        $productId = ProductVariant::query()->whereKey($variantId)->value('product_id');

        if (! $productId) {
            return;
        }

        $row = DB::table('apartment_product')->where('apartment_id', $apartmentId)->where('product_id', $productId);
        $pivot = (clone $row)->lockForUpdate()->first();

        if ($pivot === null || $pivot->stock === null) {
            return;
        }

        if ((clone $row)->where('stock', '>=', $qty)->decrement('stock', $qty) === 0) {
            throw ValidationException::withMessages([
                'cart' => "Sorry, \"{$name}\" just ran out of stock at this point. Please review your cart.",
            ]);
        }
    }

    /** Eski buyurtmadagi mahsulotlarni yana savatga qo'shadi; qo'shilgan qatorlar soni qaytadi. */
    public function reorder(Order $order): int
    {
        $added = 0;

        foreach ($order->items()->get() as $item) {
            if (! $item->product_variant_id) {
                continue;
            }

            try {
                $this->cart->add($item->product_variant_id, max(1, (int) $item->quantity));
                $added++;
            } catch (ValidationException) {
                // mahsulot tugagan yoki o'chirilgan: o'tkazib yuboramiz
            }
        }

        return $added;
    }

    /**
     * Mijoz hali kuryer olmagan buyurtmaning telefoni, manzili yoki izohini o'zgartiradi
     * (sayt, Mini App va bot uchun bitta joy). Hamma qoidalar OrderEditor::updateDetails() da.
     *
     * @param  array<string, mixed>  $input  phone, city, address, note (faqat berilganlari o'zgaradi)
     */
    public function updateDelivery(Order $order, array $input): Order
    {
        // Egasini chaqiruvchi (controller yoki bot) allaqachon tekshirgan: tahrirlovchi buyurtma egasi.
        return app(OrderEditor::class)->updateDetails($order, Arr::only($input, ['phone', 'city', 'address', 'note']), $order->user);
    }
}
