<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\Courier;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\SupportMessage;
use App\Models\User;
use App\Observers\CourierBotObserver;
use App\Observers\CourierOrderObserver;
use App\Observers\CourierShiftLiveObserver;
use App\Observers\OrderCustodyObserver;
use App\Observers\OrderEditedObserver;
use App\Observers\OrderEditLiveObserver;
use App\Observers\OrderEtaObserver;
use App\Observers\OrderLiveObserver;
use App\Observers\OrderStatusLogObserver;
use App\Observers\PartnerChangeObserver;
use App\Observers\StaffApartmentObserver;
use App\Observers\TelegramOrderObserver;
use App\Observers\TelegramSupportObserver;
use App\Services\Catalog\BrandStoryService;
use App\Services\Geocoding\CachingGeocoder;
use App\Services\Geocoding\Geocoder;
use App\Services\Geocoding\NominatimGeocoder;
use App\Services\Orders\CartService;
use App\Services\Orders\WishlistService;
use Filament\Forms\Components\Field;
use Filament\Infolists\Components\Entry;
use Filament\Tables\Columns\Column;
use Filament\Tables\Filters\BaseFilter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Geokodlash provayderi (config/geocoding.php). Almashtirish: yangi Geocoder yozing va match ga qo'shing.
        $this->app->singleton(Geocoder::class, function ($app) {
            $driver = (string) config('geocoding.driver');

            $inner = match ($driver) {
                'nominatim' => new NominatimGeocoder((array) config('geocoding.nominatim')),
                default => throw new \InvalidArgumentException("Unknown geocoding driver [{$driver}]."),
            };

            return new CachingGeocoder(
                $inner,
                $app->make('cache.store'),
                (int) config('geocoding.cache_ttl'),
                (int) config('geocoding.cache_miss_ttl'),
                'geocoding:'.$driver,
            );
        });

        // Har so'rovda bir marta olinadi (header, footer va katalog bir xil ma'lumotni ishlatadi).
        $this->app->scoped('nav.categories', fn () => Category::query()
            ->roots()
            ->with('children:id,parent_id,name,slug')
            ->orderBy('name')
            ->get(['id', 'parent_id', 'name', 'slug']));
    }

    public function boot(): void
    {
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute((int) config('api.rate_limit'))->by($request->bearerToken() ? hash('sha256', (string) $request->bearerToken()) : $request->ip()));
        RateLimiter::for('api-auth', fn (Request $request) => Limit::perMinute((int) config('api.auth_rate_limit'))->by($request->ip()));

        Paginator::defaultView('vendor.pagination.neon');

        // Telegram xabarnomalari (buyurtma holati, support javobi).
        // Holatlar tarixi (xabardan oldin yoziladi).
        User::observe(StaffApartmentObserver::class);
        Order::observe(OrderEtaObserver::class);
        Order::observe(OrderStatusLogObserver::class);
        Order::observe(TelegramOrderObserver::class);
        Order::observe(CourierOrderObserver::class);
        Order::observe(OrderCustodyObserver::class);
        Order::observe(OrderLiveObserver::class);
        Courier::observe(CourierBotObserver::class);
        Courier::observe(CourierShiftLiveObserver::class);

        // Tahrir jurnali (T3.2) bo'lsa, biriktirilgan kuryerga "buyurtma o'zgardi" xabari ketadi.
        foreach (['App\\Models\\OrderEditLog', 'App\\Models\\OrderEdit'] as $editLog) {
            if (class_exists($editLog)) {
                $editLog::observe(OrderEditedObserver::class);
                $editLog::observe(OrderEditLiveObserver::class);
            }
        }

        SupportMessage::observe(TelegramSupportObserver::class);

        // Tunnel yoki reverse proxy orqasida havolalar https bo'lib chiqsin (config/telegram.php).
        if ($proxies = config('telegram.trusted_proxies')) {
            TrustProxies::at($proxies);
        }

        // Livewire vaqtinchalik yuklash limiti standart 12 MB: story video uchun oshiriladi.
        config(['livewire.temporary_file_upload.rules' => ['required', 'file', 'max:'.BrandStoryService::MAX_KB]]);

        // Hamkor mahsulotining muhim maydonlari o'zgarsa, qayta moderatsiyaga tushadi (config/partner.php).
        foreach ([Product::class, ProductVariant::class, ProductImage::class] as $model) {
            $model::observe(PartnerChangeObserver::class);
        }

        View::composer(
            ['partials.header', 'partials.footer', 'pages.catalog'],
            fn ($view) => $view->with('navCategories', app('nav.categories')),
        );

        // Layout: savat va sevimlilarning joriy holati (drawer'lar va header nishonlari uchun)
        View::composer('layouts.app', function ($view): void {
            $view->with([
                'cartData' => app(CartService::class)->summary(),
                'wishlistData' => app(WishlistService::class)->summary(),
            ]);
        });

        $this->translateFilamentLabels();
    }

    /** Filament maydon nomidan yasagan label (masalan "Name", "Status") ham joriy tilga tarjima qilinadi. */
    private function translateFilamentLabels(): void
    {
        Field::configureUsing(fn (Field $field) => $field->translateLabel());
        Column::configureUsing(fn (Column $column) => $column->translateLabel());
        BaseFilter::configureUsing(fn (BaseFilter $filter) => $filter->translateLabel());
        Entry::configureUsing(fn (Entry $entry) => $entry->translateLabel());
    }
}
