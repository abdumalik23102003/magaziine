<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Apartment;
use App\Models\Cart;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Geocoding\GeocodedAddress;
use App\Services\Geocoding\Geocoder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class GeoCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private const A = [41.2800, 69.2000];

    private const B = [41.3650, 69.2900];

    private const CLIENT = [41.2750, 69.2030];

    private const FAR = [40.0000, 67.0000];

    private array $form = [
        'name' => 'Ali Valiyev',
        'phone' => '+998 90 123 45 67',
        'city' => 'Tashkent',
        'address' => 'Amir Temur 10',
        'delivery_method' => 'morning',
        'payment_method' => 'cod',
    ];

    private function point(string $name, array $at, float $radius = 15): Apartment
    {
        return Apartment::factory()->create(['name' => $name, 'lat' => $at[0], 'lng' => $at[1], 'radius_km' => $radius]);
    }

    private function product(string $name, ?Apartment $in = null, ?float $pivotStock = null): ProductVariant
    {
        $product = Product::factory()->create(['name' => $name, 'slug' => str($name)->slug()->toString()]);
        $variant = ProductVariant::factory()->for($product)->create(['price' => '10000.00', 'stock' => 10, 'is_active' => true]);

        $in?->products()->syncWithoutDetaching([$product->id => ['stock' => $pivotStock]]);

        return $variant;
    }

    private function cartWith(User $user, ProductVariant $variant, int $qty = 2): void
    {
        $cart = Cart::create(['user_id' => $user->id]);
        $cart->items()->create(['product_variant_id' => $variant->id, 'quantity' => $qty]);
    }

    private function pin(array $at): array
    {
        return ['delivery_lat' => $at[0], 'delivery_lng' => $at[1]];
    }

    public function test_catalog_shows_only_the_chosen_points_products(): void
    {
        $a = $this->point('Chilonzor', self::A);
        $b = $this->point('Yunusobod', self::B);
        $this->product('Alfa Mahsulot', $a);
        $this->product('Beta Mahsulot', $b);

        $this->get('/catalog?punkt='.$a->id)->assertOk()->assertSee('Alfa Mahsulot')->assertDontSee('Beta Mahsulot');
        $this->get('/catalog')->assertOk()->assertSee('Alfa Mahsulot')->assertDontSee('Beta Mahsulot');
        $this->get('/catalog?punkt=auto')->assertOk()->assertSee('Alfa Mahsulot')->assertSee('Beta Mahsulot');
    }

    public function test_auto_mode_follows_the_customers_location(): void
    {
        $a = $this->point('Chilonzor', self::A);
        $b = $this->point('Yunusobod', self::B);
        $this->product('Alfa Mahsulot', $a);
        $this->product('Beta Mahsulot', $b);

        $this->withSession(['shop_pin' => ['lat' => self::CLIENT[0], 'lng' => self::CLIENT[1]]])
            ->get('/catalog')
            ->assertOk()
            ->assertSee('Alfa Mahsulot')
            ->assertDontSee('Beta Mahsulot')
            ->assertSee(__('geo.label'));
    }

    public function test_a_product_with_zero_stock_at_the_point_is_hidden_there(): void
    {
        $a = $this->point('Chilonzor', self::A);
        $this->product('Alfa Mahsulot', $a, 0);
        $this->product('Gamma Mahsulot', $a, 4);

        $this->get('/catalog?punkt='.$a->id)->assertOk()->assertDontSee('Alfa Mahsulot')->assertSee('Gamma Mahsulot');
    }

    public function test_without_located_points_nothing_is_filtered(): void
    {
        $this->product('Alfa Mahsulot');

        $this->get('/catalog?punkt=999')->assertOk()->assertSee('Alfa Mahsulot')->assertDontSee(__('geo.label'));
    }

    public function test_an_unknown_choice_is_ignored(): void
    {
        $a = $this->point('Chilonzor', self::A);
        $this->product('Alfa Mahsulot', $a);
        $this->product('Beta Mahsulot');

        $this->get('/catalog?punkt=999')->assertOk()->assertSee('Alfa Mahsulot')->assertSee('Beta Mahsulot');
    }

    public function test_preview_shows_the_nearest_point_with_distance_and_time(): void
    {
        $a = $this->point('Chilonzor', self::A);
        $this->point('Yunusobod', self::B);
        $user = User::factory()->create();
        $variant = $this->product('Alfa Mahsulot', $a);
        $this->cartWith($user, $variant);

        $res = $this->actingAs($user)->postJson(route('checkout.apartment'), ['lat' => self::CLIENT[0], 'lng' => self::CLIENT[1]])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('apartment.id', $a->id);

        $this->assertGreaterThan(0, $res->json('minutes'));
        $this->assertStringContainsString('Chilonzor', $res->json('line'));
        $this->assertSame(self::CLIENT[0], session('shop_pin.lat'));
    }

    public function test_preview_explains_errors(): void
    {
        $a = $this->point('Chilonzor', self::A, 1);
        $user = User::factory()->create();
        $this->cartWith($user, $this->product('Alfa Mahsulot', $a));

        $this->actingAs($user)->postJson(route('checkout.apartment'), ['lat' => self::FAR[0], 'lng' => self::FAR[1]])
            ->assertOk()->assertJsonPath('ok', false)->assertJsonPath('error', 'out_of_radius')->assertJsonPath('line', __('geo.error.out_of_radius'));

        $this->actingAs($user)->postJson(route('checkout.apartment'), [])
            ->assertOk()->assertJsonPath('ok', false)->assertJsonPath('line', __('geo.checkout.hint_pin'));
    }

    public function test_the_order_keeps_the_point_the_route_and_takes_the_points_stock(): void
    {
        $a = $this->point('Chilonzor', self::A);
        $user = User::factory()->create();
        $variant = $this->product('Alfa Mahsulot', $a, 5);
        $this->cartWith($user, $variant, 2);

        $this->actingAs($user)->post('/checkout', $this->form + $this->pin(self::CLIENT))->assertRedirect();

        $order = Order::query()->firstOrFail();

        $this->assertSame($a->id, (int) $order->apartment_id);
        $this->assertGreaterThan(0, $order->route_distance_m);
        $this->assertGreaterThan(0, $order->route_duration_s);
        $this->assertNotNull($order->route_source);
        $this->assertEquals(3, $a->products()->first()->pivot->stock);
        $this->assertEquals(8, $variant->fresh()->stock);
    }

    public function test_without_enforcement_a_far_address_falls_back_to_the_main_point(): void
    {
        $this->point('Chilonzor', self::A, 1);
        $user = User::factory()->create();
        $this->cartWith($user, $this->product('Alfa Mahsulot'));

        $this->actingAs($user)->post('/checkout', $this->form + $this->pin(self::FAR))->assertRedirect();

        $order = Order::query()->firstOrFail();
        $this->assertSame(Apartment::main()->id, (int) $order->apartment_id);
        $this->assertNull($order->route_duration_s);
    }

    public function test_with_enforcement_a_far_address_is_refused(): void
    {
        config(['routing.enforce' => true]);
        $this->point('Chilonzor', self::A, 1);
        $user = User::factory()->create();
        $this->cartWith($user, $this->product('Alfa Mahsulot'));

        $this->actingAs($user)->post('/checkout', $this->form + $this->pin(self::FAR))->assertSessionHasErrors('apartment_id');

        $this->assertSame(0, Order::query()->count());
    }

    public function test_with_enforcement_missing_items_are_listed(): void
    {
        config(['routing.enforce' => true]);
        $this->point('Chilonzor', self::A);
        $user = User::factory()->create();
        $this->cartWith($user, $this->product('Alfa Mahsulot'));

        $this->actingAs($user)->post('/checkout', $this->form + $this->pin(self::CLIENT))->assertSessionHasErrors('cart');

        $this->assertStringContainsString('Alfa Mahsulot', session('errors')->first('cart'));
        $this->assertSame(0, Order::query()->count());
    }

    public function test_the_address_is_geocoded_when_there_is_no_pin(): void
    {
        config(['geocoding.require_pin' => false]);
        $a = $this->point('Chilonzor', self::A);
        $user = User::factory()->create();
        $this->cartWith($user, $this->product('Alfa Mahsulot', $a));

        $this->app->bind(Geocoder::class, fn () => new class implements Geocoder
        {
            public function reverse(float $lat, float $lng): ?GeocodedAddress
            {
                return null;
            }

            public function search(string $query): array
            {
                return [new GeocodedAddress(41.2750, 69.2030)];
            }
        });

        $this->actingAs($user)->post('/checkout', $this->form)->assertRedirect();

        $this->assertSame($a->id, (int) Order::query()->firstOrFail()->apartment_id);
    }

    public function test_the_customer_picks_a_point_when_nothing_can_be_located(): void
    {
        config(['geocoding.require_pin' => false]);
        $a = $this->point('Chilonzor', self::A);
        $b = $this->point('Yunusobod', self::B);
        $user = User::factory()->create();
        $this->cartWith($user, $this->product('Alfa Mahsulot', $b));

        $this->app->bind(Geocoder::class, fn () => new class implements Geocoder
        {
            public function reverse(float $lat, float $lng): ?GeocodedAddress
            {
                return null;
            }

            public function search(string $query): array
            {
                return [];
            }
        });

        $this->actingAs($user)->post('/checkout', $this->form + ['apartment_id' => $b->id])->assertRedirect();

        $order = Order::query()->firstOrFail();
        $this->assertSame($b->id, (int) $order->apartment_id);
        $this->assertNull($order->route_duration_s);
        $this->assertNotSame($a->id, (int) $order->apartment_id);
    }

    public function test_the_checkout_page_shows_the_point_block_only_with_located_points(): void
    {
        $user = User::factory()->create();
        $this->cartWith($user, $this->product('Alfa Mahsulot'));

        $this->actingAs($user)->get('/checkout')->assertOk()->assertDontSee('apartment-block');

        $this->point('Chilonzor', self::A);

        $this->actingAs($user)->get('/checkout')->assertOk()->assertSee('apartment-block')->assertSee(__('geo.checkout.title'));
    }

    public function test_eta_uses_the_route_when_the_order_has_one(): void
    {
        $this->travelTo(Carbon::parse('2026-12-02 05:00:00', 'UTC'));

        $order = Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => OrderStatus::Ready,
            'total_price' => '25.00',
            'delivery_method' => 'express',
            'route_distance_m' => 2400,
            'route_duration_s' => 1500,
        ]);

        $local = fn () => $order->fresh()->eta_at?->setTimezone('Asia/Tashkent')->format('d.m H:i');

        $order->update(['status' => OrderStatus::Assigned]);
        $this->assertSame('02.12 10:35', $local());

        $order->update(['status' => OrderStatus::OnTheWay]);
        $this->assertSame('02.12 10:25', $local());
    }

    public function test_translations_have_the_same_keys(): void
    {
        $uz = array_keys(Arr::dot(require lang_path('uz/geo.php')));

        foreach (['ru', 'en'] as $locale) {
            $this->assertSame($uz, array_keys(Arr::dot(require lang_path("{$locale}/geo.php"))), $locale);
        }
    }
}
