<?php

namespace Database\Factories;

use App\Models\CannedReply;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CannedReply>
 */
class CannedReplyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->unique()->words(2, true),
            'body' => fake()->sentence(),
            'locale' => 'uz',
        ];
    }

    public function locale(string $locale): static
    {
        return $this->state(['locale' => $locale]);
    }
}
