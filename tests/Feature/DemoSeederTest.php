<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Filament\Pages\QaOrderConsole;
use App\Models\Apartment;
use App\Models\Category;
use App\Models\Comment;
use App\Models\Courier;
use App\Models\CourierTransaction;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\Demo\DemoGuard;
use App\Support\Demo\DemoImageFactory;
use App\Support\Demo\DemoReset;
use App\Support\Settings;
use Database\Seeders\BaseSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    private function seedDemo(): void
    {
        Storage::fake('public');
        app(DemoReset::class)->run();
    }

    public function test_demo_builds_the_documented_set_with_consistent_links(): void
    {
        $this->seedDemo();

        $this->assertSame(6, Category::query()->whereNull('parent_id')->count());
        $this->assertSame(18, Category::query()->whereNotNull('parent_id')->count());
        $this->assertSame(0, Product::query()->whereIn('category_id', Category::query()->where('slug', 'sausages')->pluck('id'))->count());
        $this->assertSame(51, Product::query()->count());
        $this->assertSame(0, Product::query()->doesntHave('images')->doesntHave('variants')->count());
        $this->assertGreaterThanOrEqual(3, Apartment::query()->whereNotNull('lat')->where('is_active', true)->count());
        $this->assertSame(1, Apartment::query()->whereNull('lat')->where('is_active', false)->count());
        $this->assertSame(5, Courier::query()->count());
        $this->assertSame(1, Courier::query()->where('status', 'blocked')->count());
        $this->assertGreaterThan(150, Comment::query()->whereNotNull('rating')->count());
        $this->assertGreaterThan(150, Order::query()->count());

        foreach (OrderStatus::cases() as $status) {
            $this->assertTrue(Order::query()->where('status', $status->value)->exists(), "Holat yo'q: {$status->value}");
        }

        foreach (Product::query()->where('rating_count', '>', 0)->get() as $product) {
            $rated = Comment::query()->where('commentable_id', $product->id)->where('commentable_type', $product->getMorphClass())->whereNotNull('rating');
            $this->assertSame($rated->count(), (int) $product->rating_count);
            $this->assertEqualsWithDelta((float) $rated->avg('rating'), (float) $product->rating_avg, 0.01);
        }
    }

    public function test_history_money_is_consistent_for_every_closed_order(): void
    {
        $this->seedDemo();

        $completed = Order::query()->where('status', OrderStatus::Completed->value)->count();

        $this->assertSame($completed, CourierTransaction::query()->where('type', 'earning')->count());
        $this->assertSame(0, Order::query()->where('status', OrderStatus::Completed->value)->whereNull('courier_id')->count());
    }

    public function test_images_are_light_and_there_are_no_orphans(): void
    {
        $this->seedDemo();

        $disk = Storage::disk('public');
        $files = $disk->allFiles();
        $total = array_sum(array_map(fn (string $f): int => $disk->size($f), $files));

        $this->assertLessThan(3 * 1048576, $total);
        $this->assertSame([], array_filter($files, fn (string $f): bool => $disk->size($f) > 40000));

        $referenced = collect(Product::query()->with('images')->get()->flatMap->images->pluck('path'));
        $this->assertTrue($referenced->every(fn (string $path): bool => $disk->exists($path)));
        $this->assertTrue($referenced->every(fn (string $path): bool => $disk->get($path) === file_get_contents((string) DemoImageFactory::photoPath(substr($path, 0, -4)))), 'Har demo mahsulotda tayyor fotosurat bo\'lishi kerak.');
    }

    public function test_the_same_seed_gives_the_same_numbers(): void
    {
        $this->seedDemo();
        $first = [Order::query()->count(), Comment::query()->count(), Order::query()->sum('total_price')];

        app(DemoReset::class)->run();

        $this->assertEquals($first, [Order::query()->count(), Comment::query()->count(), Order::query()->sum('total_price')]);
    }

    public function test_texts_follow_the_site_language(): void
    {
        Settings::set(Settings::LOCALE, 'ru');
        $this->seedDemo();

        $this->assertSame('Фрукты и овощи', Category::query()->where('slug', 'fruits-vegetables')->value('name'));
    }

    public function test_demo_is_refused_in_production_and_in_protected_databases(): void
    {
        $this->app['env'] = 'production';
        $this->assertFalse(DemoGuard::isAllowed());
        $this->expectException(RuntimeException::class);
        app(DemoReset::class)->run();
    }

    public function test_a_protected_database_name_is_refused(): void
    {
        config(['demo.protected_databases' => [config('database.connections.'.config('database.default').'.database')]]);

        $this->assertFalse(DemoGuard::isAllowed());
        $this->artisan('demo:fresh --force')->assertFailed();
    }

    public function test_plain_seeding_never_creates_demo_accounts(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(0, User::query()->where('email', 'like', '%@demo.test')->count());
        $this->assertSame(0, Product::query()->count());
        $this->assertNotNull(Apartment::main());
    }

    public function test_base_seeder_creates_an_admin_only_when_configured(): void
    {
        $this->seed(BaseSeeder::class);
        $this->assertSame(0, User::query()->count());

        config(['demo.admin_email' => 'boss@example.com', 'demo.admin_password' => 'a-strong-password']);
        $this->seed(BaseSeeder::class);
        $this->seed(BaseSeeder::class);

        $this->assertSame(1, User::query()->where('email', 'boss@example.com')->count());
    }

    public function test_if_empty_skips_a_filled_database_and_the_console_button_resets(): void
    {
        $this->seedDemo();
        $count = Order::query()->count();

        $this->artisan('demo:fresh --if-empty --force')->assertSuccessful();
        $this->assertSame($count, Order::query()->count());

        $this->actingAs(User::query()->where('email', 'admin@demo.test')->firstOrFail());
        config(['qa.enabled' => true]);
        Livewire::test(QaOrderConsole::class)->callAction('resetDemo');

        $this->assertGreaterThan(0, Order::query()->count());
    }
}
