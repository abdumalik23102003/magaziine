<?php

namespace App\Services\Apartments;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Koordinatadan qisqa joy nomi ("Chicago, IL") beradi. Provayder: OSM Nominatim. */
class LocationService
{
    public function shortName(float $lat, float $lng): ?string
    {
        $key = sprintf('location:%s:%s', number_format($lat, 2, '.', ''), number_format($lng, 2, '.', ''));

        $cached = Cache::get($key);
        if (is_string($cached)) {
            return $cached;
        }

        $name = $this->lookup($lat, $lng);

        if ($name !== null) {
            Cache::put($key, $name, config('location.cache_ttl'));
        }

        return $name;
    }

    /**
     * IP manzil bo'yicha taxminiy shahar (provayder: GeoJS). Aniqligi shahar darajasida, VPN yoqilgan bo'lsa
     * VPN joylashuvi chiqadi.
     */
    public function fromIp(?string $ip): ?string
    {
        $base = rtrim((string) config('location.ip_url'), '/');

        if ($base === '') {
            return null;
        }

        $public = filter_var((string) $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;

        // Lokal ishlatishda so'rov Docker yoki localhost manzilidan keladi: provayder tashqi IP ni o'zi aniqlaydi.
        // Serverda esa bu server joylashuvini ko'rsatib qo'yardi, shuning uchun faqat local muhitda.
        if (! $public && ! app()->environment('local', 'testing')) {
            return null;
        }

        $key = $public ? 'location:ip:'.md5((string) $ip) : null;
        $cached = $key ? Cache::get($key) : null;

        if (is_string($cached)) {
            return $cached;
        }

        try {
            $response = Http::acceptJson()->timeout(5)->get($public ? "{$base}/{$ip}.json" : "{$base}.json");
        } catch (ConnectionException) {
            Log::warning('IP location lookup failed: could not connect.');

            return null;
        }

        if (! $response->successful()) {
            Log::warning('IP location lookup failed.', ['status' => $response->status()]);

            return null;
        }

        $name = $this->shorten(array_filter([
            'city' => $response->json('city'),
            'state' => $response->json('region'),
            'country' => $response->json('country'),
            'country_code' => $response->json('country_code'),
        ]));

        if ($key && $name !== null) {
            Cache::put($key, $name, 3600);
        }

        return $name;
    }

    private function lookup(float $lat, float $lng): ?string
    {
        try {
            $response = Http::withHeaders(['User-Agent' => config('location.user_agent')])
                ->acceptJson()
                ->timeout(5)
                ->get(config('location.nominatim_url'), [
                    'format' => 'jsonv2',
                    'lat' => $lat,
                    'lon' => $lng,
                    'zoom' => 10,
                    'addressdetails' => 1,
                    'accept-language' => 'en',
                ]);
        } catch (ConnectionException) {
            Log::warning('Location lookup failed: could not connect. Run: php artisan location:check');

            return null;
        }

        if (! $response->successful()) {
            Log::warning('Location lookup failed.', ['status' => $response->status()]);

            return null;
        }

        $address = $response->json('address');

        return is_array($address) ? $this->shorten($address) : null;
    }

    /** @param array<string, mixed> $address */
    public function shorten(array $address): ?string
    {
        $place = $address['city'] ?? $address['town'] ?? $address['village']
            ?? $address['municipality'] ?? $address['suburb'] ?? $address['county']
            ?? $address['state'] ?? $address['country'] ?? null;

        if (! is_string($place) || $place === '') {
            return null;
        }

        $country = isset($address['country_code']) ? strtolower((string) $address['country_code']) : null;
        $region = null;

        if ($country !== null && in_array($country, config('location.region_code_countries'), true)) {
            $iso = $address['ISO3166-2-lvl4'] ?? null;
            if (is_string($iso) && str_contains($iso, '-')) {
                $region = Str::after($iso, '-');
            }
        }

        $region ??= $country !== null ? strtoupper($country) : null;

        $label = $region !== null && $region !== '' && $region !== $place
            ? $place.', '.$region
            : $place;

        return Str::limit($label, config('location.label_max'), '…');
    }
}
