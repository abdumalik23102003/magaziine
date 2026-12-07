<?php

namespace App\Http\Resources\Api;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Product */
class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'description' => $this->when($request->routeIs('api.products.show'), $this->description),
            'category' => $this->whenLoaded('category', fn () => $this->category ? ['id' => $this->category->id, 'name' => $this->category->name, 'slug' => $this->category->slug] : null),
            'brand' => $this->whenLoaded('brand', fn () => $this->brand ? ['id' => $this->brand->id, 'name' => $this->brand->name, 'slug' => $this->brand->slug] : null),
            'unit' => $this->whenLoaded('unit', fn () => $this->unit?->short_name),
            'image' => $this->mainImage?->url,
            'images' => $this->whenLoaded('images', fn () => $this->images->map(fn ($image): string => (string) $image->url)->values()),
            'variants' => $this->whenLoaded('activeVariants', fn () => $this->activeVariants->map(fn (ProductVariant $variant): array => $this->variant($variant))->values()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function variant(ProductVariant $variant): array
    {
        return [
            'id' => $variant->id,
            'sku' => $variant->sku,
            'name' => $variant->name,
            'price' => Money::roundSom($variant->price),
            'discount_percentage' => (int) $variant->discount_percentage,
            'final_price' => Money::roundSom($variant->final_price),
            'in_stock' => (float) $variant->stock >= 1,
            'stock' => (int) floor((float) $variant->stock),
        ];
    }
}
