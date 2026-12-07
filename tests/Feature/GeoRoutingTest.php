<?php

namespace Tests\Feature;

use App\Models\Apartment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Apartments\ApartmentResolver;
use App\Services\Routing\HaversineDriver;
use App\Services\Routing\OsrmDriver;
use App\Services\Routing\RouteResult;
use App\Services\Routing\RoutingService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeoRoutingTest extends TestCase
{
    use RefreshDatabase;

    // Chilonzor (mijoz), Yunusobod, Chilonzor punkti
    private const CLIENT = [41.2750, 69.2030];

    private function point(string $name, float $lat, float $lng, float $radius = 15): Apartment
    {
        return Apartment::factory()->create(['name' => $name, 'lat' => $lat, 'lng' => $lng, 'radius_km' => $radius]);
    }

    private function variant(Apartment $apartment, ?float $pivotStock = null, ?ProductVariant $existing = null, float $variantStock = 10): ProductVariant
    {
        $variant = $existing ?? ProductVariant::factory()->create(['product_id' => Product::factory(), 'stock' => $variantStock, 'is_active' => true]);
        $apartment->products()->syncWithoutDetaching([$variant->product_id => ['stock' => $pivotStock]]);

        return $variant;
    }

    public function test_haversine_driver_estimates_distance_and_time(): void
    {
        $r = (new HaversineDriver)->route(41.2995, 69.2401, 41.2750, 69.2030, 'car');

        $this->assertSame('estimate', $r->source);
        $this->assertGreaterThan(3000, $r->distanceM);
        $this->assertLessThan(8000, $r->distanceM);
        $this->assertGreaterThan(0, $r->durationS);
    }

    public function test_osrm_driver_parses_caches_and_falls_back(): void
    {
        config(['routing.osrm_url' => 'http://osrm.test']);
        Cache::flush();
        Http::fake([
            'osrm.test/*' => Http::sequence()
                ->push(['routes' => [['distance' => 2400.4, 'duration' => 1500.2]]])
                ->push('boom', 500),
        ]);

        $driver = app(OsrmDriver::class);
        $a = $driver->route(41.31, 69.28, 41.27, 69.20);
        $driver->route(41.31, 69.28, 41.27, 69.20);

        $this->assertSame([2400, 1500, 'osrm'], [$a->distanceM, $a->durationS, $a->source]);
        Http::assertSentCount(1);

        Cache::flush();
        $fallback = $driver->route(41.32, 69.29, 41.26, 69.19);
        $this->assertSame('estimate', $fallback->source);
    }

    public function test_interface_resolves_driver_by_config(): void
    {
        config(['routing.driver' => 'haversine']);
        $this->assertInstanceOf(HaversineDriver::class, app(RoutingService::class));

        config(['routing.driver' => 'osrm']);
        $this->assertInstanceOf(OsrmDriver::class, app(RoutingService::class));
    }

    public function test_apartment_location_must_be_unique(): void
    {
        $this->point('A', 41.30, 69.20);

        $this->expectException(QueryException::class);
        $this->point('B', 41.30, 69.20);
    }

    public function test_nearest_apartment_with_all_items_is_chosen(): void
    {
        $chilonzor = $this->point('Chilonzor', 41.2800, 69.2000);
        $yunusobod = $this->point('Yunusobod', 41.3650, 69.2900);
        $v = $this->variant($chilonzor);
        $this->variant($yunusobod, null, $v);

        $r = app(ApartmentResolver::class)->forCart(self::CLIENT[0], self::CLIENT[1], [['variant_id' => $v->id, 'quantity' => 2]]);

        $this->assertTrue($r->ok());
        $this->assertSame($chilonzor->id, $r->apartment->id);
        $this->assertGreaterThan(0, $r->route->distanceM);
    }

    public function test_next_apartment_is_used_when_nearest_lacks_an_item(): void
    {
        $near = $this->point('Yaqin', 41.2800, 69.2000);
        $far = $this->point('Uzoq', 41.3200, 69.2500);
        $v = $this->variant($near, 1);          // yaqinda faqat 1 ta qoldiq
        $this->variant($far, 50, $v);

        $r = app(ApartmentResolver::class)->forCart(self::CLIENT[0], self::CLIENT[1], [['variant_id' => $v->id, 'quantity' => 5]]);

        $this->assertSame($far->id, $r->apartment->id);
    }

    public function test_product_missing_in_apartment_counts_as_unavailable(): void
    {
        $a = $this->point('A', 41.2800, 69.2000);
        $other = $this->point('B', 41.3000, 69.2300);
        $v = $this->variant($other);

        $r = app(ApartmentResolver::class)->forCart(self::CLIENT[0], self::CLIENT[1], [['variant_id' => $v->id, 'quantity' => 1]]);

        $this->assertSame($other->id, $r->apartment->id);
        $this->assertNotSame($a->id, $r->apartment->id);
    }

    public function test_no_apartment_has_all_lists_missing_variants(): void
    {
        $a = $this->point('A', 41.2800, 69.2000);
        $b = $this->point('B', 41.3000, 69.2300);
        $v1 = $this->variant($a);
        $v2 = $this->variant($b);

        $r = app(ApartmentResolver::class)->forCart(self::CLIENT[0], self::CLIENT[1], [
            ['variant_id' => $v1->id, 'quantity' => 1],
            ['variant_id' => $v2->id, 'quantity' => 1],
        ]);

        $this->assertFalse($r->ok());
        $this->assertSame('no_apartment_has_all', $r->error);
        $this->assertCount(1, $r->missingVariantIds);
    }

    public function test_radius_and_inactive_and_missing_location_are_respected(): void
    {
        $far = $this->point('Uzoq', 41.4500, 69.5000, 5);
        $v = $this->variant($far);
        $items = [['variant_id' => $v->id, 'quantity' => 1]];
        $resolver = app(ApartmentResolver::class);

        $this->assertSame('out_of_radius', $resolver->forCart(self::CLIENT[0], self::CLIENT[1], $items)->error);
        $this->assertSame('no_location', $resolver->forCart(null, null, $items)->error);

        $far->update(['is_active' => false]);
        $this->assertSame('out_of_radius', $resolver->forCart(self::CLIENT[0], self::CLIENT[1], $items)->error);
    }

    public function test_fake_routing_driver_decides_among_top_candidates(): void
    {
        $a = $this->point('A', 41.2800, 69.2000);
        $b = $this->point('B', 41.2900, 69.2200);
        $v = $this->variant($a);
        $this->variant($b, null, $v);

        // A to'g'ri chiziqda yaqin, lekin yo'l bo'yicha uzoq (ko'prik aylanasi).
        $this->app->instance(RoutingService::class, new class($a->id) implements RoutingService
        {
            public function __construct(private int $slowLat) {}

            public function route(float $fromLat, float $fromLng, float $toLat, float $toLng, ?string $vehicle = null): RouteResult
            {
                return abs($fromLat - 41.2800) < 0.0001 ? new RouteResult(9000, 1800, 'osrm') : new RouteResult(4000, 900, 'osrm');
            }
        });

        $r = app(ApartmentResolver::class)->forCart(self::CLIENT[0], self::CLIENT[1], [['variant_id' => $v->id, 'quantity' => 1]]);

        $this->assertSame($b->id, $r->apartment->id);
        $this->assertSame(4000, $r->route->distanceM);
    }
}
