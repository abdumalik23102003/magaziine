<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Services\Orders\OrderStateMachine;
use Illuminate\Support\Facades\Lang;
use Tests\TestCase;

class OrderStatusTest extends TestCase
{
    public function test_old_names_still_point_to_the_new_statuses(): void
    {
        $this->assertSame(OrderStatus::Preparing, OrderStatus::Processing);
        $this->assertSame(OrderStatus::OnTheWay, OrderStatus::Shipped);
        $this->assertSame('on_the_way', OrderStatus::Shipped->value);
    }

    public function test_every_status_has_a_label_a_color_and_a_badge(): void
    {
        foreach (OrderStatus::cases() as $status) {
            $this->assertNotSame('', $status->label());
            $this->assertStringNotContainsString('_', $status->label());
            $this->assertNotSame('', $status->getColor());
            $this->assertStringContainsString('border-', $status->badgeClass());
        }
    }

    public function test_the_customer_sees_four_steps(): void
    {
        $this->assertSame(0, OrderStatus::Pending->step());
        $this->assertSame(0, OrderStatus::Confirmed->step());
        $this->assertSame(1, OrderStatus::Assigned->step());
        $this->assertSame(2, OrderStatus::Arrived->step());
        $this->assertSame(3, OrderStatus::Delivered->step());
        $this->assertSame(3, OrderStatus::Completed->step());
        $this->assertNull(OrderStatus::Cancelled->step());
        $this->assertNull(OrderStatus::Failed->step());
    }

    public function test_the_customer_can_edit_until_the_courier_leaves(): void
    {
        foreach ([OrderStatus::Pending, OrderStatus::Confirmed, OrderStatus::Preparing, OrderStatus::Ready, OrderStatus::Assigned] as $status) {
            $this->assertTrue($status->isCustomerEditable(), $status->value);
        }

        foreach ([OrderStatus::OnTheWay, OrderStatus::Arrived, OrderStatus::Delivered, OrderStatus::Completed, OrderStatus::Cancelled, OrderStatus::Failed] as $status) {
            $this->assertFalse($status->isCustomerEditable(), $status->value);
        }
    }

    public function test_only_completed_and_cancelled_are_final(): void
    {
        $final = array_filter(OrderStatus::cases(), fn (OrderStatus $s): bool => $s->isFinal());

        $this->assertEqualsCanonicalizing([OrderStatus::Completed, OrderStatus::Cancelled], array_values($final));
    }

    public function test_the_transition_table_is_consistent(): void
    {
        $machine = new OrderStateMachine;

        foreach (OrderStatus::cases() as $from) {
            $targets = $machine->allowed($from);

            if ($from->isFinal()) {
                $this->assertSame([], $targets, $from->value);

                continue;
            }

            $this->assertNotEmpty($targets, $from->value);
            $this->assertNotContains($from, $targets, $from->value);
        }
    }

    public function test_status_texts_exist_in_every_language(): void
    {
        $notified = ['pending', 'confirmed', 'preparing', 'assigned', 'on_the_way', 'arrived', 'delivered', 'failed', 'cancelled'];

        foreach (['uz', 'ru', 'en'] as $locale) {
            foreach (OrderStatus::cases() as $status) {
                $this->assertTrue(Lang::has('bot.status.'.$status->value, $locale, false), "bot.status.{$status->value} ({$locale})");
            }

            foreach ($notified as $key) {
                $this->assertTrue(Lang::has('notify.status.'.$key, $locale, false), "notify.status.{$key} ({$locale})");
            }

            // Bu holatlarda mijozga xabar yuborilmaydi.
            foreach (['ready', 'completed'] as $key) {
                $this->assertFalse(Lang::has('notify.status.'.$key, $locale, false), "notify.status.{$key} ({$locale})");
            }
        }
    }
}
