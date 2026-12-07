<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Filament\Pages\QaOrderConsole;
use App\Models\Courier;
use App\Models\Order;
use App\Models\QaMessage;
use App\Models\User;
use App\Services\Couriers\CourierOrderService;
use App\Services\Couriers\OrderAssignmentService;
use App\Support\Qa;
use Database\Seeders\QaScenarioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use RuntimeException;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class QaScenarioTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    private function ownReadyOrder(User $courierUser): Order
    {
        return Order::create([
            'user_id' => $courierUser->id,
            'customer_name' => 'Kuryer o\'zi',
            'status' => OrderStatus::Ready,
            'total_price' => '12.00',
            'cash_due' => '12.00',
        ]);
    }

    public function test_courier_cannot_take_their_own_order(): void
    {
        $user = $this->makeCourier(onShift: true);
        $courier = Courier::query()->where('user_id', $user->id)->firstOrFail();
        $order = $this->ownReadyOrder($user);

        try {
            app(CourierOrderService::class)->take($courier, $order->id);
            $this->fail('ValidationException kutilgan edi.');
        } catch (ValidationException $e) {
            $this->assertSame((string) __('courier.error.own_order'), $e->errors()['order'][0]);
        }

        $order->refresh();
        $this->assertNull($order->courier_id);
        $this->assertSame(OrderStatus::Ready, $order->status);
    }

    public function test_staff_cannot_assign_a_courier_to_their_own_order(): void
    {
        $user = $this->makeCourier(onShift: true);
        $courier = Courier::query()->where('user_id', $user->id)->firstOrFail();
        $order = $this->ownReadyOrder($user);

        $this->expectException(ValidationException::class);

        try {
            app(OrderAssignmentService::class)->assign($order, $courier, User::factory()->admin()->create());
        } finally {
            $this->assertNull($order->refresh()->courier_id);
        }
    }

    public function test_qa_flag_lets_a_courier_take_their_own_order_outside_production(): void
    {
        config(['qa.allow_own_orders' => true]);
        $user = $this->makeCourier(onShift: true);
        $courier = Courier::query()->where('user_id', $user->id)->firstOrFail();
        $order = $this->ownReadyOrder($user);

        app(CourierOrderService::class)->take($courier, $order->id);

        $this->assertSame($courier->id, $order->refresh()->courier_id);
    }

    public function test_qa_own_order_flag_is_ignored_in_production(): void
    {
        config(['qa.allow_own_orders' => true]);
        $this->app->detectEnvironment(fn (): string => 'production');

        $this->assertFalse(Qa::allowsOwnOrders());
    }

    public function test_own_order_message_exists_in_all_languages(): void
    {
        foreach (['uz', 'ru', 'en'] as $locale) {
            app()->setLocale($locale);
            $this->assertNotSame('courier.error.own_order', __('courier.error.own_order'), $locale);
        }
    }

    public function test_seeder_creates_every_status_and_fake_telegram_ids(): void
    {
        QaMessage::query()->create(['chat_id' => '1', 'method' => 'sendMessage', 'text' => 'eski']);

        $this->seed(QaScenarioSeeder::class);

        $statuses = Order::query()->where('note', 'like', 'qa-seed:%')->get()->pluck('status')->map->value->unique();
        $this->assertCount(count(OrderStatus::cases()), $statuses);

        $client = User::query()->where('email', 'client@magaziine.test')->firstOrFail();
        $this->assertSame(9000000006, (int) $client->telegram_id);
        $this->assertSame(0, QaMessage::query()->count());
    }

    public function test_seeder_is_repeatable_and_resets_changed_orders(): void
    {
        $this->seed(QaScenarioSeeder::class);
        $count = Order::query()->where('note', 'like', 'qa-seed:%')->count();

        Order::query()->where('note', 'qa-seed:pending')->update(['status' => 'cancelled']);

        $this->seed(QaScenarioSeeder::class);

        $this->assertSame($count, Order::query()->where('note', 'like', 'qa-seed:%')->count());
        $this->assertSame(OrderStatus::Pending, Order::query()->where('note', 'qa-seed:pending')->firstOrFail()->status);
    }

    public function test_seeder_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->expectException(RuntimeException::class);

        (new QaScenarioSeeder)->run();
    }

    public function test_console_reset_button_seeds_the_demo(): void
    {
        config(['qa.enabled' => true]);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(QaOrderConsole::class)->callAction('resetDemo');

        $this->assertGreaterThan(0, Order::query()->where('note', 'like', 'qa-seed:%')->count());
    }
}
