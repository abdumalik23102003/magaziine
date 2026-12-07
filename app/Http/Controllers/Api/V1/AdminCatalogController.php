<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\Api\BrandResource;
use App\Http\Resources\Api\CategoryResource;
use App\Http\Resources\Api\ProductResource;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Admin CRUD (ruxsat: admin): kategoriya, brend, mahsulot (variantlar bilan). */
class AdminCatalogController extends ApiController
{
    public function categories(): AnonymousResourceCollection
    {
        return CategoryResource::collection(Category::query()->orderBy('name')->get());
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:140', 'unique:categories,slug'],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
        ]);

        $category = Category::query()->create(['name' => $data['name'], 'slug' => $data['slug'] ?? Str::slug($data['name']), 'parent_id' => $data['parent_id'] ?? null]);

        return $this->respond((new CategoryResource($category))->resolve(), 201);
    }

    public function updateCategory(Request $request, int $category): JsonResponse
    {
        $found = Category::query()->findOrFail($category);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'slug' => ['sometimes', 'required', 'string', 'max:140', Rule::unique('categories', 'slug')->ignore($found->id)],
            'parent_id' => ['sometimes', 'nullable', 'integer', 'exists:categories,id', 'not_in:'.$found->id],
        ]);

        $found->update($data);

        return $this->respond((new CategoryResource($found->refresh()))->resolve());
    }

    public function destroyCategory(int $category): JsonResponse
    {
        $found = Category::query()->findOrFail($category);

        if ($found->products()->exists() || $found->children()->exists()) {
            throw ValidationException::withMessages(['category' => __('The category has products or sub-categories.')]);
        }

        $found->delete();

        return $this->respond(['deleted' => true]);
    }

    public function brands(): AnonymousResourceCollection
    {
        return BrandResource::collection(Brand::query()->orderBy('name')->get());
    }

    public function storeBrand(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:140', 'unique:brands,slug'],
            'tagline' => ['nullable', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_featured' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $brand = Brand::query()->create($data + ['slug' => Str::slug($data['name'])]);

        return $this->respond((new BrandResource($brand))->resolve(), 201);
    }

    public function updateBrand(Request $request, int $brand): JsonResponse
    {
        $found = Brand::query()->findOrFail($brand);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'slug' => ['sometimes', 'required', 'string', 'max:140', Rule::unique('brands', 'slug')->ignore($found->id)],
            'tagline' => ['sometimes', 'nullable', 'string', 'max:160'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'is_featured' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $found->update($data);

        return $this->respond((new BrandResource($found->refresh()))->resolve());
    }

    public function destroyBrand(int $brand): JsonResponse
    {
        $found = Brand::query()->findOrFail($brand);

        if ($found->products()->exists()) {
            throw ValidationException::withMessages(['brand' => __('The brand still has products.')]);
        }

        $found->delete();

        return $this->respond(['deleted' => true]);
    }

    public function products(Request $request): AnonymousResourceCollection
    {
        return ProductResource::collection(Product::query()->with(['category', 'brand', 'unit', 'mainImage', 'activeVariants'])->latest('id')->paginate($this->perPage($request)));
    }

    public function storeProduct(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'slug' => ['nullable', 'string', 'max:180', 'unique:products,slug'],
            'description' => ['nullable', 'string', 'max:5000'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'brand_id' => ['required', 'integer', 'exists:brands,id'],
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'is_active' => ['nullable', 'boolean'],
            'variants' => ['required', 'array', 'min:1', 'max:20'],
            'variants.*.name' => ['required', 'string', 'max:80'],
            'variants.*.sku' => ['required', 'string', 'max:64', 'distinct', 'unique:product_variants,sku'],
            'variants.*.price' => ['required', 'numeric', 'min:0'],
            'variants.*.discount_percentage' => ['nullable', 'integer', 'between:0,100'],
            'variants.*.stock' => ['required', 'numeric', 'min:0'],
        ]);

        $variants = $data['variants'];
        unset($data['variants']);

        $product = Product::query()->create($data + ['slug' => Str::slug($data['name']).'-'.Str::lower(Str::random(4)), 'is_active' => $data['is_active'] ?? true]);

        foreach ($variants as $variant) {
            $product->variants()->create($variant + ['is_active' => true]);
        }

        return $this->respond((new ProductResource($product->load(['category', 'brand', 'unit', 'activeVariants'])))->resolve($request), 201);
    }

    public function updateProduct(Request $request, int $product): JsonResponse
    {
        $found = Product::query()->findOrFail($product);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:160'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'category_id' => ['sometimes', 'integer', 'exists:categories,id'],
            'brand_id' => ['sometimes', 'integer', 'exists:brands,id'],
            'unit_id' => ['sometimes', 'integer', 'exists:units,id'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $found->update($data);

        return $this->respond((new ProductResource($found->refresh()->load(['category', 'brand', 'unit', 'activeVariants'])))->resolve($request));
    }

    public function updateVariant(Request $request, int $product, int $variant): JsonResponse
    {
        $found = Product::query()->findOrFail($product)->variants()->findOrFail($variant);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:80'],
            'price' => ['sometimes', 'numeric', 'min:0'],
            'discount_percentage' => ['sometimes', 'nullable', 'integer', 'between:0,100'],
            'stock' => ['sometimes', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $found->update($data);

        return $this->respond((new ProductResource(Product::query()->with(['category', 'brand', 'unit', 'activeVariants'])->findOrFail($product)))->resolve($request));
    }

    public function destroyProduct(int $product): JsonResponse
    {
        Product::query()->findOrFail($product)->update(['is_active' => false]);

        return $this->respond(['archived' => true]);
    }
}
