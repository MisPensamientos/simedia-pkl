<?php

namespace Database\Factories;

use App\Enums\PublicationState;
use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\Schedule;
use App\Models\User;
use App\Services\Publishing\PublicationService;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Schedule>
 */
class ScheduleFactory extends Factory
{
    protected $model = Schedule::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'content_id' => Content::factory(),
            'instagram_account_id' => InstagramAccount::factory(),
            'state' => PublicationState::Pending,
            'scheduled_at' => null,
            'mode' => PublicationService::MODE_MANUAL,
        ];
    }

    public function published(): static
    {
        return $this->state(fn (): array => ['state' => PublicationState::Published]);
    }
}
