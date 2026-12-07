<?php

namespace App\Services\Orders;

use App\Services\Apartments\ApartmentResolution;
use App\Services\Apartments\ApartmentResolver;
use App\Services\Apartments\ApartmentSelection;
use App\Services\Geocoding\Geocoder;
use Throwable;

/**
 * Checkout uchun punkt aniqlash (TZ TG.5 va TG.7).
 * Tartib: pin -> (pin yo'q bo'lsa) manzildan geokodlash -> (baribir yo'q bo'lsa) mijoz qo'lda tanlagan punkt.
 * Hech bir punktning lokatsiyasi kiritilmagan bo'lsa hech narsa tekshirilmaydi (eski xatti-harakat saqlanadi).
 */
class CheckoutApartment
{
    public function __construct(
        private ApartmentResolver $resolver,
        private CartService $cart,
        private Geocoder $geocoder,
        private ApartmentSelection $selection,
    ) {}

    /** @return array{resolution: ApartmentResolution, lat: ?float, lng: ?float, source: string} */
    public function resolve(?float $lat, ?float $lng, ?string $address = null, ?int $chosenId = null): array
    {
        if (! $this->resolver->hasLocated()) {
            return $this->result(new ApartmentResolution(null, null, 'no_apartment'), $lat, $lng, 'none');
        }

        $items = $this->items();
        $chosen = $chosenId ? $this->selection->options()->firstWhere('id', $chosenId) : null;
        $source = 'pin';

        if (($lat === null || $lng === null) && $chosen === null) {
            [$lat, $lng] = $this->geocode($address);
            $source = 'geocoded';
        }

        if ($chosen !== null) {
            return $this->result($this->resolver->forApartment($chosen, $lat, $lng, $items), $lat, $lng, 'manual');
        }

        if ($lat === null || $lng === null) {
            return $this->result(new ApartmentResolution(null, null, 'no_location'), null, null, 'none');
        }

        return $this->result($this->resolver->forCart($lat, $lng, $items), $lat, $lng, $source);
    }

    /** Mijozga ko'rsatiladigan xato matni. */
    public function message(ApartmentResolution $resolution): string
    {
        $error = (string) $resolution->error;

        if ($error === 'no_apartment_has_all') {
            $names = collect($this->cart->summary()['items'])
                ->whereIn('id', $resolution->missingVariantIds)
                ->pluck('name')
                ->implode(', ');

            return (string) __('geo.error.no_apartment_has_all', ['items' => $names]);
        }

        return (string) __('geo.error.'.$error);
    }

    /** "Eng yaqin punkt: X, ~2.4 km, ~25 daqiqa" yoki xato matni. */
    public function line(ApartmentResolution $resolution): string
    {
        if (! $resolution->ok()) {
            return $this->message($resolution);
        }

        $name = $resolution->apartment->name;

        if ($resolution->route === null) {
            return (string) __('geo.checkout.chosen', ['name' => $name]);
        }

        return (string) __('geo.checkout.nearest', [
            'name' => $name,
            'km' => number_format($resolution->route->km(), 1, '.', ''),
            'min' => $resolution->route->minutes(),
        ]);
    }

    /** @return list<array{variant_id: int, quantity: int|float|string}> */
    private function items(): array
    {
        return array_map(
            fn (array $line): array => ['variant_id' => (int) $line['id'], 'quantity' => $line['qty']],
            $this->cart->summary()['items'],
        );
    }

    /** @return array{0: ?float, 1: ?float} */
    private function geocode(?string $address): array
    {
        if ($address === null || trim($address) === '') {
            return [null, null];
        }

        try {
            $found = array_values($this->geocoder->search($address));
        } catch (Throwable) {
            return [null, null];
        }

        return isset($found[0]) ? [$found[0]->lat, $found[0]->lng] : [null, null];
    }

    /** @return array{resolution: ApartmentResolution, lat: ?float, lng: ?float, source: string} */
    private function result(ApartmentResolution $resolution, ?float $lat, ?float $lng, string $source): array
    {
        return ['resolution' => $resolution, 'lat' => $lat, 'lng' => $lng, 'source' => $source];
    }
}
