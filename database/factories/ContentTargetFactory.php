<?php

namespace Database\Factories;

use App\Models\Content;
use App\Models\ContentTarget;
use App\Models\InstagramAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContentTarget>
 */
class ContentTargetFactory extends Factory
{
    protected $model = ContentTarget::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'content_id' => Content::factory(),
            'instagram_account_id' => InstagramAccount::factory(),
            'template_id' => 'simedia-single-portal',
            'media_urls' => null,
            'preview_url' => null,
        ];
    }
}
