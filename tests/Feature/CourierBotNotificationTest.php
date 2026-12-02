<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class CourierBotNotificationTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['telegram.bot_token' => '123456:TEST']);
        Http::preventStrayRequests();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
    }

    private function courierOf(User $user): Courier
    {
        return Courier::query()->where('user_id', $user->id)->firstOrFail();
    }

    private function order(OrderStatus $status, ?Courier $courier = null, array $extra = []): Order
    {
        return Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => $status,
            'total_price' => '15.00',
            'cash_due' => '15.00',
            'courier_id' => $courier?->id,
        ] + $extra);
    }

    public function test_ready_order_notifies_all_on_shift_couriers(): void
    {
        $a = $this->makeCourier(onShift: true, telegramId: 111);
        $b = $this->makeCourier(onShift: true, telegramId: 222);
        $this->makeCourier(onShift: false, telegramId: 333); // smenasiz
        $paused = $this->makeCourier(onShift: true, telegramId: 444);
        Courier::query()->where('user_id', $paused->id)->update(['on_pause' => true]);

        $order = $this->order(OrderStatus::Ready);
        $order->forceFill(['status' => OrderStatus::Ready])->save();
        // Status "pending" dan "ready" ga o'tgandek ko'rsatamiz:
        $order->forceFill(['status' => OrderStatus::Pending])->saveQuietly();
        $order->forceFill(['status' => OrderStatus::Ready])->save();

        $chats = collect(Http::recorded())
            ->map(fn ($pair) => (int) ($pair[0]->data()['chat_id'] ?? 0))
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();

        $this->assertContains(111, $chats);
        $this->assertContains(222, $chats);
        $this->assertNotContains(333, $chats);
        $this->assertNotContains(444, $chats);
    }

    public function test_assigned_order_is_not_offered_as_open(): void
    {
        $courier = $this->courierOf($this->makeCourier(onShift: true, telegramId: 555));
        $order = $this->order(OrderStatus::Assigned, $courier);
        $order->forceFill(['status' => OrderStatus::Pending])->saveQuietly();
        $order->forceFill(['status' => OrderStatus::Ready])->save();

        // courier_id bor, shuning uchun "available" xabari ketmasligi kerak
        $chats = collect(Http::recorded())
            ->map(fn ($pair) => (int) ($pair[0]->data()['chat_id'] ?? 0))
            ->filter()
            ->all();

        $this->assertNotContains(555, $chats);
    }

    public function test_cancelled_order_notifies_the_assigned_courier(): void
    {
        $courier = $this->courierOf($this->makeCourier(onShift: true, telegramId: 666));
        $order = $this->order(OrderStatus::Assigned, $courier);
        $order->forceFill(['status' => OrderStatus::Cancelled])->save();

        $sent = collect(Http::recorded())
            ->first(fn ($pair) => (int) ($pair[0]->data()['chat_id'] ?? 0) === 666);

        $this->assertNotNull($sent, 'Kuryerga bekor qilish xabari ketmadi.');
        $this->assertStringContainsString('cancel', mb_strtolower((string) $sent[0]->data()['text']));
    }

    public function test_bot_is_silent_when_no_token_is_configured(): void
    {
        config(['telegram.bot_token' => null]);
        Http::fake();

        $this->makeCourier(onShift: true, telegramId: 777);
        $order = $this->order(OrderStatus::Pending);
        $order->forceFill(['status' => OrderStatus::Ready])->save();

        Http::assertNothingSent();
    }
}
