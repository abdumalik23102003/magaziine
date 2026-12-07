<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\Orders\CartService;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Mijoz savati (token egasiniki). Summalar butun so'mda. */
class CartController extends ApiController
{
    public function __construct(private CartService $cart) {}

    public function show(): JsonResponse
    {
        return $this->respond($this->payload());
    }

    public function add(Request $request): JsonResponse
    {
        $data = $request->validate([
            'variant_id' => ['required', 'integer'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:'.CartService::MAX_QTY],
        ]);

        $this->cart->add((int) $data['variant_id'], (int) ($data['quantity'] ?? 1));

        return $this->respond($this->payload(), 201);
    }

    public function update(Request $request, int $variantId): JsonResponse
    {
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:0', 'max:'.CartService::MAX_QTY]]);

        $this->cart->set($variantId, (int) $data['quantity']);

        return $this->respond($this->payload());
    }

    public function remove(int $variantId): JsonResponse
    {
        $this->cart->remove($variantId);

        return $this->respond($this->payload());
    }

    public function clear(): JsonResponse
    {
        $this->cart->clear();

        return $this->respond($this->payload());
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        $summary = $this->cart->summary();

        return [
            'items' => array_map(fn (array $line): array => [
                'variant_id' => $line['id'],
                'product_id' => $line['product_id'],
                'name' => $line['name'],
                'variant' => $line['variant'],
                'image' => $line['img'],
                'unit' => $line['unit'],
                'price' => Money::roundSom($line['price']),
                'old_price' => $line['old_price'] === null ? null : Money::roundSom($line['old_price']),
                'quantity' => $line['qty'],
                'max_quantity' => $line['max'],
                'line_total' => Money::roundSom($line['line_total']),
            ], $summary['items']),
            'count' => $summary['count'],
            'subtotal' => Money::roundSom($summary['subtotal']),
            'tax' => Money::roundSom($summary['tax']),
            'total' => Money::roundSom($summary['total']),
            'free_delivery_from' => Money::roundSom($summary['free_from']),
            'currency' => 'UZS',
        ];
    }
}
