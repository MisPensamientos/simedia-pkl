<?php

namespace App\Services\Publishing;

use App\Enums\ContentStatus;
use App\Enums\PublicationState;
use App\Jobs\PublishPublicationJob;
use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\PublicationAttempt;
use App\Models\PublicationStateLog;
use App\Models\Schedule;
use App\Models\User;
use App\Services\Cache\SimediaCache;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates and moves publications.
 *
 * One schedule per content and account; a retry adds an attempt to that schedule rather than making
 * a second one, so the history stays readable. Ported from `narvia-v1`.
 */
class PublicationService
{
    public const MODE_MANUAL = 'Manual';

    public const MODE_AUTO = 'Auto Schedule';

    private const DIRECT_PUBLISHABLE_STATUSES = [
        ContentStatus::Draft->value,
        ContentStatus::Published->value,
    ];

    public function __construct(
        private readonly PublicationGuard $guard,
        private readonly SimediaCache $cache,
    ) {}

    public function assertPublishInput(string $mode, ?string $scheduledAt = null): void
    {
        if (! in_array($mode, [self::MODE_MANUAL, self::MODE_AUTO], true)) {
            throw ValidationException::withMessages(['mode' => 'The publication mode is invalid.']);
        }

        if ($mode !== self::MODE_AUTO) {
            return;
        }

        if ($scheduledAt === null || trim($scheduledAt) === '') {
            throw ValidationException::withMessages(['scheduled_at' => 'A scheduled publication needs a time.']);
        }

        try {
            $moment = Carbon::parse($scheduledAt)->utc();
        } catch (\Throwable) {
            throw ValidationException::withMessages(['scheduled_at' => 'The scheduled time could not be read.']);
        }

        if ($moment->isPast()) {
            throw ValidationException::withMessages(['scheduled_at' => 'The scheduled time is in the past.']);
        }
    }

    public function assertDirectPublishable(Content $content, InstagramAccount $account, string $mode, ?string $scheduledAt = null): void
    {
        if (! in_array($content->status->value, self::DIRECT_PUBLISHABLE_STATUSES, true)) {
            throw ValidationException::withMessages([
                'content_id' => "A content with status {$content->status->value} cannot be published.",
            ]);
        }

        $this->guard->assertPublishableStatus($content, $account);
        $this->assertPublishInput($mode, $scheduledAt);
        $this->guard->assertContentReady($content);
        $this->guard->assertAccountEligible($account);
    }

    public function dispatchIfManual(Schedule $schedule): void
    {
        if ($schedule->mode === self::MODE_MANUAL) {
            PublishPublicationJob::dispatch($schedule->id);
        }
    }

    public function create(
        User $user,
        Content $content,
        InstagramAccount $account,
        string $mode,
        ?string $scheduledAt = null,
        bool $dispatch = true,
    ): Schedule {
        $this->assertPublishInput($mode, $scheduledAt);

        if ((int) $content->user_id !== (int) $user->id || (int) $account->user_id !== (int) $user->id) {
            abort(404);
        }

        $this->guard->assertEligible($content, $account);

        $scheduled = $mode === self::MODE_AUTO ? Carbon::parse((string) $scheduledAt)->utc() : null;

        try {
            $schedule = DB::transaction(function () use ($user, $content, $account, $mode, $scheduled): Schedule {
                $existing = Schedule::query()
                    ->where('content_id', $content->id)
                    ->where('instagram_account_id', $account->id)
                    ->lockForUpdate()
                    ->first();

                if ($existing instanceof Schedule) {
                    return $this->retry($existing, $mode, $scheduled);
                }

                // Ownership is server-owned and therefore not fillable.
                $schedule = new Schedule;
                $schedule->forceFill([
                    'user_id' => $user->id,
                    'content_id' => $content->id,
                    'instagram_account_id' => $account->id,
                    'mode' => $mode,
                    'scheduled_at' => $scheduled,
                    'state' => PublicationState::Pending,
                ])->save();

                PublicationAttempt::query()->create([
                    'schedule_id' => $schedule->id,
                    'attempt_number' => 1,
                    'state' => PublicationState::Pending,
                    'attempted_at' => now(),
                ]);

                $this->log($schedule, PublicationState::Pending, 'Publication created.');

                return $schedule;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'instagram_account_id' => 'A publication for this account already exists or is in progress.',
            ]);
        }

        if ($dispatch) {
            $this->dispatchIfManual($schedule);
        }

        $fresh = $schedule->fresh();
        $this->cache->bumpSyncVersion((int) $fresh->user_id);

        return $fresh;
    }

    /**
     * Move a pending publication to another moment.
     *
     * Only a pending one can move: once it is submitting, published or unknown, the provider may
     * already hold a post, and a new local time would claim a post that does not match it.
     */
    public function reschedule(Schedule $schedule, string $scheduledAt): Schedule
    {
        if ($schedule->state !== PublicationState::Pending) {
            throw ValidationException::withMessages([
                'publication' => 'Only a pending publication can be rescheduled.',
            ]);
        }

        $this->assertPublishInput(self::MODE_AUTO, $scheduledAt);

        $moment = Carbon::parse($scheduledAt)->utc();

        DB::transaction(function () use ($schedule, $moment): void {
            $schedule->forceFill([
                'mode' => self::MODE_AUTO,
                'scheduled_at' => $moment,
            ])->save();

            $this->log($schedule, PublicationState::Pending, 'Publication rescheduled.');
        });

        $fresh = $schedule->fresh();
        $this->cache->bumpSyncVersion((int) $fresh->user_id);

        return $fresh;
    }

    public function cancel(Schedule $schedule): Schedule
    {
        if ($schedule->state !== PublicationState::Pending) {
            throw ValidationException::withMessages([
                'publication' => 'Only a pending publication can be cancelled.',
            ]);
        }

        DB::transaction(function () use ($schedule): void {
            $schedule->forceFill([
                'state' => PublicationState::Cancelled,
                'cancelled_at' => now(),
            ])->save();

            $schedule->latestAttempt?->forceFill(['state' => PublicationState::Cancelled])->save();

            $this->log($schedule, PublicationState::Cancelled, 'Cancelled before submission.', PublicationState::Pending);
        });

        $fresh = $schedule->fresh();
        $this->cache->bumpSyncVersion((int) $fresh->user_id);

        return $fresh;
    }

    public function reconcile(Schedule $schedule, string $resolution, ?string $postId = null, ?string $url = null): Schedule
    {
        if ($schedule->state !== PublicationState::Unknown) {
            throw ValidationException::withMessages([
                'publication' => 'Only an unknown publication can be reconciled.',
            ]);
        }

        if (! in_array($resolution, [PublicationState::Published->value, PublicationState::Failed->value], true)) {
            throw ValidationException::withMessages(['resolution' => 'The resolution must be PUBLISHED or FAILED.']);
        }

        DB::transaction(function () use ($schedule, $resolution, $postId, $url): void {
            $state = PublicationState::from($resolution);

            $schedule->forceFill([
                'state' => $state,
                'published_at' => $state === PublicationState::Published ? now() : null,
            ])->save();

            $attempt = $schedule->latestAttempt;

            if ($attempt !== null) {
                $attempt->forceFill([
                    'state' => $state,
                    'external_post_id' => $postId ?? $attempt->external_post_id,
                    'publication_url' => $url ?? $attempt->publication_url,
                    'error' => $state === PublicationState::Failed ? 'Reconciled as failed.' : null,
                ])->save();
            }

            $this->log($schedule, $state, 'Manual reconciliation: '.$resolution.'.', PublicationState::Unknown);

            if ($state === PublicationState::Published) {
                Content::query()->whereKey($schedule->content_id)
                    ->update(['status' => ContentStatus::Published->value]);
            }
        });

        $fresh = $schedule->fresh();
        $this->cache->bumpSyncVersion((int) $fresh->user_id);

        return $fresh;
    }

    /**
     * Write one audit row.
     *
     * `$from` is passed rather than read back: a caller logs after `save()`, and the saved model
     * has already synced its original state, so reading it would record the new state twice.
     */
    public function log(Schedule $schedule, PublicationState $state, string $detail, ?PublicationState $from = null): void
    {
        PublicationStateLog::query()->create([
            'schedule_id' => $schedule->id,
            'publication_attempt_id' => $schedule->latestAttempt?->id,
            'from_state' => $from?->value,
            'to_state' => $state->value,
            'note' => $detail,
        ]);
    }

    /**
     * Re-open a schedule whose last attempt failed or was cancelled.
     */
    private function retry(Schedule $existing, string $mode, ?Carbon $scheduled): Schedule
    {
        if (in_array($existing->state, [
            PublicationState::Pending,
            PublicationState::Submitting,
            PublicationState::Published,
            PublicationState::Unknown,
        ], true)) {
            throw ValidationException::withMessages([
                'instagram_account_id' => "A publication for this account is {$existing->state->value}; it cannot be recreated.",
            ]);
        }

        $from = $existing->state;

        $existing->forceFill([
            'mode' => $mode,
            'scheduled_at' => $scheduled,
            'state' => PublicationState::Pending,
            'published_at' => null,
            'cancelled_at' => null,
        ])->save();

        $attemptNumber = (int) $existing->attempts()->max('attempt_number') + 1;

        PublicationAttempt::query()->create([
            'schedule_id' => $existing->id,
            'attempt_number' => $attemptNumber,
            'state' => PublicationState::Pending,
            'attempted_at' => now(),
        ]);

        $this->log($existing, PublicationState::Pending, 'Publication retried.', $from);

        return $existing;
    }
}
