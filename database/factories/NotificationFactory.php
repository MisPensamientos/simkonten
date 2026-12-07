<?php

namespace Database\Factories;

use App\Models\Content;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Notification>
 */
class NotificationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),

            'content_id' => Content::factory(),

            'title' => fake()->sentence(4),

            'message' => fake()->sentence(12),

            'type' => fake()->randomElement([
                'deadline_reminder',
                'approval',
                'rejection',
                'reschedule',
                'overdue',
            ]),

            'read_at' => fake()->boolean(30)
                ? now()
                : null,

            'created_at' => now(),
        ];
    }
}
