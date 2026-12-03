<?php

namespace Database\Factories;

use App\Models\Apartment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Apartment> */
class ApartmentFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->city().' nuqtasi';

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numerify('###'),
            'address' => fake()->streetAddress(),
            'lat' => 41.3111,
            'lng' => 69.2797,
            'radius_km' => 10,
            'is_active' => true,
            'timezone' => 'Asia/Tashkent',
            'phone' => '+99890'.fake()->numerify('#######'),
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
