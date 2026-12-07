<?php

namespace Database\Factories;

use App\Models\ContentType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContentType>
 */
class ContentTypeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $usedSlugs = ContentType::query()
            ->whereIn('slug', ContentType::CANONICAL_SLUGS)
            ->pluck('slug')
            ->all();

        $availableSlugs = array_values(array_diff(ContentType::CANONICAL_SLUGS, $usedSlugs));
        $slug = $availableSlugs[0] ?? null;

        return [
            'name' => $slug !== null ? ContentType::CANONICAL_LABELS[$slug] : fake()->unique()->words(2, true),
            'slug' => $slug,
            'description' => fake()->optional()->sentence(),
            'is_active' => true,
        ];
    }

    public function singleImage(): static
    {
        return $this->state(fn (): array => [
            'name' => ContentType::CANONICAL_LABELS['single_image'],
            'slug' => 'single_image',
            'is_active' => true,
        ]);
    }

    public function carousel(): static
    {
        return $this->state(fn (): array => [
            'name' => ContentType::CANONICAL_LABELS['carousel'],
            'slug' => 'carousel',
            'is_active' => true,
        ]);
    }

    public function reels(): static
    {
        return $this->state(fn (): array => [
            'name' => ContentType::CANONICAL_LABELS['reels'],
            'slug' => 'reels',
            'is_active' => true,
        ]);
    }

    public function story(): static
    {
        return $this->state(fn (): array => [
            'name' => ContentType::CANONICAL_LABELS['story'],
            'slug' => 'story',
            'is_active' => true,
        ]);
    }
}
