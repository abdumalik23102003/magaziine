<?php

namespace Tests\Feature;

use App\Support\Money;
use Tests\TestCase;

class BotMoneyTextTest extends TestCase
{
    public function test_lang_files_have_no_dollar_placeholders(): void
    {
        foreach (['uz', 'ru', 'en'] as $locale) {
            foreach (['bot', 'notify'] as $file) {
                $text = (string) file_get_contents(lang_path("{$locale}/{$file}.php"));

                $this->assertStringNotContainsString('$:', $text, "{$locale}/{$file}.php");
                $this->assertStringNotContainsString(':rate USD', $text, "{$locale}/{$file}.php");
            }
        }
    }

    public function test_cart_total_line_shows_som(): void
    {
        app()->setLocale('uz');

        $line = __('bot.cart.total', ['amount' => Money::display(150000)]);

        $this->assertStringContainsString("150 000 so'm", $line);
        $this->assertStringNotContainsString('$', $line);
    }

    public function test_order_placed_notification_shows_som(): void
    {
        app()->setLocale('uz');
        $text = __('notify.order_placed', [
            'number' => 'FM-00001',
            'items' => '• Olma',
            'total' => Money::display(250000),
            'address' => 'Toshkent',
        ], 'uz');

        $this->assertStringContainsString("250 000 so'm", $text);
        $this->assertStringNotContainsString('$', $text);
    }
}
