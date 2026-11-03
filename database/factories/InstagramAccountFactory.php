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
    protected $model = InstagramAccount::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $handle = fake()->unique()->userName();

        return [
            'user_id' => User::factory(),
            'connected_account_id' => null,
            'ig_user_id' => (string) fake()->numerify('1784########'),
            'username' => $handle,
            'profile_picture_url' => null,
            'location' => fake()->city(),
            'platform' => 'instagram',
            'template_id' => 'simedia-single-portal',
            'status' => 'connected',
            'external_status' => 'active',
            'connected_at' => now()->subDay(),
            'last_verified_at' => now()->subHour(),
            'last_error' => null,
            'superseded_at' => null,
            'superseded_reason' => null,
        ];
    }

    /** A disconnected row, which the UI shows in red and never lets publish. */
    public function disconnected(): static
    {
        return $this->state(fn (): array => [
            'status' => 'disconnected',
            'connected_at' => null,
            'last_verified_at' => null,
        ]);
    }
}
