<?php

namespace App\Http\Middleware;

use App\Support\Qa;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kuryer Mini App (/courier) faqat Telegram orqali kirgan FAOL kuryerga ochiladi.
 * Kirmagan foydalanuvchi mavjud tma.login ga yo'naltiriladi (initData tekshiruvi o'sha yerda).
 * Har so'rovda kuryer holati qayta o'qiladi: bloklangan kuryer darhol chiqib ketadi.
 */
class EnsureCourier
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->telegram_id === null && ! Qa::active($request)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => __('Open the courier app from Telegram.')], 401);
            }

            if ($request->isMethod('GET')) {
                $request->session()->put('tma.intended', $request->fullUrl());
            }

            return redirect()->route('tma.login');
        }

        // Kuryer ilovasi: foydalanuvchi tili, bo'lmasa umumiy interfeys tili.
        app()->setLocale(SetLocale::resolve($user->locale));

        // Har bir HTTP so'rovida kuryer holatini bazadan yangidan o'qiymiz.
        // Aks holda testlarda yoki qayta ishlatilgan User obyektida eski relation qolishi mumkin.
        $courier = $user->courier()->first();
        $user->setRelation('courier', $courier);

        if ($courier === null || ! $this->isActive($courier)) {
            return response()->view('courier.denied', ['blocked' => $courier !== null], 403);
        }

        $request->attributes->set('courier', $courier);

        return $next($request);
    }

    private function isActive(object $courier): bool
    {
        $status = $courier->status;
        $status = $status instanceof \BackedEnum ? $status->value : (string) $status;

        return $status === 'active';
    }
}
