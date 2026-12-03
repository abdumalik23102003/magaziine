<?php

namespace App\Services\Routing;

/** Ikki nuqta orasidagi yo'l masofasi va vaqti. $vehicle: none | bike | moto | car (config/routing.php). */
interface RoutingService
{
    public function route(float $fromLat, float $fromLng, float $toLat, float $toLng, ?string $vehicle = null): RouteResult;
}
