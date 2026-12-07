<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Live;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Reverb\ReverbServiceProvider;
use Tests\TestCase;

class LiveSetupTest extends TestCase
{
    use RefreshDatabase;

    private function enableLive(): void
    {
        config(['broadcasting.default' => 'reverb', 'live.enabled' => null, 'live.key' => 'test-key']);
    }

    public function test_live_is_off_by_default_in_tests(): void
    {
        $this->assertSame('null', config('broadcasting.default'));
        $this->assertFalse(Live::enabled());
    }

    public function test_live_needs_reverb_and_a_key(): void
    {
        config(['broadcasting.default' => 'reverb', 'live.enabled' => null, 'live.key' => null]);
        $this->assertFalse(Live::enabled());

        $this->enableLive();
        $this->assertTrue(Live::enabled());

        config(['live.enabled' => false]);
        $this->assertFalse(Live::enabled());
    }

    public function test_client_config_maps_scheme_and_port(): void
    {
        $this->enableLive();
        config(['live.scheme' => 'http', 'live.port' => 8080, 'live.host' => null]);

        $config = Live::clientConfig();
        $this->assertSame('ws', $config['scheme']);
        $this->assertSame(8080, $config['port']);
        $this->assertNull($config['host']);
        $this->assertSame('/broadcasting/auth', $config['authEndpoint']);

        config(['live.scheme' => 'https', 'live.host' => 'live.example.com']);

        $config = Live::clientConfig();
        $this->assertSame('wss', $config['scheme']);
        $this->assertSame('live.example.com', $config['host']);
    }

    public function test_admin_panel_loads_the_live_client_only_when_enabled(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->get('/admin')->assertOk()->assertDontSee('MAG_LIVE', false);

        $this->enableLive();

        $this->get('/admin')->assertOk()
            ->assertSee('MAG_LIVE', false)
            ->assertSee('js/live.js', false);
    }

    public function test_live_client_script_exists(): void
    {
        $this->assertFileExists(public_path('js/live.js'));
        $this->assertStringContainsString('window.MagLive', (string) file_get_contents(public_path('js/live.js')));
    }

    public function test_broadcast_auth_rejects_guests(): void
    {
        if (! class_exists(ReverbServiceProvider::class)) {
            $this->markTestSkipped('laravel/reverb o\'rnatilmagan.');
        }

        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test',
            'broadcasting.connections.reverb.options.host' => 'localhost',
            'broadcasting.connections.reverb.options.port' => 8080,
            'broadcasting.connections.reverb.options.scheme' => 'http',
            'broadcasting.connections.reverb.options.useTLS' => false,
        ]);

        $this->post('/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => 'private-orders.staff'])
            ->assertForbidden();
    }
}
