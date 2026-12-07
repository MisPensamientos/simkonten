<?php

namespace Database\Factories;

use App\Models\InstagramAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InstagramAccount>
 */
class InstagramAccountFactory extends Factory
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

            'connected_account_id' => 'ca_'.fake()->unique()->bothify('????????????????'),

            'ig_user_id' => (string) fake()->unique()->numberBetween(1000000000, 9999999999),
            'username' => fake()->unique()->userName(),

            'status' => InstagramAccount::STATUS_CONNECTED,
            'external_status' => null,

            'connected_at' => now(),
            'last_verified_at' => now(),
            'last_error' => null,
        ];
    }

    /**
     * Akun dengan status terhubung.
     */
    public function connected(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => InstagramAccount::STATUS_CONNECTED,
            'connected_at' => now(),
            'last_error' => null,
        ]);
    }

    /**
     * Akun dengan status terputus.
     */
    public function disconnected(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => InstagramAccount::STATUS_DISCONNECTED,
        ]);
    }

    /**
     * Akun dengan status error.
     */
    public function errored(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => InstagramAccount::STATUS_ERROR,
            'last_error' => 'Connection expired',
        ]);
    }

    /**
     * Akun yang pemetaan koneksinya belum diverifikasi identitasnya.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'ig_user_id' => null,
            'username' => null,
            'last_verified_at' => null,
        ]);
    }
}
