<?php

namespace Database\Factories;

use App\Enums\Sentiment;
use App\Models\SentimentPost;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SentimentPost>
 */
class SentimentPostFactory extends Factory
{
    protected $model = SentimentPost::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'keyword' => 'kalteng',
            'short_code' => fake()->unique()->bothify('SENT-####'),
            'url' => 'https://www.instagram.com/p/'.fake()->bothify('SENT####'),
            'owner_username' => fake()->userName(),
            'caption' => fake()->sentence(),
            'hashtags' => ['#kalteng'],
            'likes' => fake()->numberBetween(0, 5000),
            'comments' => fake()->numberBetween(0, 200),
            'rank' => 1,
            'score' => 0,
            'ranked_at' => now(),
            'type' => 'Image',
            'slide_count' => 1,
            'image_urls' => [],
            'published_at' => now()->subDay(),
            'synced_at' => now(),
            'sentiment' => Sentiment::Positive,
            'sentiment_reason' => fake()->sentence(),
            'sentiment_at' => now(),
        ];
    }
}
