<?php

namespace Tests\Feature;

use App\Support\LocalDay;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class LocalDayTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'UTC', 'support.hours.timezone' => 'Asia/Tashkent']);
    }

    public function test_the_day_follows_the_shop_timezone_not_utc(): void
    {
        // 22:00 UTC = ertasi kuni 03:00 Toshkent (UTC+5): "kun" 3-dekabrda boshlanadi.
        [$from, $to] = LocalDay::range(Carbon::parse('2026-12-02 22:00:00', 'UTC'));

        $this->assertSame('2026-12-02 19:00:00', $from->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-03 18:59:59', $to->format('Y-m-d H:i:s'));
    }

    public function test_the_week_runs_from_monday_to_sunday(): void
    {
        [$from, $to] = LocalDay::week(Carbon::parse('2026-12-02', 'Asia/Tashkent'));

        $this->assertSame('2026-11-29 19:00:00', $from->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-06 18:59:59', $to->format('Y-m-d H:i:s'));
    }

    public function test_between_includes_both_ends(): void
    {
        [$from, $to] = LocalDay::between('2020-01-01', '2020-01-07');

        $this->assertSame('2019-12-31 19:00:00', $from->format('Y-m-d H:i:s'));
        $this->assertSame('2020-01-07 18:59:59', $to->format('Y-m-d H:i:s'));
    }
}
