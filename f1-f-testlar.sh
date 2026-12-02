#!/usr/bin/env bash
set -euo pipefail
ROOT="$(pwd)"
if [ ! -f "$ROOT/artisan" ]; then echo "Loyiha ildizida ishga tushiring"; exit 1; fi
for f in app/Services/QaImpersonation.php app/Filament/Pages/QaCenter.php app/Filament/Pages/QaOrderConsole.php app/Models/QaMessage.php database/seeders/QaScenarioSeeder.php; do
  if [ ! -f "$ROOT/$f" ]; then echo "Avval f1-a ... f1-e skriptlarini yurgizing ($f yo'q)"; exit 1; fi
done
BK="$ROOT/storage/app/script-backups/$(date +%Y%m%d-%H%M%S)"
mkdir -p "$BK"

if [ -f "$ROOT/tests/Feature/QaSafetyTest.php" ]; then
  mkdir -p "$BK/tests/Feature"
  cp "$ROOT/tests/Feature/QaSafetyTest.php" "$BK/tests/Feature/QaSafetyTest.php"
fi

# Bu skript faqat test qo'shadi: ilova kodiga tegmaydi.
# Mavjud testlar (QaImpersonationTest, QaCenterTest, QaOrderConsoleTest, QaOutboxTest, QaScenarioTest) qoplamagan joylar yoziladi.
cat > "$ROOT/tests/Feature/QaSafetyTest.php" <<'EOF'
<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Filament\Pages\QaOrderConsole;
use App\Models\AuditLog;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\CourierOrderService;
use App\Services\QaImpersonation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

/** QA (test rejimi) xavfsizligi: yopiq joylar, faqat admin, audit va fake Telegram. */
class QaSafetyTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['qa.enabled' => true, 'qa.allow_production' => false, 'qa.fake_telegram' => true]);
    }

    private function staff(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();

        return $user;
    }

    private function order(OrderStatus $status, ?User $owner = null): Order
    {
        return Order::create([
            'user_id' => ($owner ?? User::factory()->create())->id,
            'customer_name' => 'Ali',
            'status' => $status,
            'total_price' => '12.00',
            'cash_due' => '12.00',
        ]);
    }

    // ------------------------------------------------------------------ kirish yopiqligi

    public function test_admin_pages_are_closed_in_production_unless_explicitly_allowed(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $this->actingAs(User::factory()->admin()->create());

        $this->get('/admin/qa-center')->assertForbidden();
        $this->get('/admin/qa-orders')->assertForbidden();

        config(['qa.allow_production' => true]);

        $this->get('/admin/qa-center')->assertOk();
        $this->get('/admin/qa-orders')->assertOk();
    }

    public function test_order_console_is_closed_for_moderators_and_operators(): void
    {
        foreach (['moderator', 'operator'] as $role) {
            $this->actingAs($this->staff($role))->get('/admin/qa-orders')->assertForbidden();
            $this->actingAs($this->staff($role))->get('/admin/qa-center')->assertForbidden();
        }
    }

    public function test_menu_shows_both_qa_pages_only_when_enabled(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get('/admin')
            ->assertOk()
            ->assertSee('QA markazi')
            ->assertSee('QA buyurtma konsoli');

        config(['qa.enabled' => false]);

        $this->actingAs(User::factory()->admin()->create())->get('/admin')
            ->assertOk()
            ->assertDontSee('QA markazi')
            ->assertDontSee('QA buyurtma konsoli');
    }

    public function test_stop_route_is_closed_when_disabled(): void
    {
        config(['qa.enabled' => false]);

        $this->post('/qa/stop')->assertNotFound();
    }

    public function test_expired_link_is_refused(): void
    {
        config(['qa.link_ttl' => 60]);

        $url = app(QaImpersonation::class)->issueLink(User::factory()->admin()->create(), User::factory()->create(), 'customer');

        $this->travel(2)->minutes();

        $this->get($url)->assertNotFound();
        $this->assertGuest();
    }

    public function test_impersonated_customer_does_not_gain_admin_panel_access(): void
    {
        $url = app(QaImpersonation::class)->issueLink(User::factory()->admin()->create(), User::factory()->create(), 'customer');

        $this->get($url)->assertRedirect();
        $this->get('/admin')->assertForbidden();
    }

    public function test_start_refuses_staff_targets_and_leaves_the_session_untouched(): void
    {
        $admin = User::factory()->admin()->create();

        foreach (['admin', 'moderator', 'operator', 'partner'] as $role) {
            try {
                app(QaImpersonation::class)->start($admin, $this->staff($role), 'customer');
                $this->fail("{$role} nomidan kirish mumkin bo'lmasligi kerak edi");
            } catch (\DomainException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertFalse(session()->has('qa.as_user_id'));
        $this->assertGuest();
    }

    // ------------------------------------------------------------------ audit

    public function test_link_login_and_logout_are_audited(): void
    {
        $url = app(QaImpersonation::class)->issueLink(User::factory()->admin()->create(), User::factory()->create(), 'customer');

        $this->assertSame(1, AuditLog::query()->where('action', 'qa.link.issued')->count());

        $this->get($url);
        $this->assertSame(1, AuditLog::query()->where('action', 'qa.impersonation.start')->count());

        $this->post('/qa/stop');
        $this->assertSame(1, AuditLog::query()->where('action', 'qa.impersonation.stop')->count());
    }

    public function test_via_admin_is_absent_outside_a_qa_session(): void
    {
        $customer = User::factory()->create();

        app(AuditLogger::class)->record('qa.plain', null, null, ['a' => 1], $customer);

        $log = AuditLog::query()->where('action', 'qa.plain')->firstOrFail();
        $this->assertArrayNotHasKey('_via_admin', $log->new_values);
    }

    public function test_via_admin_is_not_added_when_qa_is_disabled(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->create();

        config(['qa.enabled' => false]);

        $this->withSession([
            'qa.as_user_id' => $customer->id,
            'qa.as_role' => 'customer',
            'qa.admin_id' => $admin->id,
        ])->actingAs($customer)->get('/');

        app(AuditLogger::class)->record('qa.disabled', null, null, ['a' => 1], $customer);

        $log = AuditLog::query()->where('action', 'qa.disabled')->firstOrFail();
        $this->assertArrayNotHasKey('_via_admin', $log->new_values);
    }

    // ------------------------------------------------------------------ fake Telegram

    public function test_courier_flow_sends_no_http_request_in_fake_mode(): void
    {
        config(['telegram.bot_token' => 'test-token']);
        Http::fake();

        $courierUser = $this->makeCourier(onShift: true, name: 'Ali Kuryer');
        $courier = Courier::query()->where('user_id', $courierUser->id)->firstOrFail();

        $customer = User::factory()->create();
        $customer->forceFill(['telegram_id' => 9000000010, 'locale' => 'uz'])->save();

        $order = $this->order(OrderStatus::Ready, $customer);
        $service = app(CourierOrderService::class);

        $service->take($courier, $order->id);
        $service->advance($courier, $order->id);
        $service->advance($courier, $order->id);
        $service->collect($courier, $order->id);

        $this->assertSame(OrderStatus::Delivered, $order->refresh()->status);
        Http::assertNothingSent();
    }

    // ------------------------------------------------------------------ konsol: faqat holat mashinasi

    public function test_console_cannot_move_final_or_delivered_orders_to_cancelled(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $completed = $this->order(OrderStatus::Completed);
        $delivered = $this->order(OrderStatus::Delivered);

        foreach ([$completed, $delivered] as $order) {
            Livewire::test(QaOrderConsole::class)
                ->call('selectOrder', $order->id)
                ->call('moveTo', 'cancelled');
        }

        $this->assertSame(OrderStatus::Completed, $completed->refresh()->status);
        $this->assertSame(OrderStatus::Delivered, $delivered->refresh()->status);
    }

    public function test_console_actions_are_forbidden_for_non_admins(): void
    {
        $order = $this->order(OrderStatus::Pending);

        $this->actingAs($this->staff('operator'));

        Livewire::test(QaOrderConsole::class)->assertForbidden();

        $this->assertSame(OrderStatus::Pending, $order->refresh()->status);
    }
}
EOF

echo
echo "FAZA 1, sessiya F tayyor. Yurgizing:"
echo "  ./vendor/bin/sail artisan test --filter=QaSafetyTest"
echo "  ./vendor/bin/sail artisan test --filter=Qa"
echo "  ./vendor/bin/sail artisan test"
echo "Hammasi yashil bo'lsa FAZA 1 qabul qilinadi (TZ 11.4: qo'lda tekshirish)."
