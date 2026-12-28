<?php

namespace App\Jobs;

use App\Enums\ContentStatus;
use App\Enums\PublicationState;
use App\Exceptions\Publishing\ComposioException;
use App\Models\Content;
use App\Models\PublicationAttempt;
use App\Models\PublicationStateLog;
use App\Models\Schedule;
use App\Services\Cache\SimediaCache;
use App\Services\Publishing\InstagramPublisher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Sends one publication to Instagram.
 *
 * The claim is taken under a row lock, the provider call happens outside any transaction, and the
 * outcome is recorded as it actually is: `UNKNOWN` when the provider could not confirm either way,
 * `FAILED` when it definitely refused. `failed()` turns a worker death into `UNKNOWN` so a schedule
 * can never sit in `SUBMITTING` forever.
 */
class PublishPublicationJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** Must stay below the queue's `retry_after`, or a slow publish could be reserved twice. */
    public int $timeout = 420;

    public function __construct(public readonly int $scheduleId)
    {
        $this->onQueue('publish');
    }

    public function handle(InstagramPublisher $publisher): void
    {
        $lock = Cache::lock("simedia:publish:{$this->scheduleId}", 480);

        if (! $lock->get()) {
            Log::info('PublishPublicationJob: publish lock already held, skipped.', [
                'schedule_id' => $this->scheduleId,
            ]);

            return;
        }

        try {
            $claimed = $this->claim();

            if ($claimed === null) {
                return;
            }

            [$schedule, $attempt] = $claimed;

            try {
                $result = $publisher->publish($schedule);
            } catch (ComposioException $exception) {
                $uncertain = $exception->statusCode === null || $exception->statusCode >= 500;

                if ($uncertain) {
                    $this->markUnknown($schedule, $exception->getMessage());
                } else {
                    $this->markFailed($schedule, $exception->getMessage());
                }

                throw $exception;
            } catch (Throwable $exception) {
                $this->markFailed($schedule, $exception->getMessage());

                throw $exception;
            }

            DB::transaction(function () use ($schedule, $attempt, $result): void {
                $schedule->forceFill([
                    'state' => PublicationState::Published,
                    'published_at' => $result->publishedAt ?? now(),
                ])->save();

                $attempt->forceFill([
                    'state' => PublicationState::Published,
                    'external_container_id' => $result->externalContainerId,
                    'external_post_id' => $result->externalPostId,
                    'publication_url' => $result->publicationUrl,
                    'error' => null,
                ])->save();

                Content::query()->whereKey($schedule->content_id)
                    ->update(['status' => ContentStatus::Published->value]);

                PublicationStateLog::query()->create([
                    'schedule_id' => $schedule->id,
                    'publication_attempt_id' => $attempt->id,
                    'to_state' => PublicationState::Published->value,
                    'note' => 'Published: '.$result->externalPostId,
                ]);
            });

            $cache = app(SimediaCache::class);
            $cache->forgetAnalytics((int) $schedule->user_id);
            $cache->bumpSyncVersion((int) $schedule->user_id);
        } finally {
            $lock->release();
        }
    }

    /**
     * A worker that died mid-publish leaves an uncertain outcome, not a definite failure.
     */
    public function failed(?Throwable $exception): void
    {
        $schedule = Schedule::query()->find($this->scheduleId);

        if (! $schedule instanceof Schedule || $schedule->state !== PublicationState::Submitting) {
            return;
        }

        $this->markUnknown($schedule, $this->safeMessage($exception ?? new RuntimeException('The publish job ended without a result.')));
    }

    /**
     * Take the schedule under a lock and move it to SUBMITTING, or explain why not.
     *
     * @return array{0: Schedule, 1: PublicationAttempt}|null
     */
    private function claim(): ?array
    {
        $claimed = DB::transaction(function (): ?array {
            $schedule = Schedule::query()
                ->with(['content.selectedVersion', 'content.targets', 'instagramAccount', 'user', 'latestAttempt'])
                ->lockForUpdate()
                ->find($this->scheduleId);

            if (! $schedule instanceof Schedule) {
                Log::warning('PublishPublicationJob: schedule not found, skipped.', ['schedule_id' => $this->scheduleId]);

                return null;
            }

            if (in_array($schedule->state, [PublicationState::Published, PublicationState::Cancelled, PublicationState::Unknown], true)) {
                Log::info('PublishPublicationJob: schedule is already terminal, skipped.', [
                    'schedule_id' => $schedule->id,
                    'state' => $schedule->state->value,
                ]);

                return null;
            }

            if ($schedule->state === PublicationState::Submitting) {
                if ($schedule->updated_at?->lt(now()->subMinutes(5))) {
                    $this->markUnknown($schedule, 'The previous submission did not finish; the outcome is unknown.');
                } else {
                    Log::info('PublishPublicationJob: another worker is processing this schedule, skipped.', [
                        'schedule_id' => $schedule->id,
                    ]);
                }

                return null;
            }

            $attempt = $schedule->latestAttempt;

            if ($attempt === null) {
                throw new RuntimeException('The schedule has no publication attempt.');
            }

            $schedule->forceFill(['state' => PublicationState::Submitting])->save();
            $attempt->forceFill(['state' => PublicationState::Submitting])->save();

            PublicationStateLog::query()->create([
                'schedule_id' => $schedule->id,
                'publication_attempt_id' => $attempt->id,
                'to_state' => PublicationState::Submitting->value,
                'note' => 'Submission started.',
            ]);

            return [$schedule, $attempt];
        });

        if ($claimed !== null) {
            app(SimediaCache::class)->bumpSyncVersion((int) $claimed[0]->user_id);
        }

        return $claimed;
    }

    private function markUnknown(Schedule $schedule, string $message): void
    {
        $schedule->forceFill(['state' => PublicationState::Unknown])->save();
        $schedule->latestAttempt?->forceFill([
            'state' => PublicationState::Unknown,
            'error' => $this->sanitize($message),
        ])->save();

        app(SimediaCache::class)->bumpSyncVersion((int) $schedule->user_id);

        PublicationStateLog::query()->create([
            'schedule_id' => $schedule->id,
            'publication_attempt_id' => $schedule->latestAttempt?->id,
            'to_state' => PublicationState::Unknown->value,
            'note' => 'Outcome unknown: '.$this->sanitize($message),
        ]);
    }

    private function markFailed(Schedule $schedule, string $message): void
    {
        $schedule->forceFill(['state' => PublicationState::Failed])->save();
        $schedule->latestAttempt?->forceFill([
            'state' => PublicationState::Failed,
            'error' => $this->sanitize($message),
        ])->save();

        app(SimediaCache::class)->bumpSyncVersion((int) $schedule->user_id);

        PublicationStateLog::query()->create([
            'schedule_id' => $schedule->id,
            'publication_attempt_id' => $schedule->latestAttempt?->id,
            'to_state' => PublicationState::Failed->value,
            'note' => 'Publication failed: '.$this->sanitize($message),
        ]);
    }

    private function safeMessage(Throwable $exception): string
    {
        $message = trim((string) preg_replace('/\s+/', ' ', $exception->getMessage()));

        return $message !== '' ? $message : 'The publish job ended without a result.';
    }

    private function sanitize(string $message): string
    {
        $apiKey = config('services.composio.api_key');

        if (is_string($apiKey) && $apiKey !== '') {
            $message = str_replace($apiKey, '[REDACTED]', $message);
        }

        return mb_substr($message, 0, 2000);
    }
}
