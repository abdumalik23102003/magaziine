<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\Api\OrderResource;
use App\Services\Orders\CartService;
use App\Services\Orders\CheckoutApartment;
use App\Services\Orders\CheckoutPlacement;
use App\Support\CheckoutRules;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Buyurtma berish: variantlar, punkt aniqlash (preview) va buyurtma yaratish. */
class CheckoutController extends ApiController
{
    public function options(CartService $cart): JsonResponse
    {
        $subtotal = $cart->summary()['subtotal_cents'];
        $free = $subtotal >= Money::cents(config('shop.free_delivery_from'));

        return $this->respond([
            'delivery_methods' => collect(config('shop.delivery_methods'))->map(fn (array $method, string $key): array => [
                'key' => $key,
                'name' => $method['name'],
                'fee' => $free ? 0 : Money::roundSom($method['fee']),
            ])->values(),
            'payment_methods' => collect(config('shop.payment_methods'))->map(fn (array $method, string $key): array => ['key' => $key, 'name' => $method['name']])->values(),
            'free_delivery_from' => Money::roundSom(config('shop.free_delivery_from')),
            'currency' => 'UZS',
        ]);
    }

    public function preview(Request $request, CheckoutApartment $geo): JsonResponse
    {
        $data = $request->validate([
            'delivery_lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:delivery_lng'],
            'delivery_lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:delivery_lat'],
            'address' => ['nullable', 'string', 'max:255'],
            'apartment_id' => ['nullable', 'integer', 'exists:apartments,id'],
        ]);

        $found = $geo->resolve(
            isset($data['delivery_lat']) ? (float) $data['delivery_lat'] : null,
            isset($data['delivery_lng']) ? (float) $data['delivery_lng'] : null,
            $data['address'] ?? null,
            ! empty($data['apartment_id']) ? (int) $data['apartment_id'] : null,
        );
        $resolution = $found['resolution'];

        return $this->respond([
            'ok' => $resolution->ok(),
            'apartment_id' => $resolution->apartment?->id,
            'apartment' => $resolution->apartment?->name,
            'distance_m' => $resolution->route?->distanceM,
            'duration_s' => $resolution->route?->durationS,
            'message' => $geo->line($resolution),
            'error' => $resolution->error,
        ]);
    }

    public function place(Request $request, CheckoutPlacement $placement): JsonResponse
    {
        $data = $request->validate(CheckoutRules::rules($request), CheckoutRules::messages());

        $order = $placement->place($request->user(), $data)->load('items');

        return $this->respond((new OrderResource($order))->resolve($request), 201);
    }
}
