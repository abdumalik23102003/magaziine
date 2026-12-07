<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Sekin tashqi chaqiruvlar (Telegram xabarlari) foydalanuvchi javobni olgandan keyin bajariladi:
 * kuryer yoki kassir tugmani bosganda sahifa Telegram API ni kutib qolmaydi.
 * Konsolda (artisan, navbat, testlar) javob yo'q, shuning uchun darhol bajariladi.
 */
final class AfterResponse
{
    public static function run(callable $callback, string $context = 'after-response task'): void
    {
        $safe = static function () use ($callback, $context): void {
            try {
                $callback();
            } catch (Throwable $e) {
                Log::warning($context.' failed: '.$e::class);
            }
        };

        if (app()->runningInConsole()) {
            $safe();

            return;
        }

        defer($safe, always: true);
    }
}
