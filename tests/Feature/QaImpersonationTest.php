<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Accounts\QaImpersonation;
use App\Services\Reporting\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class QaImpersonationTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['qa.enabled' => true, 'qa.allow_production' => false]);
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();

        return $admin;
    }

    private function staff(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();

        return $user;
    }

    public function test_config_defaults_are_safe(): void
    {
        $this->assertFalse((bool) config('qa.allow_production'));
        $this->assertTrue((bool) config('qa.fake_telegram'));
    }

    public function test_admin_link_opens_customer_mini_app_without_telegram(): void
    {
        $customer = User::factory()->create();
        $url = app(QaImpersonation::class)->issueLink($this->admin(), $customer, 'customer');

        $this->get($url)->assertRedirect(route('tma.home'));
        $this->get('/tma')->assertOk();
    }

    public function test_link_works_only_once(): void
    {
        $url = app(QaImpersonation::class)->issueLink($this->admin(), User::factory()->create(), 'customer');

        $this->get($url)->assertRedirect();
        $this->post('/qa/stop');
        $this->get($url)->assertNotFound();
    }

    public function test_courier_link_opens_courier_app_without_telegram(): void
    {
        $courier = $this->makeCourier(name: 'Ali Kuryer');
        DB::table('users')->where('id', $courier->id)->update(['telegram_id' => null]);

        $url = app(QaImpersonation::class)->issueLink($this->admin(), $courier->fresh(), 'courier');

        $this->get($url)->assertRedirect(route('courier.home'));
        $this->get('/courier')->assertOk()->assertSee('Ali Kuryer');
    }

    public function test_courier_role_for_a_non_courier_is_refused(): void
    {
        $this->expectException(\DomainException::class);

        app(QaImpersonation::class)->issueLink($this->admin(), User::factory()->create(), 'courier');
    }

    public function test_only_admin_can_issue_links(): void
    {
        $this->expectException(\DomainException::class);

        app(QaImpersonation::class)->issueLink($this->staff('operator'), User::factory()->create(), 'customer');
    }

    public function test_staff_and_other_admins_cannot_be_impersonated(): void
    {
        $service = app(QaImpersonation::class);
        $admin = $this->admin();

        foreach (['admin', 'moderator', 'operator', 'partner'] as $role) {
            try {
                $service->issueLink($admin, $this->staff($role), 'customer');
                $this->fail("{$role} hisobiga kirish mumkin bo'lmasligi kerak edi");
            } catch (\DomainException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_everything_is_closed_when_disabled_or_in_production(): void
    {
        $url = app(QaImpersonation::class)->issueLink($this->admin(), User::factory()->create(), 'customer');

        config(['qa.enabled' => false]);
        $this->get($url)->assertNotFound();

        config(['qa.enabled' => true]);
        $this->app->detectEnvironment(fn () => 'production');
        $this->get($url)->assertNotFound();
    }

    public function test_exit_from_link_session_logs_out_and_never_restores_admin(): void
    {
        $url = app(QaImpersonation::class)->issueLink($this->admin(), User::factory()->create(), 'customer');

        $this->get($url);
        $this->post('/qa/stop')->assertRedirect('/');

        $this->assertGuest();
    }

    public function test_exit_in_the_admins_own_browser_restores_the_admin(): void
    {
        $admin = $this->admin();
        $customer = User::factory()->create();

        $this->withSession([
            'qa.as_user_id' => $customer->id,
            'qa.as_role' => 'customer',
            'qa.admin_id' => $admin->id,
            'qa.impersonator_id' => $admin->id,
        ])->actingAs($customer)->post('/qa/stop')->assertRedirect('/admin');

        $this->assertAuthenticatedAs($admin);
    }

    public function test_actions_during_qa_are_audited_with_the_real_admin(): void
    {
        $admin = $this->admin();
        $customer = User::factory()->create();

        $this->withSession([
            'qa.as_user_id' => $customer->id,
            'qa.as_role' => 'customer',
            'qa.admin_id' => $admin->id,
        ])->actingAs($customer)->get('/tma');

        app(AuditLogger::class)->record('qa.test', null, null, ['a' => 1], $customer);

        $log = AuditLog::query()->where('action', 'qa.test')->latest('id')->firstOrFail();

        $this->assertSame($admin->id, $log->new_values['_via_admin']);
    }

    public function test_plain_customer_without_telegram_is_still_sent_to_sign_in(): void
    {
        $this->actingAs(User::factory()->create())->get('/tma')->assertRedirect(route('tma.login'));
    }
}
