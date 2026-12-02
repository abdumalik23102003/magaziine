<?php

namespace Tests\Feature;

use App\Filament\Pages\QaCenter;
use App\Models\Courier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class QaCenterTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['qa.enabled' => true]);
    }

    public function test_admin_opens_the_page_and_sees_people(): void
    {
        User::factory()->create(['name' => 'Test Mijoz Bir']);

        $this->actingAs(User::factory()->admin()->create())->get('/admin/qa-center')
            ->assertOk()
            ->assertSee('Test Mijoz Bir');
    }

    public function test_page_is_closed_for_non_admins_and_when_disabled(): void
    {
        $operator = User::factory()->create();
        $operator->forceFill(['role' => 'operator'])->save();

        $this->actingAs($operator)->get('/admin/qa-center')->assertForbidden();

        config(['qa.enabled' => false]);
        $this->actingAs(User::factory()->admin()->create())->get('/admin/qa-center')->assertForbidden();
    }

    public function test_link_action_creates_a_one_time_link(): void
    {
        $customer = User::factory()->create();

        $this->actingAs(User::factory()->admin()->create());

        $component = Livewire::test(QaCenter::class)->call('link', $customer->id, 'customer');

        $this->assertStringContainsString('/qa/enter/', $component->get('links')[$customer->id.':customer']);
    }

    public function test_link_for_a_non_courier_is_refused(): void
    {
        $customer = User::factory()->create();

        $this->actingAs(User::factory()->admin()->create());

        $component = Livewire::test(QaCenter::class)->call('link', $customer->id, 'courier');

        $this->assertArrayNotHasKey($customer->id.':courier', $component->get('links'));
    }

    public function test_make_courier_creates_a_courier_profile(): void
    {
        $customer = User::factory()->create();

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(QaCenter::class)->call('makeCourier', $customer->id);

        $this->assertTrue(Courier::query()->where('user_id', $customer->id)->exists());
    }

    public function test_open_as_switches_the_session_to_the_customer(): void
    {
        $customer = User::factory()->create();

        $this->withSession([])->actingAs(User::factory()->admin()->create());

        Livewire::test(QaCenter::class)->call('openAs', $customer->id, 'customer')->assertRedirect(route('tma.home'));

        $this->assertAuthenticatedAs($customer);
    }

    public function test_menu_lists_qa_center_only_when_enabled_for_admin(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get('/admin')->assertOk()->assertSee('QA markazi');

        config(['qa.enabled' => false]);
        $this->actingAs(User::factory()->admin()->create())->get('/admin')->assertOk()->assertDontSee('QA markazi');
    }
}
