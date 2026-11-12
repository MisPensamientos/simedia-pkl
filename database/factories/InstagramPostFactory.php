<?php

namespace Database\Factories;

use App\Models\InstagramPost;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InstagramPost>
 */
class InstagramPostFactory extends Factory
{
    protected $model = InstagramPost::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'location' => 'Aceh',
            'short_code' => fake()->unique()->bothify('POST-####'),
            'owner_username' => fake()->userName(),
            'caption' => fake()->sentence(),
            'hashtags' => ['#aceh'],
            'likes' => fake()->numberBetween(0, 5000),
            'comments' => fake()->numberBetween(0, 200),
            'type' => 'Image',
            'slide_count' => 1,
            'image_urls' => [],
            'usable' => null,
            'published_at' => now()->subDay(),
            'synced_at' => now(),
        ];
    }
}
