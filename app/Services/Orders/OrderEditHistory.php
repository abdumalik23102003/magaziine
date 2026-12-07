<?php

namespace App\Services\Orders;

use App\Models\Order;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mijozga ko'rinadigan o'zgarishlar tarixi (order_edit_logs jadvalidan).
 * Jadval ustunlari tekshiriladi: mavjud ustundan matn yig'iladi, `reason` mijozga ko'rsatilmaydi.
 */
class OrderEditHistory
{
    /** Matn shu ustunlardan birinchi to'ldirilganidan olinadi. */
    private const TEXT_COLUMNS = ['summary', 'description', 'message', 'action', 'type'];

    /** @return Collection<int, array{at: Carbon, text: string}> */
    public function for(Order $order): Collection
    {
        if (! Schema::hasTable('order_edit_logs') || ! Schema::hasColumn('order_edit_logs', 'order_id')) {
            return collect();
        }

        return DB::table('order_edit_logs')
            ->where('order_id', $order->id)
            ->orderBy('id')
            ->get()
            ->map(function (object $row): array {
                $data = (array) $row;

                return [
                    'at' => isset($data['created_at']) ? Carbon::parse($data['created_at']) : Carbon::now(),
                    'text' => $this->text($data),
                ];
            })
            ->values();
    }

    /** @param  array<string, mixed>  $row */
    private function text(array $row): string
    {
        foreach (self::TEXT_COLUMNS as $column) {
            if (is_string($row[$column] ?? null) && trim($row[$column]) !== '') {
                $text = trim($row[$column]);

                return isset($row['field']) && is_string($row['field']) && $row['field'] !== ''
                    ? $text.' ('.$row['field'].')'
                    : $text;
            }
        }

        return is_string($row['field'] ?? null) && $row['field'] !== '' ? __('Changed: :field', ['field' => $row['field']]) : __('Order changed');
    }
}
