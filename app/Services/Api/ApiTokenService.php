<?php

namespace App\Services\Api;

use App\Enums\UserRole;
use App\Models\ApiToken;
use App\Models\User;
use App\Services\Apartments\ApartmentContext;
use Illuminate\Support\Str;

/**
 * API tokenlari: ochiq qiymat "{id}|{40 belgi}" ko'rinishida bir marta beriladi, bazada faqat hash.
 * Ruxsatlar (abilities) foydalanuvchi roli va punktlaridan hisoblanadi:
 * customer | courier | partner | staff | admin | moderator | operator | apartment:{id} (xodim) | apartment:* (admin).
 */
class ApiTokenService
{
    public function __construct(private ApartmentContext $apartments) {}

    /**
     * @return array{token: string, model: ApiToken}
     */
    public function issue(User $user, string $name = 'api'): array
    {
        $secret = Str::random(40);

        $model = ApiToken::query()->create([
            'user_id' => $user->id,
            'name' => Str::limit($name, 80, ''),
            'token_hash' => hash('sha256', $secret),
            'abilities' => $this->abilitiesFor($user),
            'expires_at' => now()->addDays((int) config('api.token_days', 30)),
        ]);

        return ['token' => $model->id.'|'.$secret, 'model' => $model];
    }

    /** Ochiq tokenni topadi; noto'g'ri, muddati o'tgan yoki foydalanuvchisi o'chirilgan bo'lsa null. */
    public function find(string $plain): ?ApiToken
    {
        [$id, $secret] = array_pad(explode('|', $plain, 2), 2, '');

        if (! ctype_digit($id) || $secret === '') {
            return null;
        }

        $token = ApiToken::query()->with('user')->find((int) $id);

        if ($token === null || ! hash_equals($token->token_hash, hash('sha256', $secret)) || $token->isExpired() || ! $token->user?->is_active) {
            return null;
        }

        return $token;
    }

    public function revoke(ApiToken $token): void
    {
        $token->delete();
    }

    /**
     * @return list<string>
     */
    public function abilitiesFor(User $user): array
    {
        $abilities = [];

        if ($user->hasRole(UserRole::Customer)) {
            $abilities[] = 'customer';
        }

        if ($user->isCourier()) {
            $abilities[] = 'courier';
        }

        if ($user->hasRole(UserRole::Partner)) {
            $abilities[] = 'partner';
        }

        if ($user->isStaff()) {
            $abilities[] = 'staff';
            $abilities[] = $user->role->value;
            $abilities = [...$abilities, ...$this->apartmentAbilities($user)];
        }

        return array_values(array_unique($abilities));
    }

    /**
     * @return list<string>
     */
    private function apartmentAbilities(User $user): array
    {
        if ($user->isAdmin()) {
            return ['apartment:*'];
        }

        return array_map(fn (int $id): string => 'apartment:'.$id, $this->apartments->staffApartmentIds($user));
    }
}
