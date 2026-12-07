<?php

namespace Tests\Feature;

use App\Enums\CourierTransactionType as Type;
use App\Enums\OrderStatus;
use App\Filament\Pages\CourierReports;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Services\Couriers\CourierLedger;
use App\Services\Couriers\CourierReport;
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
        app()->setLocale('uz');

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
