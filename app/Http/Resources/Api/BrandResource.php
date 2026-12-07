<?php

namespace App\Http\Resources\Api;

use App\Models\Brand;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Brand */
class BrandResource extends JsonResource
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
            'tagline' => $this->tagline,
            'logo' => $this->logo_url,
            'cover' => $this->cover_url,
            'is_featured' => (bool) $this->is_featured,
        ];
    }
}
