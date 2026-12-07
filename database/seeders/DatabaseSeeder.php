<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::factory()->create([
            'name' => 'Admin',
            'email' => 'admin@magaziine.test',
            'password' => 'password',
            'role' => UserRole::Admin,
        ]);

        foreach (['moderator', 'operator', 'partner'] as $state) {
            User::factory()->{$state}()->create([
                'name' => ucfirst($state),
                'email' => "{$state}@magaziine.test",
                'password' => 'password',
            ]);
        }

        $units = [
            'kg' => Unit::create(['name' => 'Kilogram', 'short_name' => 'kg']),
            'pcs' => Unit::create(['name' => 'Piece', 'short_name' => 'pcs']),
            'l' => Unit::create(['name' => 'Litre', 'short_name' => 'l']),
        ];

        // [nom, tagline, logo, cover, featured] (rasmlar public/foodmart/images ichida)
        $brandData = [
            ['FoodMart Farm', 'Straight from our own fields', 'thumb-avocado.png', 'slide-1.jpg', true],
            ['Alpine Fresh', 'Mountain-grown berries and crisp greens', 'thumb-raspberries.png', 'slide-2.jpg', true],
            ['Golden Hive', 'Raw honey and slow-baked treats', 'thumb-honey.jpg', 'slide-3.jpg', true],
            ['Green Valley Dairy', 'Farm milk, bottled at dawn', 'thumb-milk.png', 'slide-4.jpg', true],
            ['Sunrise Bakery', 'Baked before the city wakes up', 'thumb-biscuits.png', 'slide-1.jpg', true],
            ['Citrus Grove', 'Cold-pressed sunshine in a bottle', 'thumb-orange-juice.png', 'slide-2.jpg', true],
            ['Ocean Catch', 'Sustainably caught seafood', 'thumb-tuna.jpg', 'slide-3.jpg', false],
        ];

        $brands = [];
        foreach ($brandData as $i => [$name, $tagline, $logo, $cover, $featured]) {
            $brands[$name] = Brand::create([
                'name' => $name,
                'slug' => Str::slug($name),
                'tagline' => $tagline,
                'description' => $name.' works directly with growers and makers so every product arrives fresh, traceable and fairly priced.',
                'website' => 'https://example.com/'.Str::slug($name),
                'logo_path' => 'foodmart/images/'.$logo,
                'cover_path' => 'foodmart/images/'.$cover,
                'is_featured' => $featured,
                'is_active' => true,
                'sort_order' => $i + 1,
            ]);
        }

        // Demo hamkor birinchi brendni boshqaradi.
        User::query()->where('email', 'partner@magaziine.test')->first()?->brands()->attach($brands['FoodMart Farm']);

        // Asosiy kategoriyalar (icon: public/images/categories ichidagi fayl)
        $categories = [];
        $roots = [
            'Fruits & Veges' => 'icon-vegetables-broccoli.png',
            'Dairy & Eggs' => 'icon-soft-drinks-bottle.png',
            'Beverages' => 'icon-wine-glass-bottle.png',
            'Bakery' => 'icon-bread-baguette.png',
            'Pantry' => 'icon-bread-herb-flour.png',
            'Seafood & Meat' => 'icon-animal-products-drumsticks.png',
        ];
        foreach ($roots as $name => $icon) {
            $categories[$name] = Category::create(['name' => $name, 'slug' => Str::slug($name), 'icon' => $icon]);
        }

        // Ichki kategoriyalar (breadcrumb va filtr daraxtini sinash uchun)
        foreach (['Fresh Vegetables', 'Organic Fruits'] as $name) {
            $categories[$name] = Category::create([
                'parent_id' => $categories['Fruits & Veges']->id,
                'name' => $name,
                'slug' => Str::slug($name),
            ]);
        }

        // [nom, kategoriya, brend, birlik, rasm, [[variant nomi, narx, chegirma %], ...]]
        $catalog = [
            ['Hass Creamy Avocados', 'Organic Fruits', 'FoodMart Farm', 'pcs', 'thumb-avocado.png', [['4-Pack', '48000', 25], ['8-Pack', '87000', 30], ['24 Crate', '232000', 35]]],
            ['Sweet Alpine Raspberries', 'Organic Fruits', 'Alpine Fresh', 'kg', 'thumb-raspberries.png', [['6 oz', '36000', 15], ['1 kg', '119000', null]]],
            ['Organic Fairtrade Bananas', 'Organic Fruits', 'FoodMart Farm', 'kg', 'thumb-bananas.png', [['1 kg', '16000', null], ['3 kg', '43000', 10]]],
            ['Alpine Strawberries', 'Organic Fruits', 'Alpine Fresh', 'kg', 'thumb-raspberries.png', [['500 g', '30500', null]]],
            ['Ripe Banana Bunch', 'Organic Fruits', 'FoodMart Farm', 'kg', 'thumb-bananas.png', [['2 kg', '25500', 12]]],
            ['Crisp Farm Cucumbers', 'Fresh Vegetables', 'FoodMart Farm', 'kg', 'thumb-cucumber.png', [['1 kg', '18500', null]]],
            ['Mini Snack Cucumbers', 'Fresh Vegetables', 'Alpine Fresh', 'kg', 'thumb-cucumber.png', [['500 g', '16000', 10]]],
            ['Vine-Ripened Cherry Tomatoes', 'Fresh Vegetables', 'FoodMart Farm', 'kg', 'thumb-tomatoes.png', [['1 kg', '60000', 30], ['500 g', '33500', 30]]],
            ['Heirloom Garden Tomatoes', 'Fresh Vegetables', 'Alpine Fresh', 'kg', 'thumb-tomatoes.png', [['1 kg', '47000', null]]],
            ['Fresh Herb Bundle', 'Fresh Vegetables', 'FoodMart Farm', 'pcs', 'thumb-herb.jpg', [['1 bunch', '12000', null]]],
            ['Farm Fresh Whole Milk', 'Dairy & Eggs', 'Green Valley Dairy', 'l', 'thumb-milk.png', [['1 l', '17000', null], ['2 pack', '33500', 17]]],
            ['Light Semi-Skimmed Milk', 'Dairy & Eggs', 'Green Valley Dairy', 'l', 'thumb-milk.png', [['1 l', '15500', null]]],
            ['Barista Oat Drink', 'Dairy & Eggs', 'Green Valley Dairy', 'l', 'thumb-milk.png', [['1 l', '22500', 10]]],
            ['Cold-Pressed Orange Juice', 'Beverages', 'Citrus Grove', 'l', 'thumb-orange-juice.png', [['1 l', '34000', null], ['250 ml', '13000', null]]],
            ['Smooth Fruit Juice Bottle', 'Beverages', 'FoodMart Farm', 'l', 'product-thumb-1.png', [['500 ml', '32000', null]]],
            ['Sunrise Citrus Blend', 'Beverages', 'Citrus Grove', 'l', 'thumb-orange-juice.png', [['750 ml', '27000', 20]]],
            ['Crunchy Butter Biscuits', 'Bakery', 'Sunrise Bakery', 'pcs', 'thumb-biscuits.png', [['250 g', '26500', 15]]],
            ['Oat & Honey Cookies', 'Bakery', 'Sunrise Bakery', 'pcs', 'thumb-biscuits.png', [['300 g', '31000', null]]],
            ['Almond Shortbread', 'Bakery', 'Golden Hive', 'pcs', 'thumb-biscuits.png', [['200 g', '35000', 10]]],
            ['Wildflower Raw Honey Jar', 'Pantry', 'Golden Hive', 'pcs', 'product-thumb-11.jpg', [['350 g', '71000', null], ['700 g', '124000', 8]]],
            ['Acacia Honey', 'Pantry', 'Golden Hive', 'pcs', 'thumb-honey.jpg', [['400 g', '78500', null]]],
            ['Dried Herb Blend', 'Pantry', 'FoodMart Farm', 'pcs', 'product-thumb-12.jpg', [['60 g', '45000', null]]],
            ['Classic Tomato Ketchup', 'Pantry', 'FoodMart Farm', 'pcs', 'product-thumb-2.png', [['500 g', '20000', 17]]],
            ['Hearty Food Pouch Meal', 'Pantry', 'Alpine Fresh', 'pcs', 'product-thumb-14.jpg', [['350 g', '50500', null]]],
            ['Wild Caught Tuna Tin', 'Seafood & Meat', 'Ocean Catch', 'pcs', 'product-thumb-13.jpg', [['160 g', '33000', 15]]],
            ['Smoked Tuna Fillets', 'Seafood & Meat', 'Ocean Catch', 'pcs', 'thumb-tuna.jpg', [['120 g', '41500', null]]],
        ];

        foreach ($catalog as $i => [$name, $category, $brand, $unit, $image, $variants]) {
            $product = Product::create([
                'name' => $name,
                'slug' => Str::slug($name),
                'description' => $name.' - fresh, carefully selected and delivered straight from the source.',
                'category_id' => $categories[$category]->id,
                'brand_id' => $brands[$brand]->id,
                'unit_id' => $units[$unit]->id,
                'is_active' => true,
            ]);

            foreach ($variants as $n => [$variantName, $price, $discount]) {
                $product->variants()->create([
                    'sku' => sprintf('FM-%04d-%d', $i + 1, $n + 1),
                    'name' => $variantName,
                    'price' => $price,
                    'discount_percentage' => $discount,
                    'stock' => 100,
                    'is_active' => true,
                ]);
            }

            $product->images()->create([
                'path' => 'foodmart/images/'.$image,
                'sort_order' => 0,
                'is_main' => true,
            ]);
        }

        $this->call(PostSeeder::class);
        $this->call(PartnerSeeder::class);
        $this->call(CannedReplySeeder::class);
    }
}
