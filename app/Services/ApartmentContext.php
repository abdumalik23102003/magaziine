<?php

namespace App\Services;

use App\Models\Apartment;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Joriy nuqta (TZ 2.2).
 * - Xodim: sessiyada tanlangan (ruxsat etilganlardan), bo'lmasa birinchi biriktirilgani.
 * - Mijoz: users.apartment_id, bo'lmasa Asosiy apartment.
 * Ko'rinish chegarasi (restrictedIds): admin, konsol/navbat va nuqtasiz xodim cheklanmaydi (xavfsiz zaxira).
 */
class ApartmentContext
{
    public const SESSION_KEY = 'apartment_id';

    /** Foydalanuvchi xodim bo'lsa biriktirilgan nuqtalar ID si. @return list<int> */
    public function staffApartmentIds(?User $user): array
    {
        if (! $user || ! $user->isStaff()) {
            return [];
        }

        return DB::table('apartment_user')->where('user_id', $user->id)->pluck('apartment_id')
            ->map(fn ($id) => (int) $id)->all();
    }

    /** null = cheklov yo'q. @return list<int>|null */
    public function restrictedIds(?User $user = null): ?array
    {
        $user ??= Auth::user();
        if (! $user instanceof User || $user->isAdmin() || ! $user->isStaff()) {
            return null;
        }

        $ids = $this->staffApartmentIds($user);

        return $ids === [] ? null : $ids;
    }

    public function current(?User $user = null): ?Apartment
    {
        $user ??= Auth::user();

        if ($user instanceof User && $user->isStaff()) {
            $allowed = $user->isAdmin() ? null : $this->staffApartmentIds($user);
            $picked = (int) (session()->get(self::SESSION_KEY) ?? 0);

            if ($picked > 0 && ($allowed === null || in_array($picked, $allowed, true))) {
                $found = Apartment::query()->find($picked);
                if ($found) {
                    return $found;
                }
            }

            if ($allowed) {
                return Apartment::query()->find($allowed[0]) ?? Apartment::main();
            }

            return Apartment::main();
        }

        if ($user instanceof User && $user->apartment_id) {
            return Apartment::query()->find($user->apartment_id) ?? Apartment::main();
        }

        return Apartment::main();
    }

    /** Xodim ish nuqtasini almashtiradi (faqat o'ziga ruxsat etilganidan). */
    public function select(User $user, int $apartmentId): bool
    {
        if (! $user->isStaff()) {
            return false;
        }
        if (! $user->isAdmin() && ! in_array($apartmentId, $this->staffApartmentIds($user), true)) {
            return false;
        }
        if (! Apartment::query()->whereKey($apartmentId)->exists()) {
            return false;
        }

        session()->put(self::SESSION_KEY, $apartmentId);

        return true;
    }
}
