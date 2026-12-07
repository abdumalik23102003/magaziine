<?php

namespace App\Services\Apartments;

use App\Models\Apartment;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Mijozning punkt tanlovi (TZ TG.4): "Avtomatik" yoki aniq punkt. Sessiyada saqlanadi.
 * Avtomatik rejimda mijozning oxirgi lokatsiyasi (sessiya yoki oxirgi buyurtma pini) bo'yicha eng yaqin punkt olinadi;
 * lokatsiya yo'q yoki radiusdan tashqarida bo'lsa filtr qo'llanmaydi (hamma tovar ko'rinadi).
 */
class ApartmentSelection
{
    public const KEY = 'shop_apartment';

    public const PIN_KEY = 'shop_pin';

    public const AUTO = 'auto';

    public function __construct(private ApartmentResolver $resolver) {}

    /** Tanlash mumkin bo'lgan punktlar: faol va lokatsiyasi bor. @return Collection<int, Apartment> */
    public function options(): Collection
    {
        return Apartment::query()->where('is_active', true)->whereNotNull('lat')->whereNotNull('lng')->orderBy('name')->get();
    }

    /** 'auto' yoki punkt ID si. */
    public function chosen(): string|int
    {
        $value = session()->get(self::KEY);

        if ($value === null || $value === self::AUTO) {
            return self::AUTO;
        }

        $id = (int) $value;

        return $this->options()->contains('id', $id) ? $id : self::AUTO;
    }

    public function choose(mixed $value): bool
    {
        if ($value === null || $value === '' || $value === self::AUTO) {
            session()->put(self::KEY, self::AUTO);

            return true;
        }

        if (! is_numeric($value) || ! $this->options()->contains('id', (int) $value)) {
            return false;
        }

        session()->put(self::KEY, (int) $value);

        return true;
    }

    public function rememberPin(float $lat, float $lng): void
    {
        session()->put(self::PIN_KEY, ['lat' => $lat, 'lng' => $lng]);
    }

    /** @return array{lat: float, lng: float}|null */
    public function pin(?User $user): ?array
    {
        $saved = session()->get(self::PIN_KEY);

        if (is_array($saved) && isset($saved['lat'], $saved['lng']) && is_numeric($saved['lat']) && is_numeric($saved['lng'])) {
            return ['lat' => (float) $saved['lat'], 'lng' => (float) $saved['lng']];
        }

        $last = $user?->orders()->whereNotNull('delivery_lat')->whereNotNull('delivery_lng')->latest('id')->first(['delivery_lat', 'delivery_lng']);

        return $last ? ['lat' => (float) $last->delivery_lat, 'lng' => (float) $last->delivery_lng] : null;
    }

    /** Katalog filtri uchun punkt. null = filtr yo'q. */
    public function current(?User $user): ?Apartment
    {
        $chosen = $this->chosen();

        if (is_int($chosen)) {
            return $this->options()->firstWhere('id', $chosen);
        }

        $pin = $this->pin($user);

        return $pin ? $this->resolver->nearest($pin['lat'], $pin['lng']) : null;
    }
}
