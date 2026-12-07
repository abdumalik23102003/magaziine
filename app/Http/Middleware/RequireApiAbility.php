<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** `api.ability:courier,staff`: token shu ruxsatlardan kamida bittasiga ega bo'lishi kerak. */
class RequireApiAbility
{
    public function handle(Request $request, Closure $next, string ...$abilities): Response
    {
        $token = $request->attributes->get('api_token');

        abort_unless($token !== null && collect($abilities)->contains(fn (string $ability): bool => $token->can($ability)), 403, __('This token cannot perform this action.'));

        return $next($request);
    }
}
