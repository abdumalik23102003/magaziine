<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Services\Orders\OrderEditHistory;
use App\Services\Telegram\CourierOrderNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CourierOrderChangedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['telegram.bot_token' => '123456:TEST']);

        Http::preventStrayRequests();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
    }

    private function courier(?int $telegramId = 777): Courier
    {
        $user = User::factory()->create();
        $user->forceFill(['telegram_id' => $telegramId, 'locale' => 'en'])->save();

        return Courier::factory()->for($user)->create();
    }

    private function order(OrderStatus $status, ?Courier $courier): Order
    {
        return Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => $status,
            'total_price' => '25.00',
            'cash_due' => '25.00',
            'courier_id' => $courier?->id,
        ]);
    }

    public function test_the_assigned_courier_is_told_the_order_changed(): void
    {
        $order = $this->order(OrderStatus::Assigned, $this->courier());

        app(CourierOrderNotifier::class)->orderChanged($order);

        Http::assertSent(fn (Request $r) => (int) ($r->data()['chat_id'] ?? 0) === 777
            && str_contains((string) ($r->data()['text'] ?? ''), $order->number)
            && str_contains((string) ($r->data()['text'] ?? ''), 'was changed'));
    }

    public function test_one_edit_sends_one_message_even_with_several_log_rows(): void
    {
        $order = $this->order(OrderStatus::OnTheWay, $this->courier());

        app(CourierOrderNotifier::class)->orderChanged($order);
        app(CourierOrderNotifier::class)->orderChanged($order);

        $messages = Http::recorded(
            fn (Request $request) => str_contains($request->url(), '/sendMessage')
        );
        $this->assertCount(1, $messages);
    }

    public function test_nobody_is_notified_without_a_courier_or_telegram_or_after_delivery(): void
    {
        $notifier = app(CourierOrderNotifier::class);

        $notifier->orderChanged($this->order(OrderStatus::Pending, null));
        $notifier->orderChanged($this->order(OrderStatus::Assigned, $this->courier(null)));
        $notifier->orderChanged($this->order(OrderStatus::Delivered, $this->courier(778)));

        $messages = Http::recorded(
            fn (Request $request) => str_contains($request->url(), '/sendMessage')
        );
        $this->assertCount(0, $messages);
    }

    public function test_history_is_empty_for_an_untouched_order(): void
    {
        $order = $this->order(OrderStatus::Pending, null);

        $this->assertTrue(app(OrderEditHistory::class)->for($order)->isEmpty());
    }
}
