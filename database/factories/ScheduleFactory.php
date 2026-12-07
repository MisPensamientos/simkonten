<?php

namespace Database\Factories;

use App\Models\Content;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Schedule>
 */
class ScheduleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $oldDate = fake()->dateTimeBetween(
            '-30 days',
            '+10 days'
        );

        $newDate = fake()->dateTimeBetween(
            $oldDate,
            '+30 days'
        );

        return [
            'content_id' => Content::factory(),

            'old_scheduled_at' => $oldDate,

            'new_scheduled_at' => $newDate,

            'reason' => fake()->sentence(),

            'created_by' => User::factory()->admin(),

            'created_at' => now(),
        ];
    }
}
