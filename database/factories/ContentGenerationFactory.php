<?php

namespace Database\Factories;

use App\Enums\AiGenerationStatus;
use App\Models\Content;
use App\Models\ContentGeneration;
use App\Models\ContentVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContentGeneration>
 */
class ContentGenerationFactory extends Factory
{
    protected $model = ContentGeneration::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'content_id' => Content::factory(),
            'user_id' => User::factory(),
            'status' => AiGenerationStatus::Pending,
            'scope' => 'all',
            'input' => null,
            'output' => null,
            'version_id' => null,
            'error' => null,
            'provider' => null,
            'model' => null,
        ];
    }

    /** A finished request pointing at the version it produced. */
    public function completed(ContentVersion $version): static
    {
        return $this->state(fn (): array => [
            'status' => AiGenerationStatus::Completed,
            'version_id' => $version->id,
            'output' => ['headline' => 'Generated headline'],
            'provider' => 'river',
        ]);
    }
}
