<?php

namespace App\Services\Apartments;

use App\Models\Apartment;
use App\Models\ProductVariant;
use App\Services\Routing\RoutingService;
use App\Support\GeoMath;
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

    /** Hech bo'lmaganda bitta faol, lokatsiyali punkt bormi (yo'q bo'lsa geo tekshiruvlari o'tkazib yuboriladi). */
    public function hasLocated(): bool
    {
        return Apartment::query()->where('is_active', true)->whereNotNull('lat')->whereNotNull('lng')->exists();
    }

    /** Faqat to'g'ri chiziq bo'yicha eng yaqin faol punkt (radius ichida). Katalog uchun: OSRM chaqirilmaydi. */
    public function nearest(float $lat, float $lng): ?Apartment
    {
        return Apartment::query()->where('is_active', true)->whereNotNull('lat')->whereNotNull('lng')->get()
            ->map(function (Apartment $a) use ($lat, $lng) {
                $a->setAttribute('straight_m', GeoMath::haversineM((float) $a->lat, (float) $a->lng, $lat, $lng));

                return $a;
            })
            ->filter(fn (Apartment $a): bool => $a->straight_m <= (float) $a->radius_km * 1000)
            ->sortBy('straight_m')
            ->first();
    }

    /**
     * Mijoz punktni o'zi tanlagan holat: faqat tovar yetishi tekshiriladi (radius tekshirilmaydi).
     * Koordinata bo'lsa yo'l hisoblanadi, bo'lmasa route null.
     *
     * @param  list<array{variant_id: int, quantity: int|float|string}>  $items
     */
    public function forApartment(Apartment $apartment, ?float $lat, ?float $lng, array $items): ApartmentResolution
    {
        $missing = $this->missing($apartment, $this->needs($items));

        if ($missing !== []) {
            return new ApartmentResolution(null, null, 'no_apartment_has_all', $missing);
        }

        $route = null;
        if ($lat !== null && $lng !== null && $apartment->lat !== null && $apartment->lng !== null) {
            $route = $this->routing->route((float) $apartment->lat, (float) $apartment->lng, $lat, $lng);
        }

        return new ApartmentResolution($apartment, $route);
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
