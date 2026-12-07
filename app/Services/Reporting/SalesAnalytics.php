<?php

namespace App\Services\Reporting;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Support\LocalDay;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Dashboard grafiklari uchun hisoblar (D fazasi). Kunlar va soatlar do'kon vaqt mintaqasida (LocalDay),
 * hisoblash PHP tomonda: MySQL va SQLite da bir xil natija. Natija config('dashboard.ttl') soniya keshlanadi.
 */
class SalesAnalytics
{
    public const PERIODS = [7, 30, 90];

    /** Tushumga kirmaydigan holatlar. */
    private const NON_REVENUE = [OrderStatus::Cancelled, OrderStatus::Failed];

    /**
     * Bugun va kecha: sotuv, buyurtmalar, o'rtacha chek, smenadagi kuryerlar.
     *
     * @return array{sales: int, orders: int, average_check: int, previous_sales: int, previous_orders: int, previous_average_check: int, couriers_on_shift: int, couriers_total: int}
     */
    public function kpis(?int $apartmentId = null): array
    {
        return $this->remember('kpis', [$apartmentId], function () use ($apartmentId): array {
            $today = $this->dayTotals(Carbon::now(), $apartmentId);
            $yesterday = $this->dayTotals(Carbon::now()->subDay(), $apartmentId);

            return [
                'sales' => $today['sales'],
                'orders' => $today['orders'],
                'average_check' => $today['average_check'],
                'previous_sales' => $yesterday['sales'],
                'previous_orders' => $yesterday['orders'],
                'previous_average_check' => $yesterday['average_check'],
                'couriers_on_shift' => Courier::query()->active()->where('on_shift', true)
                    ->when($apartmentId, fn (Builder $q) => $q->where('apartment_id', $apartmentId))->count(),
                'couriers_total' => Courier::query()->active()
                    ->when($apartmentId, fn (Builder $q) => $q->where('apartment_id', $apartmentId))->count(),
            ];
        });
    }

    /**
     * Kunlik sotuv: joriy va o'tgan davr (bir xil uzunlikda).
     *
     * @return array{labels: list<string>, current: list<int>, previous: list<int>}
     */
    public function dailySales(int $days, ?int $apartmentId = null): array
    {
        $days = $this->days($days);

        return $this->remember('daily', [$days, $apartmentId], function () use ($days, $apartmentId): array {
            $today = Carbon::now()->timezone(LocalDay::timezone())->startOfDay();
            $start = $today->copy()->subDays($days - 1);
            $previousStart = $start->copy()->subDays($days);

            $totals = $this->revenueByLocalDate($previousStart, $today->copy()->endOfDay(), $apartmentId);

            $labels = $current = $previous = [];
            for ($i = 0; $i < $days; $i++) {
                $day = $start->copy()->addDays($i);
                $labels[] = $day->format('d.m');
                $current[] = $totals[$day->toDateString()] ?? 0;
                $previous[] = $totals[$previousStart->copy()->addDays($i)->toDateString()] ?? 0;
            }

            return ['labels' => $labels, 'current' => $current, 'previous' => $previous];
        });
    }

    /**
     * Davrdagi buyurtmalar holat bo'yicha.
     *
     * @return array<string, int> holat qiymati => soni
     */
    public function ordersByStatus(int $days, ?int $apartmentId = null): array
    {
        $days = $this->days($days);

        return $this->remember('status', [$days, $apartmentId], function () use ($days, $apartmentId): array {
            [$from, $to] = $this->range($days);

            $counts = Order::query()->withoutGlobalScopes()
                ->whereBetween('created_at', [$from, $to])
                ->when($apartmentId, fn (Builder $q) => $q->where('apartment_id', $apartmentId))
                ->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');

            $result = [];
            foreach (OrderStatus::cases() as $status) {
                $result[$status->value] = (int) ($counts[$status->value] ?? 0);
            }

            return $result;
        });
    }

    /**
     * Soatlar bo'yicha yuklama (0-23), do'kon vaqtida.
     *
     * @return list<int>
     */
    public function hourlyLoad(int $days, ?int $apartmentId = null): array
    {
        $days = $this->days($days);

        return $this->remember('hourly', [$days, $apartmentId], function () use ($days, $apartmentId): array {
            [$from, $to] = $this->range($days);
            $hours = array_fill(0, 24, 0);

            Order::query()->withoutGlobalScopes()
                ->whereBetween('created_at', [$from, $to])
                ->when($apartmentId, fn (Builder $q) => $q->where('apartment_id', $apartmentId))
                ->toBase()->orderBy('id')->select(['id', 'created_at'])
                ->each(function (object $row) use (&$hours): void {
                    $hours[(int) Carbon::parse($row->created_at)->timezone(LocalDay::timezone())->format('G')]++;
                });

            return $hours;
        });
    }

    /**
     * Eng ko'p sotilgan tovarlar (dona bo'yicha, bekor qilinmaganlar).
     *
     * @return list<array{name: string, quantity: float, revenue: int}>
     */
    public function topProducts(int $days, ?int $apartmentId = null, int $limit = 5): array
    {
        $days = $this->days($days);

        return $this->remember('top', [$days, $apartmentId, $limit], function () use ($days, $apartmentId, $limit): array {
            [$from, $to] = $this->range($days);

            return DB::table('order_items')
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->whereBetween('orders.created_at', [$from, $to])
                ->whereNotIn('orders.status', array_map(fn (OrderStatus $s): string => $s->value, self::NON_REVENUE))
                ->when($apartmentId, fn ($q) => $q->where('orders.apartment_id', $apartmentId))
                ->groupBy('order_items.product_name')
                ->selectRaw('order_items.product_name as name, SUM(order_items.quantity) as quantity, SUM(order_items.price * order_items.quantity) as revenue')
                ->orderByDesc('quantity')->limit($limit)->get()
                ->map(fn (object $r): array => ['name' => (string) $r->name, 'quantity' => (float) $r->quantity, 'revenue' => (int) round((float) $r->revenue)])
                ->all();
        });
    }

    /**
     * Kuryerlar samaradorligi: yetkazilgan soni va qabul qilinganidan yetkazilgunicha o'rtacha daqiqa.
     *
     * @return list<array{courier: string, delivered: int, average_minutes: int|null}>
     */
    public function courierPerformance(int $days, ?int $apartmentId = null, int $limit = 8): array
    {
        $days = $this->days($days);

        return $this->remember('couriers', [$days, $apartmentId, $limit], function () use ($days, $apartmentId, $limit): array {
            [$from, $to] = $this->range($days);

            $rows = DB::table('orders')
                ->join('couriers', 'couriers.id', '=', 'orders.courier_id')
                ->join('users', 'users.id', '=', 'couriers.user_id')
                ->leftJoin('order_status_logs as delivered_log', function ($join): void {
                    $join->on('delivered_log.order_id', '=', 'orders.id')->where('delivered_log.to_status', OrderStatus::Delivered->value);
                })
                ->whereIn('orders.status', [OrderStatus::Delivered->value, OrderStatus::Completed->value])
                ->whereBetween('orders.created_at', [$from, $to])
                ->when($apartmentId, fn ($q) => $q->where('orders.apartment_id', $apartmentId))
                ->get(['orders.id as order_id', 'users.name as courier', 'orders.assigned_at', 'delivered_log.created_at as delivered_at']);

            $perCourier = [];
            foreach ($rows->unique('order_id') as $row) {
                $bucket = &$perCourier[$row->courier];
                $bucket['delivered'] = ($bucket['delivered'] ?? 0) + 1;
                if ($row->assigned_at && $row->delivered_at) {
                    $minutes = Carbon::parse($row->assigned_at)->diffInMinutes(Carbon::parse($row->delivered_at), true);
                    $bucket['minutes'][] = $minutes;
                }
                unset($bucket);
            }

            $result = [];
            foreach ($perCourier as $name => $data) {
                $result[] = [
                    'courier' => (string) $name,
                    'delivered' => $data['delivered'],
                    'average_minutes' => isset($data['minutes']) ? (int) round(array_sum($data['minutes']) / count($data['minutes'])) : null,
                ];
            }
            usort($result, fn (array $a, array $b): int => $b['delivered'] <=> $a['delivered']);

            return array_slice($result, 0, $limit);
        });
    }

    public function flush(): void
    {
        Cache::increment('dashboard.analytics.version');
    }

    /**
     * @return array{sales: int, orders: int, average_check: int}
     */
    private function dayTotals(Carbon $day, ?int $apartmentId): array
    {
        [$from, $to] = LocalDay::range($day);

        $query = Order::query()->withoutGlobalScopes()
            ->whereBetween('created_at', [$from, $to])
            ->whereNotIn('status', array_map(fn (OrderStatus $s): string => $s->value, self::NON_REVENUE))
            ->when($apartmentId, fn (Builder $q) => $q->where('apartment_id', $apartmentId));

        $orders = (clone $query)->count();
        $sales = (int) round((float) (clone $query)->sum('total_price'));

        return ['sales' => $sales, 'orders' => $orders, 'average_check' => $orders > 0 ? intdiv($sales, $orders) : 0];
    }

    /**
     * @return array<string, int> 'Y-m-d' (do'kon vaqtida) => tushum
     */
    private function revenueByLocalDate(Carbon $from, Carbon $to, ?int $apartmentId): array
    {
        $totals = [];

        Order::query()->withoutGlobalScopes()
            ->whereBetween('created_at', [$from->copy()->timezone(config('app.timezone')), $to->copy()->timezone(config('app.timezone'))])
            ->whereNotIn('status', array_map(fn (OrderStatus $s): string => $s->value, self::NON_REVENUE))
            ->when($apartmentId, fn (Builder $q) => $q->where('apartment_id', $apartmentId))
            ->toBase()->orderBy('id')->select(['id', 'created_at', 'total_price'])
            ->each(function (object $row) use (&$totals): void {
                $date = Carbon::parse($row->created_at)->timezone(LocalDay::timezone())->toDateString();
                $totals[$date] = ($totals[$date] ?? 0) + (int) round((float) $row->total_price);
            });

        return $totals;
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function range(int $days): array
    {
        [$from] = LocalDay::range(Carbon::now()->subDays($days - 1));
        [, $to] = LocalDay::range();

        return [$from, $to];
    }

    private function days(int $days): int
    {
        return in_array($days, self::PERIODS, true) ? $days : 30;
    }

    /**
     * @param  list<int|string|null>  $parts
     */
    private function remember(string $name, array $parts, \Closure $callback): mixed
    {
        $version = (int) Cache::get('dashboard.analytics.version', 0);
        $key = 'dashboard.analytics.'.$version.'.'.$name.'.'.implode('.', array_map(fn ($p) => $p ?? 'all', $parts));

        return Cache::remember($key, (int) config('dashboard.ttl', 60), $callback);
    }
}
