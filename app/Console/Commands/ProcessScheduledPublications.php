<?php

namespace App\Console\Commands;

use App\Enums\ContentStatus;
use App\Enums\PublicationState;
use App\Jobs\PublishPublicationJob;
use App\Models\Content;
use App\Models\PublicationAttempt;
use App\Models\PublicationStateLog;
use App\Models\Schedule;
use App\Services\Publishing\PublicationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Dispatch scheduled publications whose time has come.
 *
 * Each row is claimed under a lock, so two workers racing on the same minute cannot both dispatch
 * it. A schedule whose content or account is no longer usable is failed here rather than sent to a
 * job that would fail anyway.
 */
class ProcessScheduledPublications extends Command
{
    protected $signature = 'publications:process-scheduled {--dry-run : List due publications without dispatching}';

    protected $description = 'Dispatch scheduled publications that are due';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $due = Schedule::query()
            ->where('state', PublicationState::Pending->value)
            ->where('mode', PublicationService::MODE_AUTO)
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now())
            ->orderBy('scheduled_at')
            ->pluck('id');

        $dispatched = 0;

        foreach ($due as $id) {
            if ($dryRun) {
                $this->line("Would dispatch publication {$id}.");

                continue;
            }

            $claimed = DB::transaction(function () use ($id): ?int {
                $schedule = Schedule::query()
                    ->with(['content', 'instagramAccount'])
                    ->lockForUpdate()
                    ->find($id);

                if (! $schedule instanceof Schedule || $schedule->state !== PublicationState::Pending) {
                    return null;
                }

                $content = $schedule->content;
                $account = $schedule->instagramAccount;

                if (! $content instanceof Content || $content->status !== ContentStatus::Draft) {
                    $this->markFailed($schedule, 'The content is no longer a draft.');

                    return null;
                }

                if ($account === null || ! $account->isConnected()) {
                    $this->markFailed($schedule, 'The Instagram account is no longer connected.');

                    return null;
                }

                return $schedule->id;
            });

            if ($claimed !== null) {
                // Dispatched after the lock is released, so the job cannot read pre-commit state.
                PublishPublicationJob::dispatch($claimed);
                $dispatched++;
            }
        }

        $this->info("Dispatched {$dispatched} publication(s).");

        return self::SUCCESS;
    }

    private function markFailed(Schedule $schedule, string $reason): void
    {
        $schedule->forceFill(['state' => PublicationState::Failed])->save();

        $attempt = $schedule->latestAttempt;

        if ($attempt instanceof PublicationAttempt) {
            $attempt->forceFill([
                'state' => PublicationState::Failed,
                'error' => $reason,
            ])->save();
        }

        PublicationStateLog::query()->create([
            'schedule_id' => $schedule->id,
            'publication_attempt_id' => $attempt?->id,
            'to_state' => PublicationState::Failed->value,
            'note' => $reason,
        ]);
    }
}
