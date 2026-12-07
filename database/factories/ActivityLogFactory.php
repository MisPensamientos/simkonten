<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ActivityLog>
 */
class ActivityLogFactory extends Factory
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

            'activity' => fake()->randomElement([
                'LOGIN',
                'UPLOAD_FILE',
                'REVIEW_CONTENT',
                'APPROVE_CONTENT',
                'REJECT_CONTENT',
                'RESCHEDULE_CONTENT',
                'PUBLISH_CONTENT',
            ]),

            'description' => fake()->sentence(),

            'created_at' => now(),
        ];
    }
}
