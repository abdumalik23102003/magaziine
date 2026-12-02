#!/usr/bin/env bash
set -euo pipefail
ROOT="$(pwd)"
if [ ! -f "$ROOT/artisan" ]; then echo "Loyiha ildizida ishga tushiring"; exit 1; fi
if [ ! -f "$ROOT/app/Services/CourierBalances.php" ]; then echo "Avval T7.1-T7.4 skriptlarini ishga tushiring"; exit 1; fi
BK="$ROOT/storage/app/script-backups/$(date +%Y%m%d-%H%M%S)"
bk() { mkdir -p "$ROOT/$(dirname "$1")"; if [ -f "$ROOT/$1" ]; then mkdir -p "$BK/$(dirname "$1")"; cp "$ROOT/$1" "$BK/$1"; fi; }

bk app/Support/SimpleXlsx.php
cat > "$ROOT/app/Support/SimpleXlsx.php" <<'EOF'
<?php

namespace App\Support;

use ZipArchive;

/**
 * Bitta varaqli oddiy .xlsx (paketsiz, ZipArchive bilan). int/float raqam, qolgan hammasi matn bo'lib yoziladi.
 */
final class SimpleXlsx
{
    /**
     * @param  list<string>  $header
     * @param  list<list<string|int|float|null>>  $rows
     */
    public static function make(string $sheet, array $header, array $rows): string
    {
        $columns = max(1, count($header));

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<cols><col min="1" max="'.$columns.'" width="18" customWidth="1"/></cols><sheetData>';

        foreach (array_merge([$header], $rows) as $r => $row) {
            $xml .= '<row r="'.($r + 1).'">';

            foreach (array_values($row) as $c => $value) {
                if ($value === null || $value === '') {
                    continue;
                }

                $ref = self::column($c).($r + 1);

                $xml .= is_int($value) || is_float($value)
                    ? '<c r="'.$ref.'"><v>'.$value.'</v></c>'
                    : '<c r="'.$ref.'" t="inlineStr"><is><t xml:space="preserve">'.self::escape((string) $value).'</t></is></c>';
            }

            $xml .= '</row>';
        }

        $xml .= '</sheetData></worksheet>';

        $name = self::escape(mb_substr((string) preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $sheet), 0, 31) ?: 'Sheet1');

        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="'.$name.'" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
            'xl/worksheets/sheet1.xml' => $xml,
        ];

        $path = (string) tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Excel faylini yaratib bo\'lmadi.');
        }

        foreach ($files as $file => $content) {
            $zip->addFromString($file, $content);
        }

        $zip->close();
        $bytes = (string) file_get_contents($path);
        @unlink($path);

        return $bytes;
    }

    private static function column(int $index): string
    {
        $letters = '';
        for ($n = $index; $n >= 0; $n = intdiv($n, 26) - 1) {
            $letters = chr(65 + ($n % 26)).$letters;
        }

        return $letters;
    }

    private static function escape(string $text): string
    {
        $clean = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text);

        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
EOF

bk app/Services/CourierReport.php
cat > "$ROOT/app/Services/CourierReport.php" <<'EOF'
<?php

namespace App\Services;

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
                'collected' => $own[Type::Collect->value] ?? 0,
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
EOF

bk app/Filament/Pages/CourierReports.php
cat > "$ROOT/app/Filament/Pages/CourierReports.php" <<'EOF'
<?php

namespace App\Filament\Pages;

use App\Services\CourierReport;
use App\Support\LocalDay;
use App\Support\SimpleXlsx;
use App\Support\Staff;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Kuryer hisobotlari: kunlik, haftalik yoki oraliq; Excel (.xlsx) yuklab olish. Admin va moderator ko'radi. */
class CourierReports extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?string $navigationLabel = 'Kuryer hisobotlari';

    protected static ?string $title = 'Kuryer hisobotlari';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'courier-reports';

    protected string $view = 'filament.pages.courier-reports';

    /** day | week | range */
    public string $period = 'day';

    public string $date = '';

    public string $from = '';

    public string $to = '';

    public static function canAccess(): bool
    {
        return Staff::isModerator(auth()->user()) && (bool) auth()->user()?->is_active;
    }

    public function mount(): void
    {
        $today = now()->timezone(LocalDay::timezone())->format('Y-m-d');
        $this->date = $today;
        $this->from = now()->timezone(LocalDay::timezone())->subDays(6)->format('Y-m-d');
        $this->to = $today;
    }

    public function setPeriod(string $period): void
    {
        $this->period = in_array($period, ['day', 'week', 'range'], true) ? $period : 'day';
    }

    /** Tanlangan davr chegaralari (ilova vaqtida) va sarlavha. @return array{0: Carbon, 1: Carbon, 2: string} */
    public function bounds(): array
    {
        $tz = LocalDay::timezone();
        $date = $this->validDate($this->date) ?? now()->timezone($tz)->format('Y-m-d');

        if ($this->period === 'week') {
            [$from, $to] = LocalDay::week(Carbon::parse($date, $tz));
        } elseif ($this->period === 'range') {
            $a = $this->validDate($this->from) ?? $date;
            $b = $this->validDate($this->to) ?? $date;
            if ($a > $b) {
                [$a, $b] = [$b, $a];
            }
            if (Carbon::parse($a)->diffInDays(Carbon::parse($b)) > 366) {
                $a = Carbon::parse($b)->subDays(366)->format('Y-m-d');
            }
            [$from, $to] = LocalDay::between($a, $b);
        } else {
            [$from, $to] = LocalDay::range(Carbon::parse($date, $tz));
        }

        $label = $from->copy()->timezone($tz)->format('d.m.Y').' – '.$to->copy()->timezone($tz)->format('d.m.Y');

        return [$from, $to, $label];
    }

    /** @return array{rows: list<array<string, mixed>>, totals: array<string, string|int>} */
    #[Computed]
    public function report(): array
    {
        [$from, $to] = $this->bounds();

        return app(CourierReport::class)->build($from, $to);
    }

    #[Computed]
    public function label(): string
    {
        return $this->bounds()[2];
    }

    public function download(): StreamedResponse
    {
        abort_unless(static::canAccess(), 403);

        $service = app(CourierReport::class);
        [$from, $to, $label] = $this->bounds();
        $bytes = SimpleXlsx::make('Kuryerlar', CourierReport::COLUMNS, $service->sheetRows($service->build($from, $to)));
        $name = 'kuryer-hisobot-'.$from->copy()->timezone(LocalDay::timezone())->format('Ymd').'-'.$to->copy()->timezone(LocalDay::timezone())->format('Ymd').'.xlsx';

        return response()->streamDownload(function () use ($bytes): void {
            echo $bytes;
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Excel (.xlsx) yuklab olish')
                ->icon('heroicon-o-arrow-down-tray')
                ->action(fn () => $this->download()),
        ];
    }

    private function validDate(string $value): ?string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false ? $value : null;
    }
}
EOF

bk resources/views/filament/pages/courier-reports.blade.php
cat > "$ROOT/resources/views/filament/pages/courier-reports.blade.php" <<'EOF'
<x-filament-panels::page>
    @include('filament.partials.pos-styles')

    @php($money = fn ($value) => \App\Support\CourierText::money($value))
    @php($report = $this->report)

    <div class="pos">
        <section class="pos-panel">
            <div class="pos-panel-head">
                <div>
                    <h2 class="pos-h2">{{ $this->label }}</h2>
                    <p class="pos-muted">Pul yozuvlari yozilgan vaqti bo'yicha, buyurtmalar topshirilgan vaqti bo'yicha. Qarz: hozirgi holat.</p>
                </div>
                <div class="pos-tools" style="display: flex; flex-wrap: wrap; gap: .5rem; align-items: center">
                    @if ($period === 'range')
                        <input type="date" class="pos-search" style="min-width: 0" wire:model.live="from">
                        <input type="date" class="pos-search" style="min-width: 0" wire:model.live="to">
                    @else
                        <input type="date" class="pos-search" style="min-width: 0" wire:model.live="date">
                    @endif
                </div>
            </div>

            <div class="pos-tabs">
                <button type="button" wire:click="setPeriod('day')" class="pos-tab {{ $period === 'day' ? 'on' : '' }}"><i></i> Kunlik</button>
                <button type="button" wire:click="setPeriod('week')" class="pos-tab {{ $period === 'week' ? 'on' : '' }}"><i></i> Haftalik</button>
                <button type="button" wire:click="setPeriod('range')" class="pos-tab {{ $period === 'range' ? 'on' : '' }}"><i></i> Oraliq</button>
            </div>

            <div style="overflow-x: auto">
                <table style="width: 100%; border-collapse: collapse; font-size: .875rem">
                    <thead>
                        <tr class="pos-muted" style="text-align: right">
                            <th style="text-align: left; padding: .5rem">Kuryer</th>
                            <th style="padding: .5rem">Buyurtma</th>
                            <th style="padding: .5rem">Yig'ilgan</th>
                            <th style="padding: .5rem">Topshirgan</th>
                            <th style="padding: .5rem">Yetkazish haqi</th>
                            <th style="padding: .5rem">Bonus</th>
                            <th style="padding: .5rem">Jarima</th>
                            <th style="padding: .5rem">To'langan</th>
                            <th style="padding: .5rem">Qarz</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($report['rows'] as $row)
                            <tr style="text-align: right; border-top: 1px solid var(--pos-line)" wire:key="rep-{{ $loop->index }}">
                                <td style="text-align: left; padding: .5rem"><b>{{ $row['name'] }}</b><br><span class="pos-muted">{{ $row['phone'] }}</span></td>
                                <td style="padding: .5rem">{{ $row['orders'] }}</td>
                                <td style="padding: .5rem">{{ $money($row['collected']) }}</td>
                                <td style="padding: .5rem">{{ $money($row['handed']) }}</td>
                                <td style="padding: .5rem">{{ $money($row['earning']) }}</td>
                                <td style="padding: .5rem">{{ $money($row['bonus']) }}</td>
                                <td style="padding: .5rem">{{ $money($row['penalty']) }}</td>
                                <td style="padding: .5rem">{{ $money($row['payout']) }}</td>
                                <td style="padding: .5rem" class="{{ (float) $row['debt'] > 0 ? 'pos-red' : '' }}"><b>{{ $money($row['debt']) }}</b></td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="pos-empty">Bu davrda yozuv yo'q.</td></tr>
                        @endforelse
                    </tbody>
                    @if ($report['rows'] !== [])
                        <tfoot>
                            <tr style="text-align: right; border-top: 2px solid var(--pos-line); font-weight: 800">
                                <td style="text-align: left; padding: .5rem">JAMI</td>
                                <td style="padding: .5rem">{{ $report['totals']['orders'] }}</td>
                                <td style="padding: .5rem">{{ $money($report['totals']['collected']) }}</td>
                                <td style="padding: .5rem">{{ $money($report['totals']['handed']) }}</td>
                                <td style="padding: .5rem">{{ $money($report['totals']['earning']) }}</td>
                                <td style="padding: .5rem">{{ $money($report['totals']['bonus']) }}</td>
                                <td style="padding: .5rem">{{ $money($report['totals']['penalty']) }}</td>
                                <td style="padding: .5rem">{{ $money($report['totals']['payout']) }}</td>
                                <td style="padding: .5rem">{{ $money($report['totals']['debt']) }}</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </section>
    </div>
</x-filament-panels::page>
EOF

bk tests/Feature/CourierReportTest.php
cat > "$ROOT/tests/Feature/CourierReportTest.php" <<'EOF'
<?php

namespace Tests\Feature;

use App\Enums\CourierTransactionType as Type;
use App\Enums\OrderStatus;
use App\Filament\Pages\CourierReports;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Services\CourierLedger;
use App\Services\CourierReport;
use App\Support\LocalDay;
use App\Support\SimpleXlsx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class CourierReportTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    private function courier(string $name): Courier
    {
        $user = $this->makeCourier(name: $name);

        return Courier::query()->where('user_id', $user->id)->firstOrFail();
    }

    private function seedDay(): Courier
    {
        $courier = $this->courier('Jasur');
        $ledger = app(CourierLedger::class);
        $ledger->record($courier, Type::Collect, '200.00');
        $ledger->record($courier, Type::Handover, '150.00');
        $ledger->record($courier, Type::Earning, '40.00');
        $ledger->record($courier, Type::Bonus, '10.00', 'Reja');
        $ledger->record($courier, Type::Penalty, '5.00', 'Kechikdi');
        $ledger->record($courier, Type::Payout, '20.00', 'Avans');

        Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => OrderStatus::Completed,
            'total_price' => '200.00',
            'courier_id' => $courier->id,
        ])->forceFill(['collected_at' => now()])->save();

        return $courier;
    }

    public function test_the_report_sums_the_ledger_per_courier(): void
    {
        $this->seedDay();
        [$from, $to] = LocalDay::range();

        $report = app(CourierReport::class)->build($from, $to);

        $this->assertCount(1, $report['rows']);
        $row = $report['rows'][0];
        $this->assertSame('Jasur', $row['name']);
        $this->assertSame(1, $row['orders']);
        $this->assertSame('200.00', $row['collected']);
        $this->assertSame('150.00', $row['handed']);
        $this->assertSame('40.00', $row['earning']);
        $this->assertSame('10.00', $row['bonus']);
        $this->assertSame('5.00', $row['penalty']);
        $this->assertSame('20.00', $row['payout']);
        $this->assertSame('50.00', $row['debt']);
        $this->assertSame('200.00', $report['totals']['collected']);
    }

    public function test_a_range_without_activity_is_empty(): void
    {
        $this->seedDay();
        [$from, $to] = LocalDay::between('2020-01-01', '2020-01-07');

        $report = app(CourierReport::class)->build($from, $to);

        $this->assertSame([], $report['rows']);
    }

    public function test_the_xlsx_is_a_valid_zip_with_the_rows(): void
    {
        $this->seedDay();
        [$from, $to] = LocalDay::range();
        $service = app(CourierReport::class);

        $bytes = SimpleXlsx::make('Kuryerlar', CourierReport::COLUMNS, $service->sheetRows($service->build($from, $to)));

        $this->assertStringStartsWith('PK', $bytes);

        $path = tempnam(sys_get_temp_dir(), 'xlsx-test');
        file_put_contents($path, $bytes);
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($path));
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($path);

        $this->assertStringContainsString('Jasur', $sheet);
        $this->assertStringContainsString('JAMI', $sheet);
        $this->assertStringContainsString('<v>200</v>', $sheet);
    }

    public function test_the_reports_page_renders_and_downloads_for_staff_only(): void
    {
        $this->seedDay();

        Livewire::actingAs(User::factory()->moderator()->create())->test(CourierReports::class)
            ->assertOk()
            ->assertSee('Jasur')
            ->call('setPeriod', 'week')
            ->assertSee('JAMI');

        $page = Livewire::actingAs(User::factory()->admin()->create())->test(CourierReports::class)->instance();
        $response = $page->download();
        ob_start();
        $response->sendContent();
        $this->assertStringStartsWith('PK', (string) ob_get_clean());

        $this->actingAs(User::factory()->operator()->create())->get(CourierReports::getUrl())->assertForbidden();
    }
}
EOF

echo
echo "T7.5 tayyor. Ishga tushiring:"
echo "./vendor/bin/sail bin pint --dirty"
echo "./vendor/bin/sail artisan test --filter=CourierReportTest"
