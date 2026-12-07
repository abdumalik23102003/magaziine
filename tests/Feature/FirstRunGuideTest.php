<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class FirstRunGuideTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    public function test_all_locales_have_three_steps_for_both_roles(): void
    {
        foreach (['uz', 'ru', 'en'] as $locale) {
            $guide = require lang_path("{$locale}/ux_guide.php");

            foreach (['courier', 'cashier'] as $role) {
                $this->assertNotSame('', $guide[$role]['title']);

                foreach ([1, 2, 3] as $n) {
                    $this->assertNotSame('', $guide[$role][$n]['title'], "{$locale}.{$role}.{$n}");
                    $this->assertNotSame('', $guide[$role][$n]['text'], "{$locale}.{$role}.{$n}");
                }
            }
        }
    }

    public function test_courier_app_includes_the_guide(): void
    {
        app()->setLocale('en');

        $this->actingAs($this->makeCourier())->get('/courier')
            ->assertOk()
            ->assertSee('Start your shift')
            ->assertSee('fm_guide_courier_', false);
    }

    public function test_cashier_page_includes_the_guide(): void
    {
        app()->setLocale('en');

        $this->actingAs(User::factory()->admin()->create())->get('/admin/cashier')
            ->assertOk()
            ->assertSee('Navbatga qarang')
            ->assertSee('fm_guide_cashier_', false);
    }

    public function test_guide_is_remembered_in_the_browser_not_in_the_database(): void
    {
        $partial = (string) file_get_contents(resource_path('views/partials/first-run.blade.php'));

        $this->assertStringContainsString('localStorage', $partial);
        $this->assertStringContainsString('try {', $partial);
    }
}
