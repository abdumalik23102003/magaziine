#!/usr/bin/env bash
# FAZA G, 1-qism: TG.1 RoutingService (OSRM + Haversine), TG.2 noyob lokatsiya, TG.3 ApartmentResolver, TG.8 testlar.
set -euo pipefail
cd "$(dirname "$0")"
[ -f artisan ] || { echo "artisan topilmadi: skriptni loyiha ildizida ishga tushiring"; exit 1; }

B="storage/app/script-backups/$(date +%Y%m%d-%H%M%S)-g1"
mkdir -p "$B"
backup() { [ -f "$1" ] && { mkdir -p "$B/$(dirname "$1")"; cp "$1" "$B/$1"; } || true; }
put() { mkdir -p "$(dirname "$1")"; backup "$1"; cat > "$1"; echo "  yozildi: $1"; }

# ------------------------------------------------------------ config
put config/routing.php <<'EOF'
<?php

return [

    /* osrm | haversine. OSRM ishlamasa avtomatik to'g'ri chiziq hisobiga o'tadi (source = estimate). */
    'driver' => env('ROUTING_DRIVER', 'haversine'),

    /* Sinov uchun jamoat serveri; productionda o'z serveringiz. */
    'osrm_url' => env('OSRM_URL', 'https://router.project-osrm.org'),
    'timeout' => (int) env('OSRM_TIMEOUT', 2),
    'cache_minutes' => (int) env('ROUTING_CACHE_MINUTES', 10),

    /* To'g'ri chiziq zaxirasi: o'rtacha tezlik (km/soat) va yo'l egriligi koeffitsiyenti. */
    'speeds_kmh' => ['none' => 5, 'bike' => 15, 'moto' => 30, 'car' => 25],
    'default_vehicle' => env('ROUTING_VEHICLE', 'car'),
    'detour_factor' => (float) env('ROUTING_DETOUR', 1.3),

    /* Eng yaqin punkt: Haversine bilan nechtasi OSRM ga yuboriladi. */
    'candidates' => 3,

];
EOF

# ------------------------------------------------------------ yordamchi: masofa
put app/Support/GeoMath.php <<'EOF'
<?php

namespace App\Support;

final class GeoMath
{
    /** Ikki nuqta orasidagi to'g'ri chiziq masofasi, metr. */
    public static function haversineM(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $p1 = deg2rad($lat1);
        $p2 = deg2rad($lat2);
        $a = sin(($p2 - $p1) / 2) ** 2 + cos($p1) * cos($p2) * sin(deg2rad($lng2 - $lng1) / 2) ** 2;

        return 6371000.0 * 2 * asin(min(1.0, sqrt($a)));
    }
}
EOF

# ------------------------------------------------------------ TG.1 routing
put app/Services/Routing/RouteResult.php <<'EOF'
<?php

namespace App\Services\Routing;

/** Yo'l natijasi: masofa (m), vaqt (soniya), manba (osrm | estimate). */
final class RouteResult
{
    public function __construct(
        public readonly int $distanceM,
        public readonly int $durationS,
        public readonly string $source,
    ) {}

    public function km(): float
    {
        return round($this->distanceM / 1000, 1);
    }

    public function minutes(): int
    {
        return max(1, (int) ceil($this->durationS / 60));
    }
}
EOF

put app/Services/Routing/RoutingService.php <<'EOF'
<?php

namespace App\Services\Routing;

/** Ikki nuqta orasidagi yo'l masofasi va vaqti. $vehicle: none | bike | moto | car (config/routing.php). */
interface RoutingService
{
    public function route(float $fromLat, float $fromLng, float $toLat, float $toLng, ?string $vehicle = null): RouteResult;
}
EOF

put app/Services/Routing/HaversineDriver.php <<'EOF'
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
EOF

put app/Services/Routing/OsrmDriver.php <<'EOF'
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
EOF

put app/Providers/GeoServiceProvider.php <<'EOF'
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
EOF
if ! grep -q "GeoServiceProvider" bootstrap/providers.php; then
  backup bootstrap/providers.php
  perl -0pi -e 's/(use App\\Providers\\Filament\\AdminPanelProvider;)/use App\\Providers\\GeoServiceProvider;\n$1/; s/(    AppServiceProvider::class,\n)/$1    GeoServiceProvider::class,\n/' bootstrap/providers.php
  grep -q "GeoServiceProvider::class" bootstrap/providers.php || { echo "XATO: provider ro'yxatga qo'shilmadi"; exit 1; }
fi

# ------------------------------------------------------------ TG.2 noyob lokatsiya
put database/migrations/2026_12_22_100000_unique_apartment_location.php <<'EOF'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /* Bir joyda ikki punkt bo'lmaydi. NULL lokatsiyalar (hali pin qo'yilmagan) bir-biriga to'sqinlik qilmaydi. */
    public function up(): void
    {
        Schema::table('apartments', function (Blueprint $table) {
            $table->unique(['lat', 'lng'], 'apartments_location_unique');
        });
    }

    public function down(): void
    {
        Schema::table('apartments', function (Blueprint $table) {
            $table->dropUnique('apartments_location_unique');
        });
    }
};
EOF

# Filament formasi: lat/lng majburiy + juftlik noyob
r=app/Filament/Resources/Apartments/ApartmentResource.php
if [ -f "$r" ] && ! grep -q "Rule::unique('apartments', 'lng')" "$r" && ! grep -q "apartment_location" "$r"; then
  backup "$r"
  perl -0pi -e 's/TextInput::make\(\x27lat\x27\)->label\(\x27Kenglik \(lat\)\x27\)->numeric\(\)/TextInput::make(\x27lat\x27)->label(\x27Kenglik (lat)\x27)->required()->numeric()/; s/TextInput::make\(\x27lng\x27\)->label\(\x27Uzunlik \(lng\)\x27\)->numeric\(\)/TextInput::make(\x27lng\x27)->label(\x27Uzunlik (lng)\x27)->required()->numeric()\n                ->rules([fn (\\Filament\\Schemas\\Components\\Utilities\\Get \$get, ?Apartment \$record) => function (string \$attribute, \$value, \\Closure \$fail) use (\$get, \$record) { \/* apartment_location: bir joyda ikki punkt bo\x27lmaydi *\/\n                    \$exists = Apartment::query()->where("lat", \$get("lat"))->where("lng", \$value)->when(\$record, fn (\$q) => \$q->whereKeyNot(\$record->id))->exists();\n                    if (\$exists) { \$fail("Bu lokatsiyada boshqa punkt bor."); }\n                }])/' "$r"
  grep -q "apartment_location" "$r" || echo "OGOHLANTIRISH: ApartmentResource da lat/lng qatorlari topilmadi; majburiylikni qo'lda qo'shing (DB unique baribir himoya qiladi)."
fi

# ------------------------------------------------------------ TG.3 resolver
put app/Services/ApartmentResolution.php <<'EOF'
<?php

namespace App\Services;

use App\Models\Apartment;
use App\Services\Routing\RouteResult;

/** ApartmentResolver natijasi: punkt + yo'l, yoki xato sababi (no_location | no_apartment | out_of_radius | no_apartment_has_all). */
final class ApartmentResolution
{
    /** @param  list<int>  $missingVariantIds */
    public function __construct(
        public readonly ?Apartment $apartment,
        public readonly ?RouteResult $route,
        public readonly ?string $error = null,
        public readonly array $missingVariantIds = [],
    ) {}

    public function ok(): bool
    {
        return $this->apartment !== null && $this->error === null;
    }
}
EOF

put app/Services/ApartmentResolver.php <<'EOF'
<?php

namespace App\Services;

use App\Models\Apartment;
use App\Models\ProductVariant;
use App\Services\Routing\RoutingService;
use App\Support\GeoMath;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Mijoz lokatsiyasi va savat bo'yicha eng yaqin punkt (TZ TG.3).
 * Qoida: faol, lokatsiyali, radius ichidagi, savatdagi HAMMA tovari qoldig'i yetadigan punktlar -> Haversine bilan top-N -> yo'l (OSRM) bo'yicha eng yaqini.
 * Qoldiq: apartment_product qatori bo'lishi shart (tovar nuqtada yo'q = mavjud emas); pivot.stock null bo'lsa umumiy (variant) qoldig'i.
 */
class ApartmentResolver
{
    public function __construct(private RoutingService $routing) {}

    /**
     * @param  list<array{variant_id: int, quantity: int|float|string}>  $items
     */
    public function forCart(?float $lat, ?float $lng, array $items): ApartmentResolution
    {
        if ($lat === null || $lng === null) {
            return new ApartmentResolution(null, null, 'no_location');
        }

        $needs = $this->needs($items);

        $inRadius = Apartment::query()->where('is_active', true)->whereNotNull('lat')->whereNotNull('lng')->get()
            ->map(function (Apartment $a) use ($lat, $lng) {
                $a->setAttribute('straight_m', GeoMath::haversineM((float) $a->lat, (float) $a->lng, $lat, $lng));

                return $a;
            })
            ->filter(fn (Apartment $a): bool => $a->straight_m <= (float) $a->radius_km * 1000)
            ->sortBy('straight_m')
            ->values();

        if ($inRadius->isEmpty()) {
            return new ApartmentResolution(null, null, Apartment::query()->where('is_active', true)->exists() ? 'out_of_radius' : 'no_apartment');
        }

        $missingBy = [];
        $full = $inRadius->filter(function (Apartment $a) use ($needs, &$missingBy): bool {
            $missing = $this->missing($a, $needs);
            $missingBy[$a->id] = $missing;

            return $missing === [];
        })->values();

        if ($full->isEmpty()) {
            // Eng kam tovari yetmaydigan (teng bo'lsa eng yaqin) punkt bo'yicha ro'yxat.
            $best = $inRadius->sortBy(fn (Apartment $a) => [count($missingBy[$a->id]), $a->straight_m])->first();

            return new ApartmentResolution(null, null, 'no_apartment_has_all', $missingBy[$best->id]);
        }

        $top = $full->take(max(1, (int) config('routing.candidates', 3)));

        $best = null;
        $bestRoute = null;
        foreach ($top as $apartment) {
            $route = $this->routing->route((float) $apartment->lat, (float) $apartment->lng, $lat, $lng);
            if ($bestRoute === null || $route->distanceM < $bestRoute->distanceM) {
                $best = $apartment;
                $bestRoute = $route;
            }
        }

        return new ApartmentResolution($best, $bestRoute);
    }

    /** variant_id => jami miqdor. @param list<array{variant_id: int, quantity: int|float|string}> $items @return array<int, float> */
    private function needs(array $items): array
    {
        $needs = [];
        foreach ($items as $item) {
            $id = (int) $item['variant_id'];
            $needs[$id] = ($needs[$id] ?? 0.0) + (float) $item['quantity'];
        }

        return $needs;
    }

    /** Punktda yetmaydigan variantlar. @param array<int, float> $needs @return list<int> */
    private function missing(Apartment $apartment, array $needs): array
    {
        if ($needs === []) {
            return [];
        }

        $variants = ProductVariant::query()->whereIn('id', array_keys($needs))->get(['id', 'product_id', 'stock', 'is_active'])->keyBy('id');
        $pivots = DB::table('apartment_product')->where('apartment_id', $apartment->id)
            ->whereIn('product_id', $variants->pluck('product_id')->unique())->get()->keyBy('product_id');

        $missing = [];
        foreach ($needs as $variantId => $qty) {
            $variant = $variants->get($variantId);
            $pivot = $variant ? $pivots->get($variant->product_id) : null;

            if ($variant === null || ! $variant->is_active || $pivot === null) {
                $missing[] = $variantId;

                continue;
            }

            $stock = $pivot->stock !== null ? (float) $pivot->stock : (float) $variant->stock;
            if ($stock < $qty) {
                $missing[] = $variantId;
            }
        }

        return $missing;
    }
}
EOF

# ------------------------------------------------------------ TG.8 testlar
put tests/Feature/GeoRoutingTest.php <<'EOF'
<?php

namespace Tests\Feature;

use App\Models\Apartment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\ApartmentResolver;
use App\Services\Routing\HaversineDriver;
use App\Services\Routing\OsrmDriver;
use App\Services\Routing\RouteResult;
use App\Services\Routing\RoutingService;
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
        Http::fake(['osrm.test/*' => Http::response(['routes' => [['distance' => 2400.4, 'duration' => 1500.2]]])]);

        $driver = app(OsrmDriver::class);
        $a = $driver->route(41.31, 69.28, 41.27, 69.20);
        $driver->route(41.31, 69.28, 41.27, 69.20);

        $this->assertSame([2400, 1500, 'osrm'], [$a->distanceM, $a->durationS, $a->source]);
        Http::assertSentCount(1);

        Cache::flush();
        Http::fake(['osrm.test/*' => Http::response('boom', 500)]);
        $this->assertSame('estimate', $driver->route(41.31, 69.28, 41.27, 69.20)->source);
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

        $this->expectException(\Illuminate\Database\QueryException::class);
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
EOF

# ------------------------------------------------------------ progress
if ! grep -q "FAZA G, 1-qism" docs/progress.md; then
  backup docs/progress.md
  cat >> docs/progress.md <<'EOF'

## FAZA G, 1-qism (geo yadro) — bajarildi, testlarni ishga tushirish kerak
- TG.1 RoutingService + OsrmDriver (kesh, timeout, xatoda zaxira) + HaversineDriver, config/routing.php (.env: ROUTING_DRIVER=osrm, OSRM_URL), GeoServiceProvider.
- TG.2 lat/lng majburiy (Filament) + DB unique(lat,lng). ESLATMA: "Asosiy apartment" lokatsiyasini admin panelda kiritishi shart (hozir bo'sh: resolver uni o'tkazib yuboradi).
- TG.3 ApartmentResolver::forCart(lat, lng, items[variant_id, quantity]) -> ApartmentResolution (apartment, route, error, missingVariantIds).
- TG.8 tests/Feature/GeoRoutingTest.php.
- Qoldi G: TG.4 katalog filtri (punkt tanlash), TG.5 checkout ko'rsatish + orders.route_distance_m/route_duration_s, TG.6 EtaService, TG.7 geokodlash/qo'lda tanlash. Keyin F4 (T4.3-T4.7: qoldiq kamayishi apartment_product bo'yicha, kuryer ochiq ro'yxati, filtrlar, vaqt zonasi, QA/seeder).
EOF
fi

echo
echo "Tayyor. Endi:"
echo "  ./vendor/bin/sail artisan migrate"
echo "  ./vendor/bin/sail artisan test --filter=GeoRoutingTest"
echo "Zaxira: $B"
