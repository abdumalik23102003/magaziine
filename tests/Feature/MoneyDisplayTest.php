<?php

namespace Tests\Feature;

use App\Support\CourierText;
use App\Support\Money;
use Tests\TestCase;

class MoneyDisplayTest extends TestCase
{
    public function test_display_formats_with_spaces_and_uz_suffix(): void
    {
        app()->setLocale('uz');

        $this->assertSame("1 250 000 so'm", Money::display(1250000));
        $this->assertSame("15 000 so'm", Money::display('15000.00'));
        $this->assertSame("0 so'm", Money::display(null));
    }

    public function test_display_rounds_fraction_to_whole_som(): void
    {
        app()->setLocale('uz');

        $this->assertSame("15 001 so'm", Money::display('15000.60'));
        $this->assertSame(15001, Money::roundSom(15000.5));
    }

    public function test_suffix_follows_locale(): void
    {
        app()->setLocale('ru');
        $this->assertSame('15 000 сум', Money::display(15000));

        app()->setLocale('en');
        $this->assertSame('15 000 UZS', Money::display(15000));
    }

    public function test_courier_text_uses_money_display_without_dollar(): void
    {
        app()->setLocale('uz');

        $text = CourierText::money('12500.00');

        $this->assertSame("12 500 so'm", $text);
        $this->assertStringNotContainsString('$', $text);
    }

    public function test_shop_config_is_in_som(): void
    {
        $this->assertSame(200000.0, (float) config('shop.free_delivery_from'));
        $this->assertSame(50000, config('shop.delivery_methods.express.fee'));
        $this->assertSame(20000, config('shop.delivery_methods.evening.fee'));
    }
}
