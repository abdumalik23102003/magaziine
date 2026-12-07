<?php

namespace App\Http\Middleware;

use App\Services\Apartments\ApartmentContext;
use App\Services\Api\ApiTokenService;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Authorization: Bearer {id}|{secret}" ni tekshiradi va foydalanuvchini joriy so'rovga o'rnatadi (sessiyasiz).
 * Xodim "X-Apartment-Id" sarlavhasi bilan ro'yxatlarni bitta punktga toraytirishi mumkin (faqat o'ziga ruxsat etilganini).
 */
class AuthenticateApiToken
{
    public function __construct(private ApiTokenService $tokens, private ApartmentContext $apartments) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken() ? $this->tokens->find((string) $request->bearerToken()) : null;

        if ($token === null) {
            throw new AuthenticationException;
        }

        $user = $token->user;
        Auth::setUser($user);
        $request->setUserResolver(fn () => $user);
        $request->attributes->set('api_token', $token);

        if ($token->last_used_at === null || $token->last_used_at->lt(now()->subMinute())) {
            $token->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        $this->applyLocale($request, (string) $user->locale);
        $this->applyApartment($request, $token->can('staff'));

        return $next($request);
    }

    private function applyLocale(Request $request, string $userLocale): void
    {
        $supported = (array) config('telegram.locales', ['uz', 'ru', 'en']);
        $preferred = (string) $request->getPreferredLanguage($supported);
        $locale = in_array($userLocale, $supported, true) ? $userLocale : $preferred;

        if (in_array($locale, $supported, true)) {
            app()->setLocale($locale);
        }
    }

    private function applyApartment(Request $request, bool $isStaff): void
    {
        $header = $request->header('X-Apartment-Id');

        if ($header === null || $header === '') {
            return;
        }

        abort_unless($isStaff, 403, 'Only staff can select an apartment.');

        if ($header === 'all') {
            $this->apartments->clear();

            return;
        }

        abort_unless(ctype_digit($header) && $this->apartments->select($request->user(), (int) $header), 403, 'This apartment is not available to you.');
    }
}
