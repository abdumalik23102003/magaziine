<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\CourierShift;
use App\Models\Order;
use App\Models\User;
use App\Services\Couriers\CourierShiftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class CourierShiftTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    private function courierOf(User $user): Courier
    {
        return Courier::query()->where('user_id', $user->id)->firstOrFail();
    }

    private function order(int $courierId, OrderStatus $status, array $extra = []): Order
    {
        return Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => $status,
            'total_price' => '10.00',
            'cash_due' => '10.00',
            'courier_id' => $courierId,
        ] + $extra);
    }

    public function test_start_pause_resume_end_cycle(): void
    {
        $user = $this->makeCourier();
        $service = app(CourierShiftService::class);

        $service->start($this->courierOf($user));
        $courier = $this->courierOf($user);
        $this->assertTrue((bool) $courier->on_shift);
        $this->assertFalse((bool) $courier->on_pause);
        $this->assertNotNull($courier->shift_started_at);
        $this->assertSame(1, CourierShift::query()->where('courier_id', $courier->id)->whereNull('ended_at')->count());

        $service->pause($courier);
        $this->assertTrue((bool) $this->courierOf($user)->on_pause);

        $service->resume($courier);
        $this->assertFalse((bool) $this->courierOf($user)->on_pause);

        $summary = $service->end($courier);
        $courier = $this->courierOf($user);
        $this->assertFalse((bool) $courier->on_shift);
        $this->assertNull($courier->shift_started_at);
        $this->assertSame(0, CourierShift::query()->where('courier_id', $courier->id)->whereNull('ended_at')->count());
        $this->assertSame(0, $summary['orders']);
        $this->assertSame('0.00', $summary['collected']);
    }

    public function test_a_shift_cannot_start_twice_or_for_a_blocked_courier(): void
    {
        $service = app(CourierShiftService::class);
        $user = $this->makeCourier(onShift: true);

        try {
            $service->start($this->courierOf($user));
            $this->fail('Ikkinchi smena boshlanmasligi kerak edi.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('shift', $e->errors());
        }

        $blocked = $this->makeCourier('blocked');
        $this->expectException(ValidationException::class);
        $service->start($this->courierOf($blocked));
    }

    public function test_pause_and_end_need_an_open_shift(): void
    {
        $service = app(CourierShiftService::class);
        $courier = $this->courierOf($this->makeCourier());

        foreach (['pause', 'resume', 'end'] as $method) {
            try {
                $service->{$method}($courier);
                $this->fail("{$method} smenasiz ishlamasligi kerak edi.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('shift', $e->errors());
            }
        }
    }

    public function test_a_courier_with_orders_in_hand_cannot_end_the_shift(): void
    {
        $user = $this->makeCourier(onShift: true);
        $courier = $this->courierOf($user);
        $this->order($courier->id, OrderStatus::OnTheWay);

        try {
            app(CourierShiftService::class)->end($courier);
            $this->fail('Qo\'lida buyurtma bor kuryer smenani tugata olmasligi kerak edi.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('shift', $e->errors());
        }

        $this->assertTrue((bool) $this->courierOf($user)->on_shift);
    }

    public function test_the_summary_counts_delivered_orders_and_collected_cash_of_this_shift(): void
    {
        $user = $this->makeCourier(onShift: true);
        $courier = $this->courierOf($user);

        $delivered = $this->order($courier->id, OrderStatus::Arrived, [
            'collected_amount' => '25.50', 'collected_at' => now(), 'payment_status' => 'collected',
        ]);
        // Holat jurnaliga "delivered" yoziladi (state machine shuni qiladi).
        $delivered->update(['status' => OrderStatus::Delivered]);

        // Eski smenadagi pul hisobga kirmaydi.
        $this->order($courier->id, OrderStatus::Completed, [
            'collected_amount' => '99.00', 'collected_at' => now()->subDays(2), 'payment_status' => 'confirmed',
        ]);

        $summary = app(CourierShiftService::class)->end($courier);

        $this->assertSame('25.50', $summary['collected']);
        $this->assertSame('25.50', $summary['to_hand_over']);
        $this->assertSame(1, $summary['orders']);
        $this->assertSame('25.50', (string) DB::table('courier_shifts')->where('courier_id', $courier->id)->value('cash_collected'));
    }

    public function test_the_panel_buttons_work_over_http(): void
    {
        $user = $this->makeCourier();

        $this->actingAs($user)->post(route('courier.shift.start'))->assertSessionHasNoErrors();
        $this->assertTrue((bool) $this->courierOf($user)->on_shift);

        $this->actingAs($user)->post(route('courier.shift.pause'))->assertSessionHasNoErrors();
        $this->actingAs($user)->get('/courier')->assertOk()->assertSee('Paused');

        $this->actingAs($user)->post(route('courier.shift.resume'));
        $this->actingAs($user)->post(route('courier.shift.end'))->assertSessionHas('shift_summary');
        $this->assertFalse((bool) $this->courierOf($user)->on_shift);
    }

    public function test_only_couriers_can_touch_shifts(): void
    {
        $customer = User::factory()->create();
        $customer->forceFill(['telegram_id' => 424242])->save();

        $this->actingAs($customer)->post(route('courier.shift.start'))->assertForbidden();
    }
}
