<?php

namespace App\Support;

use Illuminate\Http\Request;

/** QA (test rejimi) holatini o'qish yordamchilari. Hamma narsa config/qa.php bayrog'i ortida. */
final class Qa
{
    public static function enabled(): bool
    {
        if (! (bool) config('qa.enabled')) {
            return false;
        }

        return ! app()->isProduction() || (bool) config('qa.allow_production');
    }

    /** Kuryer o'z buyurtmasini olishi mumkinmi (faqat test uchun, productionda doim yo'q). */
    public static function allowsOwnOrders(): bool
    {
        return (bool) config('qa.allow_own_orders') && ! app()->isProduction();
    }

    /** Sessiyada QA kirishi bor va joriy foydalanuvchi aynan shu odam. */
    public static function active(Request $request): bool
    {
        if (! self::enabled() || ! $request->hasSession()) {
            return false;
        }

        $id = $request->session()->get('qa.as_user_id');

        return $id !== null && (int) $request->user()?->getKey() === (int) $id;
    }

    /** Qizil lenta ko'rinadimi (joriy so'rov sessiyasi bo'yicha). */
    public static function bannerVisible(): bool
    {
        return self::enabled() && self::active(request());
    }

    /** Kirishni boshlagan admin (audit va lenta uchun; bir martalik havola orqali kirganda ham bor). */
    public static function adminId(): ?int
    {
        if (! self::enabled() || ! request()->hasSession()) {
            return null;
        }

        $id = request()->session()->get('qa.admin_id');

        return $id === null ? null : (int) $id;
    }

    /** Parolsiz qaytariladigan admin (faqat adminning o'z brauzerida "Chiqish" uchun). */
    public static function impersonatorId(): ?int
    {
        if (! self::enabled() || ! request()->hasSession()) {
            return null;
        }

        $id = request()->session()->get('qa.impersonator_id');

        return $id === null ? null : (int) $id;
    }
}
