<?php

namespace Database\Seeders\Demo;

use App\Enums\ApprovalStatus;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Support\Demo\DemoImageFactory;
use App\Support\MediaPaths;
use Database\Seeders\Demo\Concerns\PicksLocale;
use Illuminate\Database\Seeder;

/** Kategoriya daraxti, brendlar, mahsulotlar (variant va rasm bilan). Rasmlar tayyor fotosuratlardan olinadi (yo'q bo'lsa GD bilan chiziladi). */
class DemoCatalogSeeder extends Seeder
{
    use PicksLocale;

    public function run(): void
    {
        $data = require __DIR__.'/data/catalog.php';
        $units = Unit::query()->pluck('id', 'short_name');

        $brands = $this->brands($data['brands']);
        $subcategories = $this->categories($data['categories']);

        foreach ($data['products'] as $i => [$slug, $names, $subSlug, $brandName, $unit, $variants, $state]) {
            $name = $this->pick($names);
            $product = Product::query()->create([
                'name' => $name,
                'slug' => $slug,
                'description' => $this->description($name),
                'category_id' => $subcategories[$subSlug],
                'brand_id' => $brands[$brandName],
                'unit_id' => $units[$unit],
                'is_active' => $state !== 'inactive',
            ]);

            $this->moderate($product, $state);

            foreach ($variants as $n => [$variantName, $price, $discount]) {
                $product->variants()->create([
                    'sku' => sprintf('DEMO-%04d-%d', $i + 1, $n + 1),
                    'name' => $variantName,
                    'price' => $price,
                    'discount_percentage' => $discount,
                    'stock' => $state === 'out' ? 0 : 60,
                    'is_active' => true,
                ]);
            }

            $product->images()->create([
                'path' => DemoImageFactory::store(MediaPaths::PRODUCTS.'/'.$slug.'.jpg', $this->english($names), photo: 'products/'.$slug),
                'sort_order' => 0,
                'is_main' => true,
            ]);
        }
    }

    /**
     * @param  array<string, array{0: list<string>, 1: bool, 2: bool}>  $rows
     * @return array<string, int>
     */
    private function brands(array $rows): array
    {
        $ids = [];
        $order = 0;

        foreach ($rows as $name => [$tagline, $featured]) {
            $slug = str($name)->slug()->toString();
            $order++;
            $ids[$name] = Brand::query()->create([
                'name' => $name,
                'slug' => $slug,
                'tagline' => $this->pick($tagline),
                'description' => $this->pick(["{$name} ishlab chiqaruvchilar bilan to'g'ridan-to'g'ri ishlaydi: mahsulot yangi va narxi adolatli.", "{$name} работает напрямую с производителями: продукты свежие, цены честные.", "{$name} works directly with growers and makers so every product arrives fresh and fairly priced."]),
                'website' => 'https://example.com/'.$slug,
                'logo_path' => DemoImageFactory::store(MediaPaths::BRAND_LOGOS.'/'.$slug.'.jpg', $name, 300, 300, 'brands/logos/'.$slug),
                'cover_path' => DemoImageFactory::store(MediaPaths::BRAND_COVERS.'/'.$slug.'.jpg', $name, 900, 400, 'brands/covers/'.$slug),
                'is_featured' => $featured,
                'is_active' => true,
                'sort_order' => $order,
            ])->id;
        }

        return $ids;
    }

    /**
     * @param  array<string, array{0: list<string>, 1: string, 2: array<string, list<string>>}>  $rows
     * @return array<string, int> kichik kategoriya slugi => id
     */
    private function categories(array $rows): array
    {
        $subs = [];

        foreach ($rows as $slug => [$names, $icon, $children]) {
            $root = Category::query()->create(['name' => $this->pick($names), 'slug' => $slug, 'icon' => $icon]);

            foreach ($children as $childSlug => $childNames) {
                $subs[$childSlug] = Category::query()->create([
                    'parent_id' => $root->id,
                    'name' => $this->pick($childNames),
                    'slug' => $childSlug,
                ])->id;
            }
        }

        return $subs;
    }

    private function description(string $name): string
    {
        return $this->pick(["{$name}: yangi, ehtiyotkorlik bilan tanlangan va manbadan to'g'ridan-to'g'ri yetkazilgan.", "{$name}: свежий, тщательно отобранный продукт с доставкой напрямую от производителя.", "{$name}: fresh, carefully selected and delivered straight from the source."]);
    }

    private function moderate(Product $product, ?string $state): void
    {
        if ($state === 'pending') {
            $product->forceFill(['approval_status' => ApprovalStatus::Pending])->save();
        }

        if ($state === 'rejected') {
            $product->forceFill(['approval_status' => ApprovalStatus::Rejected, 'rejection_reason' => $this->pick(['Iltimos, tarkib va rasmni aniqlashtiring.', 'Уточните состав и добавьте фото.', 'Please clarify the ingredients and add a photo.'])])->save();
        }
    }
}
