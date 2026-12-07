<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Admin panel bitta tilda (config('app.admin_locale'), odatda uz): menyu, Filament matnlari va lang/ fayllari aralashmaydi. */
class SetAdminLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale((string) config('app.admin_locale', 'uz'));

        return $next($request);
    }
}
