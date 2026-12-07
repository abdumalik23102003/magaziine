<?php

namespace App\Services\Catalog;

use App\Services\Apartments\ApartmentSelection;
use App\Models\Apartment;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Support\ProductSorting;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** Katalog so'rovi: kategoriya, brend, qidiruv, chegirma, punkt va saralash. API va boshqa mijozlar uchun yagona joy. */
class ProductCatalog
{
    /**
     * @param  array{category?: mixed, brand?: mixed, q?: mixed, discounted?: mixed, sort?: mixed, apartment_id?: mixed}  $filters
     * @return LengthAwarePaginator<int, Product>
     */
    public function paginate(array $filters, int $perPage, ?User $user = null): LengthAwarePaginator
    {
        $query = Product::query()->active()->forCard()->with(['brand', 'unit'])->has('activeVariants');

        $category = is_string($filters['category'] ?? null) ? Category::query()->where('slug', $filters['category'])->first() : null;
        if ($category) {
            $query->whereIn('category_id', $category->branchIds());
        }

        $brand = is_string($filters['brand'] ?? null) ? Brand::query()->active()->where('slug', $filters['brand'])->first() : null;
        if ($brand) {
            $query->where('brand_id', $brand->id);
        }

        $search = is_string($filters['q'] ?? null) ? Str::of($filters['q'])->squish()->limit(100, '')->toString() : '';
        if ($search !== '') {
            $query->where(fn (Builder $where) => $where
                ->where('name', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%"));
        }

        if (filter_var($filters['discounted'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->whereHas('activeVariants', fn (Builder $variants) => $variants->where('discount_percentage', '>', 0));
        }

        $apartment = $this->apartment($filters['apartment_id'] ?? null, $user);
        if ($apartment !== null) {
            $query->atApartment($apartment);
        }

        ProductSorting::apply($query, ProductSorting::resolve($filters['sort'] ?? null));

        return $query->paginate($perPage)->withQueryString();
    }

    public function find(string $slug): ?Product
    {
        return Product::query()->active()->has('activeVariants')
            ->with(['category', 'brand', 'unit', 'images', 'mainImage', 'activeVariants'])
            ->where('slug', $slug)->first();
    }

    private function apartment(mixed $id, ?User $user): ?Apartment
    {
        $selection = app(ApartmentSelection::class);

        if (is_numeric($id) && $selection->options()->contains('id', (int) $id)) {
            return $selection->options()->firstWhere('id', (int) $id);
        }

        return $selection->current($user);
    }
}
