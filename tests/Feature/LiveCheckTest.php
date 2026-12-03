<?php

namespace Tests\Feature;

use App\Support\LiveCheck;
use Tests\TestCase;

class LiveCheckTest extends TestCase
{
    private function goodReverb(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.app_id' => '1',
            'broadcasting.connections.reverb.key' => 'a1b2c3',
            'broadcasting.connections.reverb.secret' => 'd4e5f6',
        ]);
    }

    /** @param list<array{level: string, message: string}> $problems */
    private function errors(array $problems): int
    {
        return count(array_filter($problems, fn (array $p): bool => $p['level'] === 'error'));
    }

    public function test_it_reports_when_reverb_is_not_the_broadcaster(): void
    {
        $problems = LiveCheck::run(false);

        $this->assertGreaterThanOrEqual(1, $this->errors($problems));
        $this->assertStringContainsString('BROADCAST_CONNECTION', $problems[0]['message']);
    }

    public function test_production_rejects_dev_keys_http_and_localhost(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.app_id' => 'local',
            'broadcasting.connections.reverb.key' => 'local-dev-key',
            'broadcasting.connections.reverb.secret' => 'local-dev-secret',
            'live.scheme' => 'http',
            'live.host' => 'localhost',
            'live.port' => 8080,
            'queue.default' => 'database',
        ]);

        $problems = LiveCheck::run(true);

        $this->assertSame(4, $this->errors($problems));
        $this->assertSame(0, $this->errors(LiveCheck::run(false)));
    }

    public function test_a_correct_production_setup_has_no_problems(): void
    {
        $this->goodReverb();
        config(['live.scheme' => 'https', 'live.host' => 'shop.example.com', 'live.port' => 443, 'queue.default' => 'database']);

        $this->assertSame([], LiveCheck::run(true));

        config(['live.host' => null]);

        $this->assertSame([], LiveCheck::run(true));
    }

    public function test_the_command_exit_code_follows_the_errors(): void
    {
        $this->artisan('live:check')->assertExitCode(1);

        $this->goodReverb();

        $this->artisan('live:check')->assertExitCode(0);
    }
}
