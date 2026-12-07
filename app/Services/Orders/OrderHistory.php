<?php

namespace App\Services\Orders;

use App\Models\Order;
use App\Models\OrderEditLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Order 360 uchun yagona tarix: holat o'zgarishlari (order_status_logs), tarkib va ma'lumot
 * o'zgarishlari (order_edit_logs) va pul voqealari (olindi, tasdiqlandi) vaqt bo'yicha.
 */
class OrderHistory
{
    private const EDIT_TITLES = [
        'item_added' => "Mahsulot qo'shildi",
        'item_removed' => "Mahsulot o'chirildi",
        'item_quantity' => "Mahsulot soni o'zgardi",
        'details' => "Ma'lumot o'zgardi",
        'items_changed' => "Tarkib o'zgardi",
    ];

    private const FIELDS = [
        'customer_name' => 'Qabul qiluvchi',
        'phone' => 'Telefon',
        'note' => 'Izoh',
        'delivery_method' => 'Yetkazish usuli',
        'payment_method' => "To'lov usuli",
        'address' => 'Manzil',
        'delivery_city' => 'Shahar',
        'delivery_street' => "Ko'cha",
        'delivery_house_number' => 'Uy',
        'delivery_apartment' => 'Kvartira',
        'delivery_entrance' => 'Kirish',
        'delivery_floor' => 'Qavat',
        'delivery_district' => 'Tuman',
        'delivery_region' => 'Viloyat',
        'delivery_postcode' => 'Indeks',
        'delivery_lat' => 'Kenglik (pin)',
        'delivery_lng' => 'Uzunlik (pin)',
        'delivery_fee' => 'Yetkazish haqi',
    ];

    private const ACTORS = [
        'customer' => 'Mijoz',
        'courier' => 'Kuryer',
        'staff' => 'Xodim',
        'system' => 'Tizim',
    ];

    /** @return Collection<int, array{at: Carbon, kind: string, title: string, lines: list<string>, actor: ?string, reason: ?string}> */
    public function for(Order $order): Collection
    {
        $entries = collect();

        foreach ($order->statusLogs()->with('actor:id,name')->get() as $log) {
            $from = $log->fromStatus()?->getLabel();
            $to = $log->toStatus()?->getLabel() ?? (string) $log->to_status;

            $entries->push([
                'at' => Carbon::instance($log->created_at),
                'kind' => 'status',
                'title' => $from !== null ? $from.' → '.$to : $to,
                'lines' => filled($log->note) ? [(string) $log->note] : [],
                'actor' => $this->actor($log->actor?->name, $log->actor_type),
                'reason' => null,
            ]);
        }

        foreach ($order->editLogs()->with('actor:id,name')->get() as $log) {
            $entries->push([
                'at' => Carbon::instance($log->created_at),
                'kind' => 'edit',
                'title' => __(self::EDIT_TITLES[$log->action] ?? "Buyurtma o'zgardi"),
                'lines' => $this->lines($log),
                'actor' => $this->actor($log->actor?->name, $log->actor_type),
                'reason' => filled($log->reason) ? (string) $log->reason : null,
            ]);
        }

        if ($order->collected_at !== null) {
            $entries->push([
                'at' => Carbon::instance($order->collected_at),
                'kind' => 'money',
                'title' => __('Kuryer pul oldi'),
                'lines' => [(string) $order->collected_amount],
                'actor' => null,
                'reason' => null,
            ]);
        }

        if ($order->confirmed_at !== null) {
            $entries->push([
                'at' => Carbon::instance($order->confirmed_at),
                'kind' => 'money',
                'title' => __('Kassir summani tasdiqladi'),
                'lines' => [],
                'actor' => $order->confirmedBy?->name,
                'reason' => null,
            ]);
        }

        // PHP 8 saralashi barqaror: bir soniyadagi voqealar qo'shilish tartibida qoladi.
        return $entries->sortBy(fn (array $entry): int => $entry['at']->getTimestamp())->values();
    }

    /** @return list<string> */
    private function lines(OrderEditLog $log): array
    {
        $changes = (array) ($log->changes ?? []);
        $lines = [];

        foreach ((array) ($changes['ops'] ?? []) as $op) {
            $op = (array) $op;
            $name = trim((string) ($op['name'] ?? '').' / '.(string) ($op['variant'] ?? ''), ' /');

            $lines = [...$lines, ...match ($op['type'] ?? '') {
                'item_added' => [$name.' ×'.$this->text($op['quantity'] ?? '')],
                'item_removed' => [$name.' (−'.$this->text($op['quantity'] ?? '').')'],
                'item_quantity' => [$name.': '.$this->text($op['from'] ?? '').' → '.$this->text($op['to'] ?? '')],
                'details' => $this->fieldLines((array) ($op['fields'] ?? [])),
                default => [],
            }];
        }

        $from = (string) data_get($changes, 'totals.from.total_price', '');
        $to = (string) data_get($changes, 'totals.to.total_price', '');

        if ($from !== '' && $to !== '' && $from !== $to) {
            $lines[] = 'Jami: '.$from.' → '.$to;
        }

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return list<string>
     */
    private function fieldLines(array $fields): array
    {
        $lines = [];

        foreach ($fields as $column => $change) {
            $change = (array) $change;
            $lines[] = __(self::FIELDS[$column] ?? (string) $column).': '.$this->text($change['from'] ?? null).' → '.$this->text($change['to'] ?? null);
        }

        return $lines;
    }

    private function text(mixed $value): string
    {
        return $value === null || $value === '' ? '—' : (string) $value;
    }

    private function actor(?string $name, ?string $type): ?string
    {
        $label = isset(self::ACTORS[(string) $type]) ? __(self::ACTORS[(string) $type]) : null;

        return match (true) {
            $name !== null && $label !== null => $name.' ('.$label.')',
            $name !== null => $name,
            default => $label,
        };
    }
}
