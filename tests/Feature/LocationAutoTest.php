<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LocationAutoTest extends TestCase
{
    use RefreshDatabase;

    private function fakeIpProvider(): void
    {
        Http::fake(['get.geojs.io/*' => Http::response(['city' => 'Tashkent', 'country' => 'Uzbekistan', 'country_code' => 'UZ'])]);
    }

    public function test_city_is_detected_from_the_ip_without_asking_anything(): void
    {
        $this->fakeIpProvider();

        $this->postJson('/location/approximate')->assertOk()->assertJson(['name' => 'Tashkent, UZ']);
        $this->get('/')->assertOk()->assertSee('Tashkent, UZ');

        Http::assertSent(fn (Request $r) => $r->url() === 'https://get.geojs.io/v1/ip/geo.json');
    }

    public function test_a_public_visitor_ip_is_looked_up(): void
    {
        $this->fakeIpProvider();

        $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])->postJson('/location/approximate')->assertOk();

        Http::assertSent(fn (Request $r) => $r->url() === 'https://get.geojs.io/v1/ip/geo/8.8.8.8.json');
    }

    public function test_provider_failure_returns_an_error(): void
    {
        Http::fake(['*' => Http::response('down', 500)]);

        $this->postJson('/location/approximate')->assertUnprocessable();
    }

    public function test_ip_lookup_can_be_disabled(): void
    {
        Http::fake();
        config(['location.ip_url' => '']);

        $this->postJson('/location/approximate')->assertUnprocessable();

        Http::assertNothingSent();
    }

    public function test_location_urls_are_relative_so_https_tunnels_work(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('data-url="/location/resolve"', false)
            ->assertSee('data-approximate-url="/location/approximate"', false);
    }

    public function test_location_check_reports_a_blocked_provider(): void
    {
        Http::fake(['*' => Http::response('blocked', 403)]);

        $this->artisan('location:check')->expectsOutputToContain('HTTP 403')->assertFailed();
    }

    public function test_location_check_succeeds(): void
    {
        Http::fake(['*' => Http::response(['display_name' => 'Tashkent, Uzbekistan'])]);

        $this->artisan('location:check')->expectsOutputToContain('Tashkent')->assertSuccessful();
    }
}
