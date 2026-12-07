<?php

namespace App\Support;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Services\Couriers\CourierLocationService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Mijozga ko'rinadigan buyurtma yo'li: bosqichlar vaqtlari bilan, ETA, kuryer (sayt, Mini App va bot bir joydan).
 * Kuryer ismi va telefoni faqat kuryer qo'lidagi holatlarda (assigned, on_the_way, arrived) ko'rsatiladi.
 */
final class OrderTimeline
{
    /** bosqich => [holatlar, ikonka] */
    private const STEPS = [
        'received' => [['pending', 'confirmed'], 'bi-receipt'],
        'preparing' => [['preparing', 'ready'], 'bi-basket'],
        'assigned' => [['assigned'], 'bi-person-check'],
        'on_the_way' => [['on_the_way'], 'bi-truck'],
        'arrived' => [['arrived'], 'bi-geo-alt'],
        'delivered' => [['delivered', 'completed'], 'bi-check-lg'],
    ];

    /**
     * @return array{
     *     steps: list<array{key: string, label: string, icon: string, done: bool, current: bool, at: ?string}>,
     *     closed: ?array{label: string, at: ?string},
     *     eta: ?string,
     *     courier: ?array{name: string, phone: string, tel: string},
     *     location_url: ?string
     * }
     */
    public static function for(Order $order, ?string $locale = null): array
    {
        $logs = $order->statusLogs()->get();
        $closed = in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Failed], true);
        $reached = $closed ? self::furthest($logs) : self::index($order->status->value);
        $steps = [];
        $position = 0;

        foreach (self::STEPS as $key => [$statuses, $icon]) {
            $done = $position <= $reached;
            $entered = $done
                ? $logs->last(fn ($log): bool => in_array($log->to_status, $statuses, true) && ! in_array($log->from_status, $statuses, true))
                : null;

            $steps[] = [
                'key' => $key,
                'label' => (string) __('timeline.'.$key, [], $locale),
                'icon' => $icon,
                'done' => $done,
                'current' => ! $closed && $position === $reached,
                'at' => self::time($entered?->created_at),
            ];
            $position++;
        }

        $courier = self::courier($order);

        return [
            'steps' => $steps,
            'closed' => $closed ? [
                'label' => (string) __('timeline.'.$order->status->value, [], $locale),
                'at' => self::time($logs->last(fn ($log): bool => $log->to_status === $order->status->value)?->created_at),
            ] : null,
            'eta' => ! $closed && $reached < self::index('arrived') ? self::time($order->eta_at) : null,
            'courier' => $courier,
            'location_url' => $courier !== null && class_exists(CourierLocationService::class)
                ? app(CourierLocationService::class)->urlFor($order)
                : null,
        ];
    }

    /** Bot uchun qisqa matn qatorlari (HTML). Joriy ilova tili ishlatiladi. @return list<string> */
    public static function botLines(Order $order): array
    {
        $data = self::for($order);
        $lines = [];

        foreach ($data['steps'] as $step) {
            if (! $step['done'] || ($step['at'] === null && ! $step['current'])) {
                continue;
            }

            $lines[] = ($step['current'] ? '▶️ ' : '✅ ').e($step['label']).($step['at'] ? ' — '.$step['at'] : '');
        }

        if ($data['closed']) {
            $lines[] = '⛔ '.e($data['closed']['label']).($data['closed']['at'] ? ' — '.$data['closed']['at'] : '');
        }

        if ($data['eta']) {
            $lines[] = '⏱ '.e((string) __('timeline.eta', ['time' => $data['eta']]));
        }

        if ($data['courier']) {
            $lines[] = '🛵 '.e((string) __('timeline.courier')).': '.e($data['courier']['name']).', '.e($data['courier']['phone']);
        }

        if ($data['location_url']) {
            $lines[] = '📍 <a href="'.e($data['location_url']).'">'.e((string) __('timeline.where')).'</a>';
        }

        $lines[] = '';

        return $lines;
    }

    /** Mahalliy vaqt: bugun bo'lsa "14:05", boshqa kun bo'lsa "03.12 14:05". */
    public static function time(?Carbon $at): ?string
    {
        if ($at === null) {
            return null;
        }

        $zone = (string) config('support.hours.timezone', 'Asia/Tashkent');
        $local = $at->copy()->setTimezone($zone);

        return $local->format($local->isSameDay(now($zone)) ? 'H:i' : 'd.m H:i');
    }

    /** @return array{name: string, phone: string, tel: string}|null */
    private static function courier(Order $order): ?array
    {
        if ($order->courier_id === null || ! in_array($order->status, CourierState::activeOrderStatuses(), true)) {
            return null;
        }

        $courier = Courier::withTrashed()->with('user:id,name')->find($order->courier_id);

        if ($courier === null) {
            return null;
        }

        return [
            'name' => (string) $courier->user?->name,
            'phone' => (string) $courier->phone,
            'tel' => (string) preg_replace('/[^0-9+]/', '', (string) $courier->phone),
        ];
    }

    private static function index(string $status): int
    {
        $position = 0;

        foreach (self::STEPS as [$statuses]) {
            if (in_array($status, $statuses, true)) {
                return $position;
            }
            $position++;
        }

        return 0;
    }

    /** Bekor qilingan yoki yetkazilmagan buyurtma qaysi bosqichgacha borgani. */
    private static function furthest(Collection $logs): int
    {
        return (int) $logs->map(fn ($log): int => self::index((string) $log->to_status))->max();
    }
}
