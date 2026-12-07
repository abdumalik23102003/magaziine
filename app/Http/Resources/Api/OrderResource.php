<?php

namespace App\Http\Resources\Api;

use App\Models\Order;
use App\Models\OrderItem;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Buyurtma. Mijozga: holat, summa, manzil, kuryer ismi. Xodim tokeniga qo'shimcha: telefon, to'lov va kuryer ID.
 *
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $token = $request->attributes->get('api_token');
        $staff = $token !== null && $token->can('staff');

        return [
            'id' => $this->id,
            'number' => $this->number,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'customer_name' => $this->customer_name,
            'phone' => $this->phone,
            'address' => $this->address,
            'note' => $this->note,
            'delivery_method' => $this->delivery_method,
            'payment_method' => $this->payment_method,
            'payment_status' => $this->payment_status?->value,
            'subtotal' => Money::roundSom($this->subtotal),
            'tax' => Money::roundSom($this->tax),
            'delivery_fee' => Money::roundSom($this->delivery_fee),
            'total' => Money::roundSom($this->total_price),
            'currency' => 'UZS',
            'location' => $this->hasLocation() ? ['lat' => (float) $this->delivery_lat, 'lng' => (float) $this->delivery_lng] : null,
            'apartment_id' => $this->apartment_id,
            'route' => $this->route_distance_m === null ? null : ['distance_m' => (int) $this->route_distance_m, 'duration_s' => (int) $this->route_duration_s, 'source' => $this->route_source],
            'eta_at' => $this->eta_at?->toIso8601String(),
            'courier' => $this->whenLoaded('courier', fn () => $this->courier ? ['name' => $this->courier->user?->name, 'phone' => $this->courier->phone] : null),
            'courier_id' => $this->when($staff, $this->courier_id),
            'cash_due' => $this->when($staff, Money::roundSom($this->cash_due)),
            'collected_amount' => $this->when($staff, $this->collected_amount === null ? null : Money::roundSom($this->collected_amount)),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn (OrderItem $item): array => [
                'id' => $item->id,
                'variant_id' => $item->product_variant_id,
                'name' => $item->product_name,
                'variant' => $item->variant_name,
                'price' => Money::roundSom($item->price),
                'quantity' => (float) $item->quantity,
                'is_unavailable' => (bool) $item->is_unavailable,
            ])->values()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
