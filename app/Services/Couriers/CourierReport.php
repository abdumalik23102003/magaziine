<?php

namespace App\Services\Couriers;

use App\Enums\CourierTransactionType as Type;
use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Kuryerlar bo'yicha davr hisoboti. Pul yozuvlari kassa kitobidan (yozilgan vaqti bo'yicha),
 * buyurtmalar soni topshirilgan (pul olingan) vaqt bo'yicha. Qarz: hozirgi holat.
 */
class CourierReport
{
    public const COLUMNS = [
        'Kuryer', 'Telefon', 'Buyurtmalar', "Yig'ilgan", 'Kassaga topshirgan',
        'Yetkazish haqi', 'Bonus', 'Jarima', "To'langan ish haqi", 'Hozirgi qarz',
    ];

    public function __construct(private CourierBalances $balances) {}

    /**
     * @return array{rows: list<array<string, mixed>>, totals: array<string, string|int>}
     */
    public function build(Carbon $from, Carbon $to): array
    {
        $orders = DB::table('orders')
            ->select('courier_id', DB::raw('COUNT(*) as total'))
            ->whereNotNull('courier_id')
            ->whereIn('status', [OrderStatus::Delivered->value, OrderStatus::Completed->value])
            ->whereBetween('collected_at', [$from, $to])
            ->groupBy('courier_id')
            ->pluck('total', 'courier_id');

        $sums = [];
        foreach (DB::table('courier_transactions')
            ->select('courier_id', 'type', DB::raw('SUM(amount) as total'))
            ->whereBetween('created_at', [$from, $to])
            ->groupBy('courier_id', 'type')
            ->get() as $row) {
            $sums[$row->courier_id][$row->type] = Money::cents($row->total);
        }

        $ids = collect(array_keys($sums))->merge($orders->keys())->unique()->values();
        $couriers = Courier::withTrashed()->with('user:id,name')->whereIn('id', $ids)->get()->sortBy(fn (Courier $c): string => (string) $c->user?->name)->values();
        $debts = $this->balances->forCouriers($couriers);

        $rows = [];
        $totals = array_fill_keys(['orders', 'collected', 'handed', 'earning', 'bonus', 'penalty', 'payout', 'debt'], 0);

        foreach ($couriers as $courier) {
            $own = $sums[$courier->id] ?? [];
            $row = [
                'name' => $courier->user?->name ?? '#'.$courier->id,
                'phone' => (string) $courier->phone,
                'orders' => (int) ($orders[$courier->id] ?? 0),
                'collected' => ($own[Type::Collect->value] ?? 0) + ($own[Type::Custody->value] ?? 0) + ($own[Type::CustodyRelease->value] ?? 0),
                'handed' => abs($own[Type::Handover->value] ?? 0),
                'earning' => $own[Type::Earning->value] ?? 0,
                'bonus' => $own[Type::Bonus->value] ?? 0,
                'penalty' => abs($own[Type::Penalty->value] ?? 0),
                'payout' => abs($own[Type::Payout->value] ?? 0),
                'debt' => Money::cents($debts[$courier->id]['debt'] ?? 0),
            ];

            foreach ($totals as $key => $value) {
                $totals[$key] = $value + $row[$key];
            }

            $rows[] = $row;
        }

        $format = fn (array $line): array => array_map(
            fn ($value, string $key) => in_array($key, ['name', 'phone', 'orders'], true) ? $value : Money::format((int) $value),
            $line,
            array_keys($line),
        );

        return [
            'rows' => array_map(fn (array $row): array => array_combine(array_keys($row), $format($row)), $rows),
            'totals' => array_combine(array_keys($totals), $format($totals)),
        ];
    }

    /**
     * Excel uchun qatorlar (raqamlar float, matnlar string).
     *
     * @param  array{rows: list<array<string, mixed>>, totals: array<string, string|int>}  $report
     * @return list<list<string|int|float>>
     */
    public function sheetRows(array $report): array
    {
        $lines = array_map(fn (array $row): array => $this->line($row), $report['rows']);
        $lines[] = $this->line(['name' => 'JAMI', 'phone' => ''] + $report['totals']);

        return $lines;
    }

    /** @param  array<string, mixed>  $row */
    private function line(array $row): array
    {
        return [
            (string) $row['name'],
            (string) $row['phone'],
            (int) $row['orders'],
            (float) $row['collected'],
            (float) $row['handed'],
            (float) $row['earning'],
            (float) $row['bonus'],
            (float) $row['penalty'],
            (float) $row['payout'],
            (float) $row['debt'],
        ];
    }
}
