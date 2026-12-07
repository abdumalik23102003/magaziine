<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Tizimga kirib bo'lgach faolsizlantirilgan foydalanuvchini darhol chiqarib yuboradi. */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->is('broadcasting/auth')) {
                abort(403, __('This account is disabled.'));
            }

            return redirect()->route('login')->withErrors(['email' => __('This account is disabled.')]);
        }

        return $next($request);
    }
}
