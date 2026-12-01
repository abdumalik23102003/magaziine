<?php

namespace Database\Factories;

use App\Enums\CourierStatus;
use App\Enums\CourierVehicle;
use App\Models\Courier;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Courier> */
class CourierFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'phone' => '+99890'.fake()->numerify('#######'),
            'vehicle' => CourierVehicle::None,
            'status' => CourierStatus::Active,
            'on_shift' => false,
            'on_pause' => false,
            'delivery_rate' => '0.00',
        ];
    }

    public function blocked(): static
    {
        return $this->state(['status' => CourierStatus::Blocked]);
    }

    public function onShift(): static
    {
        return $this->state(['on_shift' => true, 'shift_started_at' => now()]);
    }
}
