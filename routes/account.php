<?php

use App\Http\Controllers\ProfileEmailController;
use Illuminate\Support\Facades\Route;

// Profilda email qo'shish / almashtirish / tasdiqlash (kod bilan). web.php oxirida ulanadi.
Route::middleware('auth')->group(function () {
    Route::post('/profile/email', [ProfileEmailController::class, 'store'])->middleware('throttle:6,1,profile-email-send')->name('profile.email.store');
    Route::get('/profile/email/verify', [ProfileEmailController::class, 'verifyForm'])->name('profile.email.verify');
    Route::post('/profile/email/verify', [ProfileEmailController::class, 'verify'])->middleware('throttle:10,1,profile-email-verify')->name('profile.email.confirm');
    Route::get('/profile/email/merge', [ProfileEmailController::class, 'mergeForm'])->name('profile.email.merge');
    Route::post('/profile/email/merge', [ProfileEmailController::class, 'merge'])->middleware('throttle:5,1,account-merge')->name('profile.email.merge.confirm');
});
