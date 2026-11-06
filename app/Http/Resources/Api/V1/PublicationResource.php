<?php

namespace App\Http\Resources\Api\V1;

use App\Enums\PublicationState;
use App\Models\PublicationAttempt;
use App\Models\Schedule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A logical publication, shaped like the `Publication` type the grid reads.
 *
 * `publication_url` and `external_post_id` prefer the latest attempt but fall back to the last
 * successful one: a retry that failed must not hide the URL of the post that actually went out.
 *
 * @mixin Schedule
 */
class PublicationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $latest = $this->latestAttempt;
        $attemptsLoaded = $this->relationLoaded('attempts');
        $published = $attemptsLoaded
            ? $this->attempts
                ->sortByDesc('attempt_number')
                ->first(fn (PublicationAttempt $attempt): bool => $attempt->state === PublicationState::Published)
            : ($this->relationLoaded('latestPublishedAttempt') ? $this->latestPublishedAttempt : null);

        return [
            'id' => $this->id,
            'content_id' => $this->content_id,
            'account_id' => (string) $this->instagram_account_id,
            'state' => $this->state->value,
            'scheduled_at_utc' => $this->scheduled_at?->toIso8601String(),
            // When the post actually went out. The attempt's `at` is when the row was created, which
            // for a scheduled post is days or weeks earlier, so the pages need this column to bucket
            // a post on the right day.
            'published_at' => $this->published_at?->toIso8601String(),
            'mode' => (string) $this->mode,
            'attempts_count' => $attemptsLoaded
                ? $this->attempts->count()
                : (int) ($this->getAttribute('attempts_count') ?? 0),
            'latest_attempt' => $latest !== null ? new PublicationAttemptResource($latest) : null,
            'publication_url' => $latest?->publication_url ?? $published?->publication_url,
            'external_post_id' => $latest?->external_post_id ?? $published?->external_post_id,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
