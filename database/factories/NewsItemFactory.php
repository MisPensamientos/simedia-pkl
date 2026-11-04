<?php

namespace Database\Factories;

use App\Enums\NewsScope;
use App\Models\NewsItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NewsItem>
 */
class NewsItemFactory extends Factory
{
    protected $model = NewsItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'scope' => NewsScope::National,
            'location_id' => null,
            'source' => fake()->randomElement(['Kompas', 'Detik', 'Kumparan', 'Narasi TV']),
            'title' => fake()->sentence(8),
            'summary' => fake()->sentence(16),
            'image_url' => null,
            'url' => 'https://'.fake()->unique()->domainName().'/read/'.fake()->unique()->slug(4),
            'published_at' => now()->subHours(fake()->numberBetween(1, 48)),
            'category' => 'Nasional',
            'is_breaking' => false,
        ];
    }

    /** A row tied to one city, the way the local feeds write it. */
    public function local(string $locationId): static
    {
        return $this->state(fn (): array => [
            'scope' => NewsScope::Local,
            'location_id' => $locationId,
            'category' => ucfirst(str_replace('loc-', '', $locationId)),
        ]);
    }
}
