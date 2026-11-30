<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Buyurtma manzili matni: sayt, Mini App va bot bir xil ko'rinishda saqlaydi. */
final class DeliveryAddress
{
    /**
     * Shahar ALOHIDA oxirida qoladi: hamkor panelidagi "City" ustuni (OrderItemResource)
     * manzilning oxirgi ", " dan keyingi qismini shahar deb oladi.
     *
     * @param  array<string, mixed>  $data
     */
    public static function format(array $data): string
    {
        $head = collect([
            trim($data['address'].' '.($data['house_number'] ?? '')),
            $data['apartment'] ?? null,
            ! empty($data['entrance']) ? 'entrance '.$data['entrance'] : null,
            ! empty($data['floor']) ? 'floor '.$data['floor'] : null,
            $data['district'] ?? null,
        ])->filter()->implode(', ');

        $tail = ', '.$data['city'];

        return Str::limit($head, 255 - mb_strlen($tail), '').$tail;
    }
}
