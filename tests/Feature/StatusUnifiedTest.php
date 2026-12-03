<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use Tests\TestCase;

class StatusUnifiedTest extends TestCase
{
    public function test_every_status_has_a_name_in_all_locales(): void
    {
        foreach (['uz', 'ru', 'en'] as $locale) {
            app()->setLocale($locale);

            foreach (OrderStatus::cases() as $status) {
                $this->assertNotSame('status.'.$status->value, $status->label(), "{$locale}: {$status->value}");
                $this->assertNotSame('', $status->label());
            }
        }
    }

    public function test_label_follows_the_locale(): void
    {
        app()->setLocale('uz');
        $this->assertSame('Yangi', OrderStatus::Pending->label());
        $this->assertSame("Yo'lda", OrderStatus::OnTheWay->label());

        app()->setLocale('ru');
        $this->assertSame('Готов', OrderStatus::Ready->label());

        app()->setLocale('en');
        $this->assertSame('Not delivered', OrderStatus::Failed->label());
    }

    public function test_bot_and_courier_use_the_same_name_as_the_enum(): void
    {
        $bot = (string) file_get_contents(app_path('Services/Telegram/Bot/OrderScreen.php'));
        $this->assertStringNotContainsString("t('status.", $bot);
        $this->assertStringContainsString('->status->label()', $bot);

        foreach (['order', '_now', '_order-card'] as $view) {
            $text = (string) file_get_contents(resource_path("views/courier/{$view}.blade.php"));
            $this->assertStringNotContainsString("courier.status.", $text, $view);
        }
    }

    public function test_every_status_has_a_color_in_both_apps(): void
    {
        foreach (['tma.css', 'courier.css'] as $file) {
            $css = (string) file_get_contents(public_path('css/'.$file));

            foreach (OrderStatus::cases() as $status) {
                $this->assertStringContainsString('.status-'.$status->value, $css, "{$file}: {$status->value}");
            }
        }
    }

    public function test_filament_colors_match_the_app_groups(): void
    {
        $this->assertSame('info', OrderStatus::Ready->getColor());
        $this->assertSame('info', OrderStatus::Preparing->getColor());
        $this->assertSame('primary', OrderStatus::OnTheWay->getColor());
        $this->assertSame('success', OrderStatus::Completed->getColor());
        $this->assertSame('danger', OrderStatus::Failed->getColor());
    }

    public function test_icon_exists_for_every_status(): void
    {
        foreach (OrderStatus::cases() as $status) {
            $this->assertNotSame('', $status->icon());
        }
    }
}
