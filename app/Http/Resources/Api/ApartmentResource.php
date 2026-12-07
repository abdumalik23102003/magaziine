<?php

namespace App\Http\Resources\Api;

use App\Models\Apartment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Apartment */
class ApartmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'address' => $this->address,
            'lat' => (float) $this->lat,
            'lng' => (float) $this->lng,
            'radius_km' => (float) $this->radius_km,
            'timezone' => $this->timezone,
            'phone' => $this->phone,
            'is_active' => (bool) $this->is_active,
        ];
    }
}
