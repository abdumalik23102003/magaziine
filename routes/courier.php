<?php

use App\Http\Controllers\Courier\AccountController;
use App\Http\Controllers\Courier\HomeController;
use App\Http\Controllers\Courier\LocationController;
use App\Http\Controllers\Courier\ModeController;
use App\Http\Controllers\Courier\OrderController;
use App\Http\Controllers\Courier\ShiftController;
use App\Http\Middleware\EnsureCourier;
use Illuminate\Support\Facades\Route;

Route::prefix('courier')->name('courier.')->middleware(EnsureCourier::class)->group(function () {
    Route::get('/', [HomeController::class, 'show'])->name('home');

    Route::post('shift/start', [ShiftController::class, 'start'])->name('shift.start');
    Route::post('shift/pause', [ShiftController::class, 'pause'])->name('shift.pause');
    Route::post('shift/resume', [ShiftController::class, 'resume'])->name('shift.resume');
    Route::post('shift/end', [ShiftController::class, 'end'])->name('shift.end');

    Route::get('open', [OrderController::class, 'open'])->name('open');
    Route::get('mine', [OrderController::class, 'mine'])->name('mine');
    Route::get('done', [OrderController::class, 'done'])->name('done');
    Route::get('orders/{order}', [OrderController::class, 'show'])->whereNumber('order')->name('orders.show');

    Route::post('orders/{order}/take', [OrderController::class, 'take'])->whereNumber('order')->name('orders.take');
    Route::post('orders/{order}/advance', [OrderController::class, 'advance'])->whereNumber('order')->name('orders.advance');
    Route::post('orders/{order}/collect', [OrderController::class, 'collect'])->whereNumber('order')->name('orders.collect');
    Route::post('orders/{order}/fail', [OrderController::class, 'fail'])->whereNumber('order')->name('orders.fail');

    Route::post('orders/{order}/items/{item}/unavailable', [OrderController::class, 'markUnavailable'])
        ->whereNumber('order')->whereNumber('item')->name('orders.items.unavailable');
    Route::post('orders/{order}/items/{item}/available', [OrderController::class, 'clearUnavailable'])
        ->whereNumber('order')->whereNumber('item')->name('orders.items.available');

    Route::get('account', [AccountController::class, 'show'])->name('account');

    Route::post('mode', [ModeController::class, 'update'])->name('mode');

    Route::post('orders/{order}/location', [OrderController::class, 'sendLocation'])->whereNumber('order')->name('orders.location');

    Route::post('location', [LocationController::class, 'store'])->middleware('throttle:30,1')->name('location');

    // [courier-routes] keyingi skriptlar marshrutni shu belgidan oldin qo'shadi.
});
