<?php

namespace App\Services\Routing;

use App\Support\GeoMath;

/** Zaxira: to'g'ri chiziq x egrilik koeffitsiyenti, o'rtacha tezlik bo'yicha vaqt. */
class HaversineDriver implements RoutingService
{
    public function route(float $fromLat, float $fromLng, float $toLat, float $toLng, ?string $vehicle = null): RouteResult
    {
        $meters = GeoMath::haversineM($fromLat, $fromLng, $toLat, $toLng) * max(1.0, (float) config('routing.detour_factor', 1.3));
        $vehicle ??= (string) config('routing.default_vehicle', 'car');
        $kmh = (float) (config('routing.speeds_kmh')[$vehicle] ?? config('routing.speeds_kmh.car', 25));

        return new RouteResult((int) round($meters), (int) round($meters / 1000 / max(1.0, $kmh) * 3600), 'estimate');
    }
}
