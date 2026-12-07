<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\Api\ApartmentResource;
use App\Http\Resources\Api\BrandResource;
use App\Http\Resources\Api\CategoryResource;
use App\Http\Resources\Api\ProductResource;
use App\Models\Brand;
use App\Models\Category;
use App\Services\Apartments\ApartmentSelection;
use App\Services\Catalog\ProductCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Ochiq katalog: kategoriyalar, brendlar, mahsulotlar, punktlar. Token shart emas (bo'lsa, mijoz pini hisobga olinadi). */
class CatalogController extends ApiController
{
    public function categories(): AnonymousResourceCollection
    {
        return CategoryResource::collection(Category::query()->roots()->with('children')->orderBy('name')->get());
    }

    public function brands(): AnonymousResourceCollection
    {
        return BrandResource::collection(Brand::query()->active()->ordered()->get());
    }

    public function products(Request $request, ProductCatalog $catalog): AnonymousResourceCollection
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:120'],
            'brand' => ['nullable', 'string', 'max:120'],
            'sort' => ['nullable', 'string', 'max:20'],
            'discounted' => ['nullable', 'boolean'],
            'apartment_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1'],
        ]);

        return ProductResource::collection($catalog->paginate($request->query(), $this->perPage($request), $request->user()));
    }

    public function product(string $slug, ProductCatalog $catalog): JsonResponse
    {
        $product = $catalog->find($slug) ?? throw new NotFoundHttpException(__('Product not found.'));

        return $this->respond((new ProductResource($product))->resolve());
    }

    public function apartments(ApartmentSelection $selection): AnonymousResourceCollection
    {
        return ApartmentResource::collection($selection->options());
    }
}
