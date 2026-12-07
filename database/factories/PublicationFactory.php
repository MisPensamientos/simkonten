<?php

namespace Database\Factories;

use App\Models\Content;
use App\Models\Platform;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Publication>
 */
class PublicationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'content_id' => Content::factory(),

            'platform_id' => Platform::query()->inRandomOrder()->value('id')
                ?? Platform::factory(),

            'publication_url' => fake()->url(),

            'published_at' => fake()->dateTimeBetween(
                '-30 days',
                'now'
            ),
        ];
    }
}
