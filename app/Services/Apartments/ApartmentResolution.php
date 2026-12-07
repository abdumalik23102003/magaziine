<?php

namespace App\Services\Apartments;

use App\Models\Apartment;
use App\Services\Routing\RouteResult;

/** ApartmentResolver natijasi: punkt + yo'l, yoki xato sababi (no_location | no_apartment | out_of_radius | no_apartment_has_all). */
final class ApartmentResolution
{
    /** @param  list<int>  $missingVariantIds */
    public function __construct(
        public readonly ?Apartment $apartment,
        public readonly ?RouteResult $route,
        public readonly ?string $error = null,
        public readonly array $missingVariantIds = [],
    ) {}

    public function ok(): bool
    {
        return $this->apartment !== null && $this->error === null;
    }
}
