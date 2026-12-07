<?php

namespace App\Http\Middleware;

use App\Support\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Til tartibi: foydalanuvchi o'zi tanlagan til (users.locale), mehmonning sessiyadagi tanlovi, bo'lmasa Sozlamalardagi umumiy interfeys tili. */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $sessionLocale = $request->hasSession() ? $request->session()->get('locale') : null;

        app()->setLocale(self::resolve($request->user()?->locale ?? (is_string($sessionLocale) ? $sessionLocale : null)));

        return $next($request);
    }

    public static function resolve(?string $userLocale): string
    {
        return Settings::supported($userLocale) ?? Settings::locale();
    }
}
