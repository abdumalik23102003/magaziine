<?php

namespace Tests\Feature;

use App\Models\Courier;
use App\Models\CourierShift;
use App\Models\Order;
use App\Models\User;
use App\Services\Couriers\CourierService;
use Database\Seeders\CourierSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CourierSeederTest extends TestCase
{
    use RefreshDatabase;

    private function courier(string $email): Courier
    {
        return User::query()->where('email', $email)->firstOrFail()->courier;
    }

    public function test_seeding_twice_creates_no_duplicates(): void
    {
        $this->seed(CourierSeeder::class);
        $this->seed(CourierSeeder::class);

        $this->assertSame(4, Courier::query()->count());
        $this->assertSame(3, Order::query()->count());
        $this->assertSame(3, Courier::query()->active()->count());
        $this->assertSame(1, CourierShift::query()->whereNull('ended_at')->count());
        $this->assertSame(2, $this->courier('courier2@magaziine.test')->orders()->count());
    }

    public function test_reseeding_restores_a_removed_courier(): void
    {
        $this->seed(CourierSeeder::class);
        app(CourierService::class)->remove($this->courier('courier3@magaziine.test'));

        $this->seed(CourierSeeder::class);

        $this->assertNotNull($this->courier('courier3@magaziine.test'));
        $this->assertSame(4, Courier::withTrashed()->count());
    }

    public function test_busy_courier_cannot_be_removed(): void
    {
        $this->seed(CourierSeeder::class);

        $this->expectException(ValidationException::class);

        app(CourierService::class)->remove($this->courier('courier2@magaziine.test'));
    }

    public function test_candidate_can_be_found_by_phone_and_is_not_a_courier(): void
    {
        $this->seed(CourierSeeder::class);

        $user = app(CourierService::class)->findCustomerByPhone('+998900000005');

        $this->assertSame('candidate@magaziine.test', $user->email);
        $this->assertNull($user->courier);
    }
}
