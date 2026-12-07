<?php

namespace App\Http\Middleware;

use App\Support\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Til tartibi: foydalanuvchi o'zi tanlagan til (users.locale), bo'lmasa Sozlamalardagi umumiy interfeys tili. */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale(self::resolve($request->user()?->locale));

        return $next($request);
    }

    public static function resolve(?string $userLocale): string
    {
        return Settings::supported($userLocale) ?? Settings::locale();
    }
}
