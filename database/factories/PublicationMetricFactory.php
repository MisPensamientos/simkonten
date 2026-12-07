<?php

namespace Database\Factories;

use App\Models\Publication;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PublicationMetric>
 */
class PublicationMetricFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'publication_id' => Publication::factory(),

            'views' => fake()->numberBetween(0, 100_000),

            'likes' => fake()->numberBetween(0, 10_000),

            'comments' => fake()->numberBetween(0, 2_000),

            'shares' => fake()->numberBetween(0, 5_000),

            'recorded_at' => now(),
        ];
    }
}
