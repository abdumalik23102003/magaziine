<?php

use App\Models\LoginCode;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Eski email kirish kodlarini (1 kundan eski) har kuni tozalaymiz.
Schedule::command('model:prune', ['--model' => [LoginCode::class]])->daily();

// Kuryerlarning smenadan tashqaridagi va eskirgan joylarini soatda bir o'chiramiz (maxfiylik).
Schedule::command('courier:purge-locations')->hourly();

// Staging: demo ma'lumotni har kuni qayta yaratish (DEMO_RESET_DAILY=true bo'lsa va DemoGuard ruxsat bersa).
Schedule::command('demo:fresh --force')->dailyAt('04:00')->when(fn (): bool => (bool) config('demo.reset_daily'));
