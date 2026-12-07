<?php

namespace Database\Factories;

use App\Models\Content;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContentFile>
 */
class ContentFileFactory extends Factory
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

            'uploaded_by' => User::factory(),

            'file_name' => fake()->word().'.pdf',

            'file_path' => 'contents/'.fake()->uuid().'.pdf',

            'file_type' => 'application/pdf',

            'file_size' => fake()->numberBetween(
                100_000,
                10_000_000
            ),

            'version' => 1,

            'uploaded_at' => now(),
        ];
    }
}
