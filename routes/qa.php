<?php

use App\Http\Controllers\QaController;
use Illuminate\Support\Facades\Route;

/* Marshrutlar har doim ro'yxatda, lekin controller QA o'chiq bo'lsa 404 qaytaradi. */
Route::prefix('qa')->name('qa.')->group(function () {
    Route::get('enter/{token}', [QaController::class, 'enter'])->middleware('throttle:20,1')->name('enter');
    Route::post('stop', [QaController::class, 'stop'])->name('stop');
});
