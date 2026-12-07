<?php

namespace Tests\Feature;

use App\Filament\AdminNavigation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPanelNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_menu_class_exists(): void
    {
        foreach (AdminNavigation::layout() as [$collapsed, $classes]) {
            foreach ($classes as $class) {
                $this->assertTrue(class_exists($class), $class.' topilmadi');
            }
        }
    }

    public function test_admin_sees_the_grouped_menu(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get('/admin')
            ->assertOk()
            ->assertSee('Buyurtmalar')
            ->assertSee('Kuryerlar')
            ->assertSee('Mijozlar bilan ishlash')
            ->assertSee('Kassa terminali')
            ->assertSee('Kuryer hisobi')
            ->assertSee('Kirish boshqaruvi')
            ->assertSee('Standart til');
    }

    public function test_the_menu_hides_what_a_role_cannot_open(): void
    {
        $this->actingAs(User::factory()->operator()->create())->get('/admin')
            ->assertOk()
            ->assertDontSee('Kassa terminali')
            ->assertDontSee('Kuryer hisobotlari')
            ->assertDontSee('Standart til');
    }

    public function test_the_panel_theme_styles_are_injected(): void
    {
        $this->actingAs(User::factory()->moderator()->create())->get('/admin')
            ->assertOk()
            ->assertSee('.fi-sidebar-group-label', false);
    }
}
