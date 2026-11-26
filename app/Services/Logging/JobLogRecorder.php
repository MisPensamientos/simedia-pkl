<?php

namespace App\Services\Logging;

use App\Enums\JobLogStatus;
use App\Jobs\GenerateContentBatchJob;
use App\Jobs\GenerateContentTextJob;
use App\Jobs\GenerateImageBatchJob;
use App\Jobs\PublishPublicationJob;
use App\Jobs\RefreshInstagramPostsJob;
use App\Models\ContentBatch;
use App\Models\ContentGeneration;
use App\Models\ImageGenerationBatch;
use App\Models\JobLog;
use App\Models\Schedule;
use Illuminate\Contracts\Queue\Job as QueueJob;
use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobQueued;
use Throwable;

/**
 * Records the lifecycle of queued jobs without ever taking the job down with it.
 *
 * One recorder instance is shared by the worker process, so the active job and the last HTTP status
 * from inside that job are available when Processed/Failed arrives.
 */
class JobLogRecorder
{
    private ?int $activeId = null;

    private ?int $lastHttpStatus = null;

    private ?int $lastErrorHttpStatus = null;

    /**
     * Record one synchronous provider/action while it runs.
     *
     * The callback runs outside the logging guard: its return value and exception are the caller's.
     * Logging only observes; a failed write never changes the response.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function recordSync(
        int $userId,
        string $jobLabel,
        ?string $subjectLabel,
        callable $callback,
        ?string $jobClass = null,
    ): mixed {
        $previousId = $this->activeId;
        $previousHttp = $this->lastHttpStatus;
        $previousErrorHttp = $this->lastErrorHttpStatus;
        $log = null;

        $this->safely(function () use (&$log, $userId, $jobLabel, $subjectLabel, $jobClass): void {
            $log = JobLog::query()->create([
                'user_id' => $userId,
                'job_uuid' => null,
                'job_class' => $jobClass ?? 'SyncAction',
                'job_label' => $jobLabel,
                'subject_label' => $subjectLabel,
                'queue' => 'sync',
                'status' => JobLogStatus::Running,
                'attempts' => 1,
                'context' => ['sync' => true],
                'started_at' => now(),
            ]);
        });

        $this->activeId = $log?->id;
        $this->lastHttpStatus = null;
        $this->lastErrorHttpStatus = null;

        try {
            $result = $callback();
            $this->finishSync($log, JobLogStatus::Passed, $this->lastErrorHttpStatus ?? $this->lastHttpStatus ?? 200);

            return $result;
        } catch (Throwable $exception) {
            $this->finishSync(
                $log,
                JobLogStatus::Failed,
                $this->lastErrorHttpStatus ?? $this->httpStatusFromMessage($exception->getMessage()) ?? 500,
                $exception->getMessage(),
            );

            throw $exception;
        } finally {
            $this->activeId = $previousId;
            $this->lastHttpStatus = $previousHttp;
            $this->lastErrorHttpStatus = $previousErrorHttp;
        }
    }

    private function finishSync(?JobLog $log, JobLogStatus $status, int $httpStatus, ?string $error = null): void
    {
        if (! $log instanceof JobLog) {
            return;
        }

        $this->safely(function () use ($log, $status, $httpStatus, $error): void {
            $log->forceFill([
                'status' => $status,
                'http_status' => $httpStatus,
                'error_message' => $error === null ? null : $this->scrub($error),
                'duration_ms' => $this->duration($log),
                'finished_at' => now(),
            ])->save();
        });
    }

    public function onQueued(JobQueued $event): void
    {
        $this->safely(function () use ($event): void {
            $instance = $this->instance($event->job);
            $payload = $event->payload();
            $payloadUuid = $payload['uuid'] ?? null;
            $uuid = is_string($payloadUuid) && $payloadUuid !== ''
                ? $payloadUuid
                : (is_string($event->id) || is_int($event->id) ? (string) $event->id : null);
            $identity = $this->identity($instance, $payload);

            if ($uuid !== null && JobLog::query()->where('job_uuid', $uuid)->exists()) {
                return;
            }

            JobLog::query()->create([
                ...$identity,
                'job_uuid' => $uuid,
                'queue' => (string) ($event->queue ?? 'default'),
                'status' => JobLogStatus::Queued,
                'attempts' => 0,
                'context' => ['queue' => (string) ($event->queue ?? 'default')],
            ]);
        });
    }

    public function onProcessing(JobProcessing $event): void
    {
        $this->safely(function () use ($event): void {
            $queueJob = $event->job;
            $instance = $this->instance($queueJob);
            $uuid = (string) $queueJob->uuid();
            $identity = $this->identity($instance, $queueJob->payload());
            $log = JobLog::query()->where('job_uuid', $uuid)->first();

            if ($log === null) {
                $log = JobLog::query()->create([
                    ...$identity,
                    'job_uuid' => $uuid,
                    'queue' => (string) ($queueJob->getQueue() ?? 'default'),
                    'status' => JobLogStatus::Running,
                    'context' => ['queue' => (string) ($queueJob->getQueue() ?? 'default')],
                ]);
            }

            $log->forceFill([
                ...$identity,
                'status' => JobLogStatus::Running,
                'attempts' => max(0, (int) $queueJob->attempts()),
                'started_at' => now(),
                'finished_at' => null,
            ])->save();

            $this->activeId = $log->id;
            $this->lastHttpStatus = null;
            $this->lastErrorHttpStatus = null;
        });
    }

    public function onHttpResponse(ResponseReceived $event): void
    {
        $this->safely(function () use ($event): void {
            if ($this->activeId === null) {
                return;
            }

            $status = $event->response->status();
            $this->lastHttpStatus = $status;

            if ($status >= 400) {
                $this->lastErrorHttpStatus = $status;
            }
        });
    }

    public function onProcessed(JobProcessed $event): void
    {
        $this->safely(function () use ($event): void {
            $log = $this->activeLog((string) $event->job->uuid());

            if ($log === null) {
                return;
            }

            $httpStatus = $this->lastHttpStatus;
            $failedAfterHttp = $httpStatus !== null && $httpStatus >= 400;

            $log->forceFill([
                'status' => $failedAfterHttp ? JobLogStatus::Failed : JobLogStatus::Passed,
                'http_status' => $httpStatus,
                'error_message' => $failedAfterHttp
                    ? ($log->error_message ?? 'The job finished after the provider returned HTTP '.$httpStatus.'.')
                    : $log->error_message,
                'duration_ms' => $event->duration === null
                    ? $this->duration($log)
                    : max(0, (int) round((float) $event->duration)),
                'finished_at' => now(),
            ])->save();

            $this->clearActive();
        });
    }

    public function onFailed(JobFailed $event): void
    {
        $this->safely(function () use ($event): void {
            $log = $this->activeLog((string) $event->job->uuid());

            if ($log === null) {
                $instance = $this->instance($event->job);
                $identity = $this->identity($instance, $event->job->payload());
                $log = JobLog::query()->create([
                    ...$identity,
                    'job_uuid' => (string) $event->job->uuid(),
                    'queue' => (string) ($event->job->getQueue() ?? 'default'),
                    'status' => JobLogStatus::Failed,
                    'attempts' => max(0, (int) $event->job->attempts()),
                    'started_at' => now(),
                ]);
            }

            $httpStatus = $this->lastErrorHttpStatus
                ?? $this->httpStatusFromMessage($event->exception->getMessage())
                ?? $this->lastHttpStatus;

            $log->forceFill([
                'status' => JobLogStatus::Failed,
                'http_status' => $httpStatus,
                'duration_ms' => $this->duration($log),
                'error_message' => $this->scrub($event->exception->getMessage()),
                'finished_at' => now(),
            ])->save();

            $this->clearActive();
        });
    }

    private function activeLog(string $uuid): ?JobLog
    {
        if ($this->activeId !== null) {
            $active = JobLog::query()->find($this->activeId);

            if ($active instanceof JobLog) {
                return $active;
            }
        }

        return JobLog::query()->where('job_uuid', $uuid)->first();
    }

    private function clearActive(): void
    {
        $this->activeId = null;
        $this->lastHttpStatus = null;
        $this->lastErrorHttpStatus = null;
    }

    private function duration(JobLog $log): ?int
    {
        return $log->started_at === null
            ? null
            : max(0, (int) round($log->started_at->diffInMilliseconds(now())));
    }

    /**
     * @return array{job_class: string, job_label: string, user_id: ?int, subject_label: ?string}
     */
    private function identity(?object $instance, array|string|null $payload = null): array
    {
        $class = $instance === null ? null : $instance::class;

        if ($class === null && is_array($payload)) {
            $class = is_string($payload['displayName'] ?? null) ? $payload['displayName'] : null;
        }

        $class = $class ?? 'UnknownJob';

        return match (true) {
            $instance instanceof PublishPublicationJob => $this->publishIdentity($instance, $class),
            $instance instanceof GenerateContentTextJob => $this->textIdentity($instance, $class),
            $instance instanceof GenerateImageBatchJob => $this->imageIdentity($instance, $class),
            $instance instanceof GenerateContentBatchJob => $this->batchIdentity($instance, $class),
            $instance instanceof RefreshInstagramPostsJob => [
                'job_class' => $class,
                'job_label' => 'Refresh Instagram references',
                'user_id' => $instance->userId,
                'subject_label' => $instance->province,
            ],
            default => [
                'job_class' => $class,
                'job_label' => class_basename($class),
                'user_id' => null,
                'subject_label' => null,
            ],
        };
    }

    /**
     * @return array{job_class: string, job_label: string, user_id: ?int, subject_label: ?string}
     */
    private function publishIdentity(PublishPublicationJob $job, string $class): array
    {
        $schedule = Schedule::query()->with('content')->find($job->scheduleId);

        return [
            'job_class' => $class,
            'job_label' => 'Publish post',
            'user_id' => $schedule?->user_id,
            'subject_label' => $schedule?->content?->title,
        ];
    }

    /**
     * @return array{job_class: string, job_label: string, user_id: ?int, subject_label: ?string}
     */
    private function textIdentity(GenerateContentTextJob $job, string $class): array
    {
        $generation = ContentGeneration::query()->with('content')->find($job->generationId);

        return [
            'job_class' => $class,
            'job_label' => 'Generate AI text',
            'user_id' => $generation?->content?->user_id,
            'subject_label' => $generation?->content?->title,
        ];
    }

    /**
     * @return array{job_class: string, job_label: string, user_id: ?int, subject_label: ?string}
     */
    private function imageIdentity(GenerateImageBatchJob $job, string $class): array
    {
        $batch = ImageGenerationBatch::query()->with('content')->find($job->batchId);

        return [
            'job_class' => $class,
            'job_label' => 'Generate AI images',
            'user_id' => $batch?->user_id,
            'subject_label' => $batch?->content?->title,
        ];
    }

    /**
     * @return array{job_class: string, job_label: string, user_id: ?int, subject_label: ?string}
     */
    private function batchIdentity(GenerateContentBatchJob $job, string $class): array
    {
        $batch = ContentBatch::query()->find($job->batchId);

        return [
            'job_class' => $class,
            'job_label' => 'Generate batch',
            'user_id' => $batch?->user_id,
            'subject_label' => $batch?->title,
        ];
    }

    private function instance(mixed $job): ?object
    {
        if (is_object($job) && ! $job instanceof QueueJob) {
            return $job;
        }

        if (! $job instanceof QueueJob) {
            return null;
        }

        $command = $job->payload()['data']['command'] ?? null;

        if (! is_string($command)) {
            return null;
        }

        try {
            $instance = unserialize($command, ['allowed_classes' => true]);
        } catch (Throwable) {
            return null;
        }

        return is_object($instance) ? $instance : null;
    }

    private function httpStatusFromMessage(string $message): ?int
    {
        return preg_match('/\bHTTP\s+(\d{3})\b/i', $message, $matches) === 1
            ? (int) $matches[1]
            : null;
    }

    private function scrub(string $message): string
    {
        $secrets = [
            config('services.apify.token'),
            config('services.composio.api_key'),
            config('services.google_ai.api_key'),
            config('services.river.api_key'),
            config('services.image_generation.cloudflare.api_token'),
        ];

        foreach ($secrets as $secret) {
            if (is_string($secret) && $secret !== '') {
                $message = str_replace($secret, '[redacted]', $message);
            }
        }

        $message = preg_replace('/(?:token|api[_-]?key|secret|password)\s*[=:]\s*\S+/i', '[redacted]', $message) ?? $message;

        return mb_substr($message, 0, 2000);
    }

    private function safely(callable $callback): void
    {
        try {
            $callback();
        } catch (Throwable) {
            // Logging must never break the job it is observing.
        }
    }
}
