<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Services\Api\ApiTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** API testlari uchun umumiy yordamchilar: token berish va tayyor sarlavhalar. */
abstract class ApiTestCase extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, string>
     */
    protected function as(User $user): array
    {
        $issued = app(ApiTokenService::class)->issue($user, 'test');

        return ['Authorization' => 'Bearer '.$issued['token'], 'Accept' => 'application/json'];
    }

    /**
     * @return array<string, string>
     */
    protected function guestHeaders(): array
    {
        return ['Accept' => 'application/json'];
    }
}
