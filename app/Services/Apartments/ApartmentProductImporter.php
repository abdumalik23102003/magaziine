<?php

namespace App\Services\Apartments;

use App\Models\Apartment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Money;

/** Excel/CSV qatorlaridan punktga mahsulot, qoldiq va narx yuklaydi. Xato qatorlar o'tkazib yuboriladi, qolgani bajariladi. */
class ApartmentProductImporter
{
    /**
     * @param  list<array<string, string>>  $rows
     * @return array{added: int, updated: int, errors: list<string>}
     */
    public function import(Apartment $apartment, array $rows): array
    {
        $result = ['added' => 0, 'updated' => 0, 'errors' => []];

        foreach ($rows as $i => $row) {
            $line = $i + 2;
            $problem = null;
            $productId = $this->productId($row, $problem);
            $stock = $this->number($row['stock'] ?? '', 'stock', integer: true, error: $problem);
            $price = $this->number($row['price'] ?? '', 'price', integer: false, error: $problem);

            if ($problem !== null || $productId === null) {
                $result['errors'][] = __('Qator :line', ['line' => $line]).': '.($problem ?? __('mahsulot aniqlanmadi'));

                continue;
            }

            $values = ['stock' => $stock, 'price' => $price !== null ? Money::roundSom($price) : null];

            if ($apartment->products()->whereKey($productId)->exists()) {
                $apartment->products()->updateExistingPivot($productId, $values);
                $result['updated']++;
            } else {
                $apartment->products()->attach($productId, $values);
                $result['added']++;
            }
        }

        return $result;
    }

    /**
     * @param  array<string, string>  $row
     */
    private function productId(array $row, ?string &$problem): ?int
    {
        $sku = $row['sku'] ?? '';
        $name = $row['name'] ?? '';

        if ($sku !== '') {
            $variant = ProductVariant::query()->where('sku', $sku)->first();

            if ($variant === null) {
                $problem = "sku \"{$sku}\" topilmadi";

                return null;
            }

            return (int) $variant->product_id;
        }

        if ($name === '') {
            $problem = __('sku yoki name kerak');

            return null;
        }

        $ids = Product::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->pluck('id');

        if ($ids->count() !== 1) {
            $problem = $ids->isEmpty() ? "\"{$name}\" nomli mahsulot topilmadi" : "\"{$name}\" nomi bir necha mahsulotda bor, sku ishlating";

            return null;
        }

        return (int) $ids->first();
    }

    private function number(string $value, string $field, bool $integer, ?string &$error): int|float|null
    {
        $value = str_replace([' ', ','], ['', '.'], trim($value));

        if ($value === '') {
            return null;
        }

        if (! is_numeric($value) || (float) $value < 0 || ($integer && floor((float) $value) !== (float) $value)) {
            $error = "{$field} noto'g'ri (\"{$value}\")";

            return null;
        }

        return $integer ? (int) $value : (float) $value;
    }
}
