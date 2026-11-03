<?php

namespace Database\Factories;

use App\Enums\ContentAspect;
use App\Enums\ContentStatus;
use App\Enums\ContentType;
use App\Models\Content;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Content>
 */
class ContentFactory extends Factory
{
    protected $model = Content::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'title' => fake()->sentence(3),
            'content_type' => ContentType::SingleImage,
            'aspect' => ContentAspect::Portrait,
            'status' => ContentStatus::Draft,
            'selected_version_id' => null,
            'media_url' => null,
            'news_source' => null,
            'news_url' => null,
            'text_style' => null,
            'image_style' => null,
            'draft_ready_at' => null,
        ];
    }
}
