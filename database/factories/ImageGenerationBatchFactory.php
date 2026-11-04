<?php

namespace Database\Factories;

use App\Enums\ImageGenerationBatchStatus;
use App\Models\Content;
use App\Models\ImageGenerationBatch;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ImageGenerationBatch>
 */
class ImageGenerationBatchFactory extends Factory
{
    protected $model = ImageGenerationBatch::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'content_id' => Content::factory(),
            'user_id' => User::factory(),
            'version_id' => null,
            'status' => ImageGenerationBatchStatus::Pending,
            'slide_count' => 1,
            'scene_plan' => null,
            'error' => null,
        ];
    }
}
