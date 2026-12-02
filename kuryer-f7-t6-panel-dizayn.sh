#!/usr/bin/env bash
set -euo pipefail
ROOT="$(pwd)"
if [ ! -f "$ROOT/artisan" ]; then echo "Loyiha ildizida ishga tushiring"; exit 1; fi
BK="$ROOT/storage/app/script-backups/$(date +%Y%m%d-%H%M%S)"
bk() { mkdir -p "$ROOT/$(dirname "$1")"; if [ -f "$ROOT/$1" ]; then mkdir -p "$BK/$(dirname "$1")"; cp "$ROOT/$1" "$BK/$1"; fi; }
patch() { bk "$1"; F="$1" A="$2" R="$3" perl -0pi -e 'BEGIN{$a=$ENV{A};$r=$ENV{R}} $i=index($_,$a); die "Anchor topilmadi: $ENV{F}\n" if $i<0; substr($_,$i,length($a))=$r' "$ROOT/$1"; }

bk app/Filament/AdminNavigation.php
cat > "$ROOT/app/Filament/AdminNavigation.php" <<'EOF'
<?php

namespace App\Filament;

use App\Filament\Pages\Cashier;
use App\Filament\Pages\CourierAccounts;
use App\Filament\Pages\CourierReports;
use App\Filament\Pages\ModerationQueue;
use App\Filament\Pages\StaffTelegram;
use App\Filament\Pages\SupportInbox;
use App\Filament\Resources\Activities\ActivityResource;
use App\Filament\Resources\Brands\BrandResource;
use App\Filament\Resources\CannedReplies\CannedReplyResource;
use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Couriers\CourierResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Posts\PostResource;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Units\UnitResource;
use App\Filament\Resources\Users\UserResource;
use Filament\Navigation\NavigationBuilder;
use Filament\Navigation\NavigationGroup;
use Filament\Pages\Dashboard;

/**
 * Admin panel chap menyusi: ochiladigan (dropdown) guruhlar. Elementlar o'z ruxsatiga qarab o'zi yashirinadi
 * (rol ko'rmaydigan sahifa menyuda chiqmaydi), elementi qolmagan guruh ham chiqmaydi.
 */
final class AdminNavigation
{
    /** Guruh nomi => [boshida yopiqmi, sinflar]. @return array<string, array{0: bool, 1: list<class-string>}> */
    public static function layout(): array
    {
        return [
            'Operatsion faoliyat' => [false, [
                Cashier::class,
                OrderResource::class,
                CourierResource::class,
                CourierAccounts::class,
                CourierReports::class,
                SupportInbox::class,
                ModerationQueue::class,
            ]],
            'Katalog' => [true, [
                ProductResource::class,
                CategoryResource::class,
                BrandResource::class,
                UnitResource::class,
            ]],
            'Kontent' => [true, [
                PostResource::class,
                CannedReplyResource::class,
            ]],
            'Sozlamalar' => [true, [
                StaffTelegram::class,
            ]],
            'Kirish boshqaruvi' => [false, [
                UserResource::class,
                ActivityResource::class,
            ]],
        ];
    }

    public static function build(NavigationBuilder $builder): NavigationBuilder
    {
        $groups = [];

        foreach (self::layout() as $label => [$collapsed, $classes]) {
            $items = [];

            foreach ($classes as $class) {
                if (class_exists($class)) {
                    array_push($items, ...$class::getNavigationItems());
                }
            }

            if ($items !== []) {
                $groups[] = NavigationGroup::make($label)->items($items)->collapsible()->collapsed($collapsed);
            }
        }

        return $builder->items(Dashboard::getNavigationItems())->groups($groups);
    }
}
EOF

bk resources/views/filament/partials/panel-theme.blade.php
cat > "$ROOT/resources/views/filament/partials/panel-theme.blade.php" <<'EOF'
<style>
    .dark .fi-body, .dark .fi-layout { background: #060607; }
    .dark .fi-sidebar, .dark .fi-sidebar-header, .dark .fi-topbar > div { background: #09090b; box-shadow: none; }
    .dark .fi-sidebar { border-right: 1px solid rgba(255, 255, 255, .06); }

    .fi-sidebar-group-label { font-size: .95rem; font-weight: 600; letter-spacing: 0; text-transform: none; opacity: .72; }
    .fi-sidebar-group-btn { padding-block: .6rem; }
    .fi-sidebar-item-btn { gap: .85rem; padding-block: .62rem; border-radius: .8rem; font-weight: 500; }
    .fi-sidebar-item-icon { width: 1.4rem; height: 1.4rem; }

    .dark .fi-sidebar-item.fi-active > .fi-sidebar-item-btn,
    .dark .fi-sidebar-item-active > .fi-sidebar-item-btn { background: rgba(255, 255, 255, .07); }
    .fi-sidebar-item.fi-active .fi-sidebar-item-label,
    .fi-sidebar-item.fi-active .fi-sidebar-item-icon,
    .fi-sidebar-item-active .fi-sidebar-item-label,
    .fi-sidebar-item-active .fi-sidebar-item-icon { color: #fbbf24; }

    .dark .fi-section { background: #101013; border-radius: 1.1rem; box-shadow: none; --tw-ring-color: rgba(255, 255, 255, .08); }
    .fi-header-heading { font-weight: 800; letter-spacing: -.01em; }
</style>
EOF

if ! grep -qF "AdminNavigation" "$ROOT/app/Providers/Filament/AdminPanelProvider.php"; then
patch app/Providers/Filament/AdminPanelProvider.php "            ->databaseNotifications()" "            ->databaseNotifications()
            ->defaultThemeMode(\Filament\Enums\ThemeMode::Dark)
            ->sidebarCollapsibleOnDesktop()
            ->maxContentWidth('full')
            ->navigation(fn (\Filament\Navigation\NavigationBuilder \$builder): \Filament\Navigation\NavigationBuilder => \App\Filament\AdminNavigation::build(\$builder))
            ->renderHook(\Filament\View\PanelsRenderHook::HEAD_END, fn () => view('filament.partials.panel-theme'))"
fi

bk tests/Feature/AdminPanelNavigationTest.php
cat > "$ROOT/tests/Feature/AdminPanelNavigationTest.php" <<'EOF'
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
            ->assertSee('Operatsion faoliyat')
            ->assertSee('Kassa terminali')
            ->assertSee('Kuryer hisobi')
            ->assertSee('Kirish boshqaruvi');
    }

    public function test_the_menu_hides_what_a_role_cannot_open(): void
    {
        $this->actingAs(User::factory()->operator()->create())->get('/admin')
            ->assertOk()
            ->assertDontSee('Kassa terminali')
            ->assertDontSee('Kuryer hisobotlari');
    }

    public function test_the_panel_theme_styles_are_injected(): void
    {
        $this->actingAs(User::factory()->moderator()->create())->get('/admin')
            ->assertOk()
            ->assertSee('.fi-sidebar-group-label', false);
    }
}
EOF

echo
echo "T7.6 tayyor. Ishga tushiring:"
echo "./vendor/bin/sail artisan optimize:clear"
echo "./vendor/bin/sail artisan view:clear"
echo "./vendor/bin/sail bin pint --dirty"
echo "./vendor/bin/sail artisan test --filter=AdminPanelNavigationTest"
