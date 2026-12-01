<?php

use App\Http\Controllers\Courier\ShiftController;
use App\Http\Middleware\EnsureCourier;
use Illuminate\Support\Facades\Route;

// Kuryer Mini App. "web" guruhi ichida (sessiya va CSRF bor): kirish tma.login orqali.
Route::prefix('courier')->name('courier.')->middleware(EnsureCourier::class)->group(function () {
    Route::view('/', 'courier.home')->name('home');

    Route::post('shift/start', [ShiftController::class, 'start'])->name('shift.start');
    Route::post('shift/pause', [ShiftController::class, 'pause'])->name('shift.pause');
    Route::post('shift/resume', [ShiftController::class, 'resume'])->name('shift.resume');
    Route::post('shift/end', [ShiftController::class, 'end'])->name('shift.end');

    // [courier-routes] keyingi skriptlar marshrutni shu belgidan oldin qo'shadi.
});
