<?php

namespace Database\Factories;

use App\Models\ContentType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Content>
 */
class ContentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'content_type_id' => ContentType::factory(),

            'created_by' => User::factory(),

            'title' => fake()->sentence(4),

            'description' => fake()->optional()->paragraph(),

            'status' => 'DRAFT',

            'scheduled_at' => fake()->dateTimeBetween(
                '+1 day',
                '+30 days'
            ),
        ];
    }

    public function draft(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'DRAFT',
        ]);
    }

    public function inProgress(): static
    {
        return $this->approved();
    }

    public function submitted(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'SUBMITTED',
            'submitted_at' => now(),
        ]);
    }

    public function revision(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'REVISION',
            'review_note' => 'Perbaiki konten.',
        ]);
    }

    public function approved(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'APPROVED',
            'submitted_at' => now()->subDay(),
            'reviewed_at' => now()->subHours(2),
            'approved_at' => now()->subHours(2),
        ]);
    }

    public function published(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'PUBLISHED',
        ]);
    }
}
