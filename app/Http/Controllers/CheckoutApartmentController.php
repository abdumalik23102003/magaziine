<?php

namespace App\Http\Controllers;

use App\Services\Apartments\ApartmentSelection;
use App\Services\Orders\CheckoutApartment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Checkout sahifasida "Eng yaqin punkt: X, ~2.4 km, ~25 daqiqa" qatori uchun (TZ TG.5). */
class CheckoutApartmentController extends Controller
{
    public function preview(Request $request, CheckoutApartment $geo, ApartmentSelection $selection): JsonResponse
    {
        $data = $request->validate([
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'apartment_id' => ['nullable', 'integer'],
        ]);

        $lat = isset($data['lat'], $data['lng']) ? (float) $data['lat'] : null;
        $lng = $lat !== null ? (float) $data['lng'] : null;
        $chosen = ! empty($data['apartment_id']) ? (int) $data['apartment_id'] : null;

        if ($lat === null && $chosen === null) {
            return response()->json(['ok' => false, 'error' => 'no_location', 'line' => (string) __('geo.checkout.hint_pin')]);
        }

        if ($lat !== null && $lng !== null) {
            $selection->rememberPin($lat, $lng);
        }

        $resolution = $geo->resolve($lat, $lng, null, $chosen)['resolution'];

        if (! $resolution->ok()) {
            return response()->json(['ok' => false, 'error' => $resolution->error, 'line' => $geo->message($resolution)]);
        }

        return response()->json([
            'ok' => true,
            'apartment' => ['id' => $resolution->apartment->id, 'name' => $resolution->apartment->name],
            'km' => $resolution->route?->km(),
            'minutes' => $resolution->route?->minutes(),
            'source' => $resolution->route?->source,
            'line' => $geo->line($resolution),
        ]);
    }
}
