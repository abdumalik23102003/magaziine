<?php

namespace App\Services\Apartments;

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

    /**
     * Ko'rinish chegarasi. null = cheklov yo'q (admin "Hamma punkt" rejimida, konsol, nuqtasiz xodim).
     * Xodim tanlagan punkt bo'lsa (ruxsat etilganlardan) faqat shu punkt.
     *
     * @return list<int>|null
     */
    public function restrictedIds(?User $user = null): ?array
    {
        $user ??= Auth::user();
        if (! $user instanceof User || ! $user->isStaff()) {
            return null;
        }

        $allowed = $user->isAdmin() ? null : $this->staffApartmentIds($user);
        if ($allowed === []) {
            return null;
        }

        $picked = $this->pickedId();
        if ($picked > 0 && ($allowed === null || in_array($picked, $allowed, true))) {
            return [$picked];
        }

        return $allowed;
    }

    /** Xodim tanlagan punkt ID si; 0 = "Hamma punkt". */
    public function pickedId(): int
    {
        try {
            return (int) (session()->get(self::SESSION_KEY) ?? 0);
        } catch (\Throwable) {
            return 0;
        }
    }

    /** "Hamma punkt" rejimiga qaytish. */
    public function clear(): void
    {
        session()->forget(self::SESSION_KEY);
    }

    /**
     * Xodim almashtira oladigan punktlar (admin: hammasi).
     *
     * @return array<int, string> id => nom
     */
    public function switchableFor(User $user): array
    {
        if (! $user->isStaff()) {
            return [];
        }

        $query = Apartment::query()->orderBy('name');
        if (! $user->isAdmin()) {
            $query->whereIn('id', $this->staffApartmentIds($user));
        }

        return $query->pluck('name', 'id')->all();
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
