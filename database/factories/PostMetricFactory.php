<?php

namespace Database\Factories;

use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\PostMetric;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PostMetric>
 */
class PostMetricFactory extends Factory
{
    protected $model = PostMetric::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'content_id' => Content::factory(),
            'instagram_account_id' => InstagramAccount::factory(),
            'date' => now()->toDateString(),
            'likes' => fake()->numberBetween(10, 900),
            'comments' => fake()->numberBetween(0, 60),
            'views' => fake()->numberBetween(100, 20_000),
        ];
    }
}
