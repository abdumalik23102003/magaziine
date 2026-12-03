<?php

namespace App\Providers;

use App\Services\Routing\HaversineDriver;
use App\Services\Routing\OsrmDriver;
use App\Services\Routing\RoutingService;
use Illuminate\Support\ServiceProvider;

class GeoServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(RoutingService::class, fn ($app) => config('routing.driver') === 'osrm'
            ? $app->make(OsrmDriver::class)
            : $app->make(HaversineDriver::class));
    }
}
