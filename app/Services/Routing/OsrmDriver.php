<?php

namespace App\Services\Routing;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** OSRM (yo'l bo'yicha). Xato/timeout bo'lsa HaversineDriver ga o'tadi; natija keshlanadi. */
class OsrmDriver implements RoutingService
{
    public function __construct(private HaversineDriver $fallback) {}

    public function route(float $fromLat, float $fromLng, float $toLat, float $toLng, ?string $vehicle = null): RouteResult
    {
        $key = sprintf('route:%s:%.5f,%.5f:%.5f,%.5f', $vehicle ?? 'default', $fromLat, $fromLng, $toLat, $toLng);
        $cached = Cache::get($key);
        if (is_array($cached)) {
            return new RouteResult($cached[0], $cached[1], $cached[2]);
        }

        $result = $this->fetch($fromLat, $fromLng, $toLat, $toLng);
        if ($result === null) {
            // Xato natija keshlanmaydi: keyingi so'rov OSRM ni qayta sinaydi.
            return $this->fallback->route($fromLat, $fromLng, $toLat, $toLng, $vehicle);
        }

        Cache::put($key, [$result->distanceM, $result->durationS, $result->source], now()->addMinutes((int) config('routing.cache_minutes', 10)));

        return $result;
    }

    private function fetch(float $fromLat, float $fromLng, float $toLat, float $toLng): ?RouteResult
    {
        $url = rtrim((string) config('routing.osrm_url'), '/')."/route/v1/driving/{$fromLng},{$fromLat};{$toLng},{$toLat}";

        try {
            $response = Http::timeout((int) config('routing.timeout', 2))->get($url, ['overview' => 'false']);
            $route = $response->json('routes.0');

            if (! $response->ok() || ! is_array($route) || ! isset($route['distance'], $route['duration'])) {
                return null;
            }

            return new RouteResult((int) round((float) $route['distance']), (int) round((float) $route['duration']), 'osrm');
        } catch (\Throwable $e) {
            Log::info('OSRM ishlamadi, zaxira hisob: '.$e->getMessage());

            return null;
        }
    }
}
