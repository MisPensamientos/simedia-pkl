<?php

namespace Database\Factories;

use App\Enums\VersionSource;
use App\Models\Content;
use App\Models\ContentVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContentVersion>
 */
class ContentVersionFactory extends Factory
{
    protected $model = ContentVersion::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'content_id' => Content::factory(),
            'label' => 'Versi User #1',
            'source' => VersionSource::User,
            'headline' => fake()->sentence(4),
            'caption' => fake()->paragraph(),
            'hashtags' => ['#sample'],
            'supporting_text' => null,
            'cover_category' => null,
            'cover_handle' => null,
            'slide_headlines' => null,
            'slide_bodies' => null,
            'slide_media_urls' => null,
            'slide_framings' => null,
            'user_edited' => true,
        ];
    }
}
