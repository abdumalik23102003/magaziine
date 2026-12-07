<?php

use App\Http\Controllers\Tma\AuthController;
use App\Http\Controllers\Tma\CheckoutController;
use App\Http\Controllers\Tma\EmailController;
use App\Http\Controllers\Tma\FavoriteController;
use App\Http\Controllers\Tma\ModeController;
use App\Http\Controllers\Tma\OrderController;
use App\Http\Controllers\Tma\ProfileController;
use App\Http\Controllers\Tma\ReviewController;
use App\Http\Controllers\Tma\ShopController;
use App\Http\Middleware\EnsureTelegramUser;
use Illuminate\Support\Facades\Route;

Route::prefix('tma')->name('tma.')->group(function () {
    Route::view('login', 'tma.login')->name('login');
    Route::view('disconnected', 'tma.disconnected')->name('disconnected');
    Route::post('auth', [AuthController::class, 'store'])->middleware('throttle:20,1,tma-auth')->name('auth');

    Route::middleware(EnsureTelegramUser::class)->group(function () {
        Route::get('/', [ShopController::class, 'catalog'])->name('home');
        Route::get('products/{product:slug}', [ShopController::class, 'product'])->name('products.show');
        Route::get('cart', [ShopController::class, 'cart'])->name('cart');

        Route::get('checkout', [CheckoutController::class, 'show'])->name('checkout');
        Route::post('checkout', [CheckoutController::class, 'store'])->name('checkout.store');

        Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show');
        Route::post('orders/{order}/reorder', [OrderController::class, 'reorder'])->name('orders.reorder');

        Route::view('support', 'tma.support')->name('support');
        Route::post('mode', [ModeController::class, 'update'])->name('mode');

        Route::get('profile', [ProfileController::class, 'show'])->name('profile');
        Route::post('profile/email', [EmailController::class, 'store'])->middleware('throttle:6,1,profile-email-send')->name('profile.email.store');
        Route::get('profile/email/verify', [EmailController::class, 'verifyForm'])->name('profile.email.verify');
        Route::post('profile/email/verify', [EmailController::class, 'verify'])->middleware('throttle:10,1,profile-email-verify')->name('profile.email.confirm');
        Route::get('profile/email/merge', [EmailController::class, 'mergeForm'])->name('profile.email.merge');
        Route::post('profile/email/merge', [EmailController::class, 'merge'])->middleware('throttle:5,1,tma-account-merge')->name('profile.email.merge.confirm');
        Route::post('profile/avatar', [ProfileController::class, 'updateAvatar'])->middleware('throttle:10,1,tma-avatar')->name('profile.avatar.update');
        Route::delete('profile/avatar', [ProfileController::class, 'destroyAvatar'])->name('profile.avatar.destroy');
        Route::put('profile/telegram', [ProfileController::class, 'updateTelegram'])->name('profile.telegram.update');
        Route::delete('profile/telegram', [ProfileController::class, 'disconnect'])->name('profile.telegram.disconnect');
        Route::post('profile/link', [ProfileController::class, 'link'])->middleware('throttle:5,1,tma-link')->name('profile.link');

        Route::get('favorites', [FavoriteController::class, 'index'])->name('favorites');
        Route::post('favorites/move', [FavoriteController::class, 'moveToCart'])->name('favorites.move');

        Route::middleware('throttle:20,1,tma-reviews')->group(function () {
            Route::post('products/{product:slug}/reviews', [ReviewController::class, 'store'])->name('reviews.store');
            Route::delete('reviews/{comment}', [ReviewController::class, 'destroy'])->name('reviews.destroy');
        });
    });
});
