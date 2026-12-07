<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Filament\Pages\Cashier;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

/** FAZA U, TU.2: kassa "Nima qilish kerak" navbati. */
class CashierQueueTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    private function order(OrderStatus $status, array $extra = []): Order
    {
        return Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali Valiyev',
            'phone' => '+998901234567',
            'status' => $status,
            'total_price' => '25.00',
            'cash_due' => '25.00',
        ] + $extra);
    }

    private function cashier(): Testable
    {
        return Livewire::actingAs(User::factory()->admin()->create())->test(Cashier::class);
    }

    /** @return list<int> */
    private function ids(array $queue, string $key): array
    {
        return $queue[$key]['rows']->pluck('id')->sort()->values()->all();
    }

    public function test_orders_land_in_the_right_sections(): void
    {
        $new = $this->order(OrderStatus::Pending);
        $confirmed = $this->order(OrderStatus::Confirmed);
        $preparing = $this->order(OrderStatus::Preparing);
        $ready = $this->order(OrderStatus::Ready);
        $failed = $this->order(OrderStatus::Failed);
        $road = $this->order(OrderStatus::OnTheWay);
        $cash = $this->order(OrderStatus::Delivered, ['payment_status' => PaymentStatus::Collected, 'collected_amount' => '25.00']);
        $done = $this->order(OrderStatus::Completed);
        $cancelled = $this->order(OrderStatus::Cancelled);

        $queue = $this->cashier()->instance()->queue;

        $this->assertSame([$new->id], $this->ids($queue, 'new'));
        $this->assertSame([$confirmed->id, $preparing->id], $this->ids($queue, 'cooking'));
        $this->assertSame([$ready->id, $failed->id], $this->ids($queue, 'courier'));
        $this->assertSame([$road->id], $this->ids($queue, 'road'));
        $this->assertSame([$cash->id], $this->ids($queue, 'cash'));

        $all = collect($queue)->flatMap(fn (array $block) => $block['rows']->pluck('id'))->all();
        $this->assertNotContains($done->id, $all);
        $this->assertNotContains($cancelled->id, $all);
    }

    public function test_each_card_gets_one_main_action(): void
    {
        $page = $this->cashier()->instance();

        $this->assertSame('confirmed', $page->mainAction($this->order(OrderStatus::Pending))['to']);
        $this->assertSame('preparing', $page->mainAction($this->order(OrderStatus::Confirmed))['to']);
        $this->assertSame('ready', $page->mainAction($this->order(OrderStatus::Preparing))['to']);
        $this->assertSame('assign', $page->mainAction($this->order(OrderStatus::Ready))['type']);

        $cash = $this->order(OrderStatus::Delivered, ['payment_status' => PaymentStatus::Collected, 'collected_amount' => '25.00']);
        $this->assertSame('confirm', $page->mainAction($cash)['type']);

        $this->assertNull($page->mainAction($this->order(OrderStatus::Completed)));
    }

    public function test_road_orders_offer_a_call_to_the_courier(): void
    {
        $user = $this->makeCourier(onShift: true);
        $courier = Courier::query()->where('user_id', $user->id)->firstOrFail();
        $courier->forceFill(['phone' => '+998 90 111 22 33'])->save();

        $order = $this->order(OrderStatus::OnTheWay, ['courier_id' => $courier->id])->load('courier');

        $main = $this->cashier()->instance()->mainAction($order);

        $this->assertSame('call', $main['type']);
        $this->assertSame('tel:+998901112233', $main['href']);
    }

    public function test_advance_action_walks_an_order_to_ready(): void
    {
        $order = $this->order(OrderStatus::Pending);
        $page = $this->cashier();

        foreach (['confirmed', 'preparing', 'ready'] as $to) {
            $page->callAction('advance', arguments: ['order' => $order->id, 'to' => $to]);
        }

        $this->assertSame(OrderStatus::Ready, $order->refresh()->status);
    }

    public function test_cancel_action_cancels_but_not_a_delivered_order(): void
    {
        $open = $this->order(OrderStatus::Preparing);
        $delivered = $this->order(OrderStatus::Delivered, ['payment_status' => PaymentStatus::Collected, 'collected_amount' => '25.00']);
        $page = $this->cashier();

        $page->callAction('cancel', arguments: ['order' => $open->id]);
        $page->callAction('cancel', arguments: ['order' => $delivered->id]);

        $this->assertSame(OrderStatus::Cancelled, $open->refresh()->status);
        $this->assertSame(OrderStatus::Delivered, $delivered->refresh()->status);
    }

    public function test_menu_hides_cancel_for_orders_that_cannot_be_cancelled(): void
    {
        $page = $this->cashier()->instance();

        $actions = fn (Order $order): array => Arr::pluck(array_filter($page->menuItems($order), fn (array $item): bool => $item['type'] === 'action'), 'action');

        $this->assertContains('cancel', $actions($this->order(OrderStatus::Pending)));
        $this->assertNotContains('cancel', $actions($this->order(OrderStatus::Delivered)));
        $this->assertNotContains('cancel', $actions($this->order(OrderStatus::Completed)));
    }

    public function test_sections_switch_and_invalid_falls_back_to_the_queue(): void
    {
        $this->cashier()
            ->assertSet('section', 'queue')
            ->call('setSection', 'money')->assertSet('section', 'money')
            ->call('setSection', 'all')->assertSet('section', 'all')
            ->call('setSection', 'nope')->assertSet('section', 'queue');
    }

    public function test_empty_queue_explains_itself_and_pages_render(): void
    {
        $this->cashier()->assertOk()->assertSee(__('ux_cashier.queue_empty'));

        $this->order(OrderStatus::Pending);

        $this->cashier()->assertOk()
            ->assertSee(__('ux_cashier.main.accept'))
            ->assertSee('Ali Valiyev')
            ->call('setSection', 'all')->assertOk()
            ->call('setSection', 'money')->assertOk()->assertSee(__('ux_cashier.money.stand_title'));
    }

    public function test_translations_have_the_same_keys_in_all_languages(): void
    {
        $keys = fn (string $locale): array => array_keys(Arr::dot(require base_path("lang/{$locale}/ux_cashier.php")));

        $this->assertSame($keys('uz'), $keys('ru'));
        $this->assertSame($keys('uz'), $keys('en'));
    }
}
