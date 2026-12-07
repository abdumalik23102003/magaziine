<?php

namespace Database\Seeders\Demo;

use App\Models\Apartment;
use App\Models\Product;
use Illuminate\Database\Seeder;

/** Demo punktlar va ularning mahsulot qoldig'i/narxi. Asosiy punktda hammasi umumiy qoldiq bilan bor. */
class DemoApartmentSeeder extends Seeder
{
    public function run(): void
    {
        $people = require __DIR__.'/data/people.php';

        foreach ($people['apartments'] as $slug => [$name, $address, $lat, $lng, $radius, $timezone, $active]) {
            Apartment::query()->create([
                'name' => $name, 'slug' => $slug, 'address' => $address, 'lat' => $lat, 'lng' => $lng,
                'radius_km' => $radius, 'timezone' => $timezone, 'is_active' => $active,
                'phone' => '+99871200'.str_pad((string) (Apartment::query()->count() + 10), 4, '0', STR_PAD_LEFT),
            ]);
        }

        $catalog = collect((require __DIR__.'/data/catalog.php')['products'])->keyBy(0);
        $products = Product::query()->get();

        foreach ($products as $product) {
            $state = $catalog[$product->slug][6] ?? null;
            $position = $products->search(fn (Product $p): bool => $p->is($product));

            $this->attach(Apartment::main(), $product, null, null);

            $this->attach(Apartment::query()->where('slug', 'chilonzor')->first(), $product, null, null);

            // Yunusobod: alohida qoldiq, har uchinchi tovar +5% narx.
            $stock = $state === 'out' ? 0 : mt_rand(10, 80);
            $price = $position % 3 === 0 ? $this->markup($product, 5) : null;
            $this->attach(Apartment::query()->where('slug', 'yunusobod')->first(), $product, $stock, $price);

            // Sergeli: assortimentning taxminan 60% i; "solo" tovar faqat Yunusoboda.
            if ($state !== 'solo' && $position % 5 < 3) {
                $this->attach(Apartment::query()->where('slug', 'sergeli')->first(), $product, $state === 'out' ? 0 : mt_rand(5, 40), null);
            }
        }

        // "solo" tovar Chilonzorda bo'lmasin.
        $solo = $products->firstWhere('slug', 'smoked-salmon');
        $solo?->apartments()->detach(Apartment::query()->whereIn('slug', ['chilonzor', 'sergeli'])->pluck('id')->all());
        $solo?->apartments()->detach(Apartment::main()->id);
    }

    private function attach(?Apartment $apartment, Product $product, ?int $stock, ?int $price): void
    {
        $apartment?->products()->syncWithoutDetaching([$product->id => ['stock' => $stock, 'price' => $price]]);
    }

    private function markup(Product $product, int $percent): ?int
    {
        $base = $product->variants()->orderBy('id')->value('price');

        return $base === null ? null : (int) round((float) $base * (100 + $percent) / 100 / 100) * 100;
    }
}
