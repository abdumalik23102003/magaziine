<?php

use App\Http\Controllers\TelegramAccountController;
use Illuminate\Support\Facades\Route;

// Botdagi "Saytni ochish" havolasi (bir martalik).
Route::get('telegram/login/{token}', [TelegramAccountController::class, 'showLogin'])
    ->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:30,1,tg-login')->name('telegram.login');
Route::post('telegram/login/{token}', [TelegramAccountController::class, 'login'])
    ->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:10,1,tg-login-post')->name('telegram.login.store');

Route::middleware('auth')->prefix('settings/telegram')->name('settings.telegram.')->group(function () {
    Route::post('/', [TelegramAccountController::class, 'connect'])->middleware('throttle:10,1,tg-connect')->name('connect');
    Route::put('/', [TelegramAccountController::class, 'update'])->name('update');
    Route::delete('/', [TelegramAccountController::class, 'disconnect'])->name('disconnect');
});
