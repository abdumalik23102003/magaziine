<?php

namespace App\Services\Orders;

use App\Services\Apartments\ApartmentSelection;
use App\Models\Order;
use App\Models\User;
use App\Support\DeliveryAddress;
use Illuminate\Validation\ValidationException;

/**
 * Tekshirilgan checkout ma'lumotidan buyurtma yaratadi: eng yaqin punktni aniqlaydi (ROUTING_ENFORCE bo'lsa rad etadi)
 * va OrderService::place ga topshiradi. Sayt va API bir xil yo'ldan o'tadi.
 */
class CheckoutPlacement
{
    public function __construct(private OrderService $orders, private CheckoutApartment $geo, private ApartmentSelection $selection) {}

    /**
     * @param  array<string, mixed>  $data  CheckoutRules bo'yicha tekshirilgan maydonlar
     *
     * @throws ValidationException
     */
    public function place(User $user, array $data): Order
    {
        $hasPin = isset($data['delivery_lat'], $data['delivery_lng']);

        $found = $this->geo->resolve(
            $hasPin ? (float) $data['delivery_lat'] : null,
            $hasPin ? (float) $data['delivery_lng'] : null,
            trim(($data['address'] ?? '').' '.($data['city'] ?? '')),
            ! empty($data['apartment_id']) ? (int) $data['apartment_id'] : null,
        );
        $resolution = $found['resolution'];

        if (! $resolution->ok() && config('routing.enforce')
            && in_array($resolution->error, ['out_of_radius', 'no_apartment_has_all', 'no_location'], true)) {
            throw ValidationException::withMessages([
                $resolution->error === 'no_apartment_has_all' ? 'cart' : 'apartment_id' => $this->geo->message($resolution),
            ]);
        }

        if ($hasPin) {
            $this->selection->rememberPin((float) $data['delivery_lat'], (float) $data['delivery_lng']);
        }

        return $this->orders->place($user, [
            'apartment' => $resolution,
            'name' => $data['name'],
            'phone' => $data['phone'],
            'address' => DeliveryAddress::format($data),
            'delivery_method' => $data['delivery_method'],
            'payment_method' => $data['payment_method'],
            'note' => $data['note'] ?? null,
            'delivery' => [
                // Koordinatalar serverda tekshirilgan va 7 xonagacha yaxlitlangan; buyurtma shu foydalanuvchiniki.
                'delivery_lat' => $hasPin ? round((float) $data['delivery_lat'], 7) : null,
                'delivery_lng' => $hasPin ? round((float) $data['delivery_lng'], 7) : null,
                'delivery_country' => $data['country'] ?? null,
                'delivery_country_code' => isset($data['country_code']) ? strtoupper($data['country_code']) : null,
                'delivery_region' => $data['region'] ?? null,
                'delivery_city' => $data['city'],
                'delivery_district' => $data['district'] ?? null,
                'delivery_street' => $data['address'],
                'delivery_house_number' => $data['house_number'] ?? null,
                'delivery_postcode' => $data['postcode'] ?? null,
                'delivery_apartment' => $data['apartment'] ?? null,
                'delivery_entrance' => $data['entrance'] ?? null,
                'delivery_floor' => $data['floor'] ?? null,
            ],
        ]);
    }
}
