<?php

use App\Http\Controllers\Api\V1\AdminApartmentController;
use App\Http\Controllers\Api\V1\AdminCatalogController;
use App\Http\Controllers\Api\V1\AdminUserController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CartController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\CheckoutController;
use App\Http\Controllers\Api\V1\CourierController;
use App\Http\Controllers\Api\V1\CustomerOrderController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\StaffCourierController;
use App\Http\Controllers\Api\V1\StaffModerationController;
use App\Http\Controllers\Api\V1\StaffOrderController;
use App\Http\Controllers\Api\V1\StaffReportController;
use App\Http\Controllers\Api\V1\WishlistController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

/*
 * API v1 (prefiks /api/v1). Javob: { "data": ..., "meta": ... }, xato: { "error": { "code", "message", "fields"? } }.
 * Token: "Authorization: Bearer {id}|{secret}". Hujjat: docs/api. Ruxsatlar: customer, courier, staff, admin, moderator, operator, partner.
 */
Route::middleware('throttle:api')->name('api.')->group(function () {
    Route::get('health', HealthController::class)->name('health');

    // Ochiq katalog (token shart emas).
    Route::get('categories', [CatalogController::class, 'categories'])->name('categories');
    Route::get('brands', [CatalogController::class, 'brands'])->name('brands');
    Route::get('products', [CatalogController::class, 'products'])->name('products.index');
    Route::get('products/{slug}', [CatalogController::class, 'product'])->name('products.show');
    Route::get('apartments', [CatalogController::class, 'apartments'])->name('apartments');

    // Kirish: qattiqroq limit.
    Route::prefix('auth')->middleware('throttle:api-auth')->group(function () {
        Route::post('telegram', [AuthController::class, 'telegram'])->name('auth.telegram');
        Route::post('email/request', [AuthController::class, 'requestCode'])->name('auth.email.request');
        Route::post('email/verify', [AuthController::class, 'verifyCode'])->name('auth.email.verify');
        Route::post('login', [AuthController::class, 'login'])->name('auth.login');
    });

    Route::middleware('api.auth')->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::get('me', [MeController::class, 'show'])->name('me');
        Route::patch('me', [MeController::class, 'update'])->name('me.update');

        // Jonli kanallar (Reverb) uchun token bilan avtorizatsiya: channel_name va socket_id yuboriladi.
        Route::post('broadcasting/auth', fn (Request $request) => Broadcast::auth($request))->name('broadcasting.auth');

        // Mijoz.
        Route::middleware('api.ability:customer,courier')->group(function () {
            Route::get('cart', [CartController::class, 'show'])->name('cart');
            Route::post('cart/items', [CartController::class, 'add'])->name('cart.add');
            Route::patch('cart/items/{variantId}', [CartController::class, 'update'])->whereNumber('variantId')->name('cart.update');
            Route::delete('cart/items/{variantId}', [CartController::class, 'remove'])->whereNumber('variantId')->name('cart.remove');
            Route::delete('cart', [CartController::class, 'clear'])->name('cart.clear');

            Route::get('wishlist', [WishlistController::class, 'show'])->name('wishlist');
            Route::post('wishlist/{productId}/toggle', [WishlistController::class, 'toggle'])->whereNumber('productId')->name('wishlist.toggle');
            Route::delete('wishlist/{productId}', [WishlistController::class, 'remove'])->whereNumber('productId')->name('wishlist.remove');

            Route::get('checkout/options', [CheckoutController::class, 'options'])->name('checkout.options');
            Route::post('checkout/preview', [CheckoutController::class, 'preview'])->name('checkout.preview');
            Route::post('checkout', [CheckoutController::class, 'place'])->middleware('throttle:10,1')->name('checkout.place');

            Route::get('orders', [CustomerOrderController::class, 'index'])->name('orders.index');
            Route::get('orders/{order}', [CustomerOrderController::class, 'show'])->whereNumber('order')->name('orders.show');
            Route::patch('orders/{order}', [CustomerOrderController::class, 'update'])->whereNumber('order')->name('orders.update');
            Route::post('orders/{order}/cancel', [CustomerOrderController::class, 'cancel'])->whereNumber('order')->name('orders.cancel');
            Route::post('orders/{order}/reorder', [CustomerOrderController::class, 'reorder'])->whereNumber('order')->name('orders.reorder');
            Route::post('orders/{order}/items', [CustomerOrderController::class, 'addItem'])->whereNumber('order')->name('orders.items.add');
            Route::patch('orders/{order}/items/{item}', [CustomerOrderController::class, 'updateItem'])->whereNumber(['order', 'item'])->name('orders.items.update');
            Route::delete('orders/{order}/items/{item}', [CustomerOrderController::class, 'removeItem'])->whereNumber(['order', 'item'])->name('orders.items.remove');
        });

        // Kuryer.
        Route::prefix('courier')->middleware('api.ability:courier')->name('courier.')->group(function () {
            Route::get('shift', [CourierController::class, 'shift'])->name('shift');
            Route::post('shift/start', [CourierController::class, 'startShift'])->name('shift.start');
            Route::post('shift/pause', [CourierController::class, 'pauseShift'])->name('shift.pause');
            Route::post('shift/resume', [CourierController::class, 'resumeShift'])->name('shift.resume');
            Route::post('shift/end', [CourierController::class, 'endShift'])->name('shift.end');

            Route::get('orders/open', [CourierController::class, 'open'])->name('orders.open');
            Route::get('orders/mine', [CourierController::class, 'mine'])->name('orders.mine');
            Route::get('orders/done', [CourierController::class, 'done'])->name('orders.done');
            Route::get('orders/{order}', [CourierController::class, 'show'])->whereNumber('order')->name('orders.show');
            Route::post('orders/{order}/take', [CourierController::class, 'take'])->whereNumber('order')->name('orders.take');
            Route::post('orders/{order}/advance', [CourierController::class, 'advance'])->whereNumber('order')->name('orders.advance');
            Route::post('orders/{order}/collect', [CourierController::class, 'collect'])->whereNumber('order')->name('orders.collect');
            Route::post('orders/{order}/fail', [CourierController::class, 'fail'])->whereNumber('order')->name('orders.fail');
            Route::post('orders/{order}/items/{item}/unavailable', [CourierController::class, 'markUnavailable'])->whereNumber(['order', 'item'])->name('orders.items.unavailable');
            Route::post('orders/{order}/items/{item}/available', [CourierController::class, 'clearUnavailable'])->whereNumber(['order', 'item'])->name('orders.items.available');

            Route::get('account', [CourierController::class, 'account'])->name('account');
            Route::post('location', [CourierController::class, 'location'])->middleware('throttle:30,1')->name('location');
        });

        // Xodimlar (admin, moderator, operator). Punkt: "X-Apartment-Id" sarlavhasi.
        Route::prefix('staff')->middleware('api.ability:staff')->name('staff.')->group(function () {
            Route::get('orders', [StaffOrderController::class, 'index'])->name('orders.index');
            Route::get('orders/{order}', [StaffOrderController::class, 'show'])->whereNumber('order')->name('orders.show');
            Route::post('orders/{order}/transition', [StaffOrderController::class, 'transition'])->whereNumber('order')->name('orders.transition');
            Route::post('orders/{order}/confirm-payment', [StaffOrderController::class, 'confirmPayment'])->whereNumber('order')->name('orders.confirm');
            Route::post('orders/{order}/assign', [StaffOrderController::class, 'assign'])->whereNumber('order')->name('orders.assign');
            Route::post('orders/{order}/unassign', [StaffOrderController::class, 'unassign'])->whereNumber('order')->name('orders.unassign');
            Route::get('couriers', [StaffCourierController::class, 'index'])->name('couriers');
            Route::get('reports/sales', [StaffReportController::class, 'sales'])->name('reports.sales');
            Route::get('moderation', [StaffModerationController::class, 'index'])->name('moderation.index');
            Route::post('moderation/{type}/{id}/approve', [StaffModerationController::class, 'approve'])->whereNumber('id')->name('moderation.approve');
            Route::post('moderation/{type}/{id}/reject', [StaffModerationController::class, 'reject'])->whereNumber('id')->name('moderation.reject');
        });

        // Admin CRUD.
        Route::prefix('admin')->middleware('api.ability:admin')->name('admin.')->group(function () {
            Route::get('categories', [AdminCatalogController::class, 'categories'])->name('categories.index');
            Route::post('categories', [AdminCatalogController::class, 'storeCategory'])->name('categories.store');
            Route::patch('categories/{category}', [AdminCatalogController::class, 'updateCategory'])->whereNumber('category')->name('categories.update');
            Route::delete('categories/{category}', [AdminCatalogController::class, 'destroyCategory'])->whereNumber('category')->name('categories.destroy');

            Route::get('brands', [AdminCatalogController::class, 'brands'])->name('brands.index');
            Route::post('brands', [AdminCatalogController::class, 'storeBrand'])->name('brands.store');
            Route::patch('brands/{brand}', [AdminCatalogController::class, 'updateBrand'])->whereNumber('brand')->name('brands.update');
            Route::delete('brands/{brand}', [AdminCatalogController::class, 'destroyBrand'])->whereNumber('brand')->name('brands.destroy');

            Route::get('products', [AdminCatalogController::class, 'products'])->name('products.index');
            Route::post('products', [AdminCatalogController::class, 'storeProduct'])->name('products.store');
            Route::patch('products/{product}', [AdminCatalogController::class, 'updateProduct'])->whereNumber('product')->name('products.update');
            Route::patch('products/{product}/variants/{variant}', [AdminCatalogController::class, 'updateVariant'])->whereNumber(['product', 'variant'])->name('products.variants.update');
            Route::delete('products/{product}', [AdminCatalogController::class, 'destroyProduct'])->whereNumber('product')->name('products.destroy');

            Route::get('users', [AdminUserController::class, 'index'])->name('users.index');
            Route::get('users/{user}', [AdminUserController::class, 'show'])->whereNumber('user')->name('users.show');
            Route::patch('users/{user}', [AdminUserController::class, 'update'])->whereNumber('user')->name('users.update');

            Route::get('apartments', [AdminApartmentController::class, 'index'])->name('apartments.index');
            Route::post('apartments', [AdminApartmentController::class, 'store'])->name('apartments.store');
            Route::patch('apartments/{apartment}', [AdminApartmentController::class, 'update'])->whereNumber('apartment')->name('apartments.update');
        });
    });
});
