<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Product;
use App\Services\Orders\WishlistService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Sevimlilar. */
class WishlistController extends ApiController
{
    public function __construct(private WishlistService $wishlist) {}

    public function show(): JsonResponse
    {
        return $this->respond($this->wishlist->summary());
    }

    public function toggle(int $productId): JsonResponse
    {
        $product = Product::query()->find($productId);

        if ($product === null || ! $product->isVisible()) {
            throw new NotFoundHttpException(__('Product not found.'));
        }

        return $this->respond(['added' => $this->wishlist->toggle($product)]);
    }

    public function remove(int $productId): JsonResponse
    {
        $this->wishlist->remove($productId);

        return $this->respond(['removed' => true]);
    }
}
